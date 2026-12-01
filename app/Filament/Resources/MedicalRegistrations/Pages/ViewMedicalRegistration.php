<?php

namespace App\Filament\Resources\MedicalRegistrations\Pages;

use App\Filament\Resources\Employees\EmployeeResource;
use App\Filament\Resources\MedicalRegistrations\MedicalRegistrationResource;
use App\Models\Beneficiary;
use App\Models\User;
use App\Services\FamilyAdditionService;
use App\Services\InsuranceCardPrintMarker;
use App\Services\ReferenceCardGenerator;
use App\Services\RegistrationReviewService;
use App\Support\EmployeeInsuranceCard;
use App\Support\RegistrationDocuments;
use App\Support\RegistrationUploads;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ViewMedicalRegistration extends ViewRecord
{
    protected static string $resource = MedicalRegistrationResource::class;

    protected string $view = 'filament.resources.medical-registrations.pages.view-registration';

    public function getTitle(): string|Htmlable
    {
        return $this->record->full_name ?: 'ملف الطلب';
    }

    public function getHeading(): string|Htmlable
    {
        return $this->record->reference_number
            ? 'ملف الطلب '.$this->record->reference_number
            : 'ملف الطلب';
    }

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $this->record->loadMissing(['employee.cardsDeliveredBy', 'beneficiaries', 'reviewer', 'reviewLogs.user']);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public function infolist(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    protected function getHeaderActions(): array
    {
        $review = app(RegistrationReviewService::class);

        return [
            Action::make('approve')
                ->label('اعتماد')
                ->color('success')
                ->icon('heroicon-o-check-circle')
                ->visible(fn (): bool => $review->canApprove($this->getRecord(), Auth::user()))
                ->requiresConfirmation()
                ->modalHeading('اعتماد الطلب')
                ->modalDescription('سيُقفل الطلب أمام الموظف بعد الاعتماد.')
                ->schema([
                    Textarea::make('review_note')
                        ->label('ملاحظة (اختياري)')
                        ->rows(3),
                ])
                ->action(function (array $data) use ($review): void {
                    $reviewer = Auth::user();
                    assert($reviewer instanceof User);

                    $review->approve(
                        $this->getRecord(),
                        $reviewer,
                        $data['review_note'] ?? null,
                    );

                    $this->refreshFormData([
                        'status',
                        'review_note',
                        'reviewed_at',
                        'reviewed_by',
                    ]);
                    $this->getRecord()->refresh()->loadMissing(['employee.cardsDeliveredBy', 'beneficiaries', 'reviewer', 'reviewLogs.user']);

                    Notification::make()->title('تم اعتماد الطلب')->success()->send();
                }),
            Action::make('decline')
                ->label('رفض')
                ->color('danger')
                ->icon('heroicon-o-x-circle')
                ->visible(fn (): bool => $review->canDecline($this->getRecord(), Auth::user()))
                ->requiresConfirmation()
                ->modalHeading('رفض الطلب')
                ->modalDescription('سيتمكن الموظف من تعديل الطلب وإعادة إرساله.')
                ->schema([
                    Textarea::make('review_note')
                        ->label('سبب الرفض')
                        ->required()
                        ->rows(3),
                ])
                ->action(function (array $data) use ($review): void {
                    $reviewer = Auth::user();
                    assert($reviewer instanceof User);

                    $review->decline(
                        $this->getRecord(),
                        $reviewer,
                        (string) ($data['review_note'] ?? ''),
                    );

                    $this->refreshFormData([
                        'status',
                        'review_note',
                        'reviewed_at',
                        'reviewed_by',
                    ]);
                    $this->getRecord()->refresh()->loadMissing(['employee.cardsDeliveredBy', 'beneficiaries', 'reviewer', 'reviewLogs.user']);

                    Notification::make()->title('تم رفض الطلب')->danger()->send();
                }),
            Action::make('editRegistrationPhotos')
                ->label('تعديل الصور')
                ->icon('heroicon-o-pencil-square')
                ->color('warning')
                ->visible(fn (): bool => $this->canEditRegistration())
                ->modalHeading('تعديل صور الطلب')
                ->modalDescription('خاص بسمارت كير: استبدال صورة الموظف أو أي مستفيد دون فتح الطلب لتعديل الموظف.')
                ->modalWidth(Width::ThreeExtraLarge)
                ->modalSubmitActionLabel('حفظ الصور')
                ->fillForm(function (): array {
                    $registration = $this->getRecord();
                    $registration->loadMissing('beneficiaries');

                    return [
                        'employee_photo_path' => $registration->employee_photo_path,
                        'beneficiaries' => $registration->beneficiaries
                            ->map(fn (Beneficiary $beneficiary): array => [
                                'id' => $beneficiary->id,
                                'full_name' => $beneficiary->full_name,
                                'relationship_label' => $beneficiary->relationship?->label($registration->gender) ?? 'مستفيد',
                                'photo_path' => $beneficiary->photo_path,
                            ])
                            ->values()
                            ->all(),
                    ];
                })
                ->schema([
                    FileUpload::make('employee_photo_path')
                        ->label('صورة الموظف')
                        ->disk(RegistrationDocuments::diskName())
                        ->directory(fn (): string => 'registrations/'.$this->getRecord()->uuid)
                        ->visibility('private')
                        ->image()
                        ->acceptedFileTypes(['image/jpeg', 'image/png'])
                        ->maxSize(RegistrationUploads::MAX_KILOBYTES)
                        ->helperText(RegistrationUploads::sizeHint())
                        ->downloadable()
                        ->openable(),
                    Repeater::make('beneficiaries')
                        ->label('صور المستفيدين')
                        ->schema([
                            Hidden::make('id'),
                            TextInput::make('full_name')
                                ->label('الاسم')
                                ->disabled()
                                ->dehydrated(false),
                            TextInput::make('relationship_label')
                                ->label('صلة القرابة')
                                ->disabled()
                                ->dehydrated(false),
                            FileUpload::make('photo_path')
                                ->label('الصورة')
                                ->disk(RegistrationDocuments::diskName())
                                ->directory(fn (): string => 'registrations/'.$this->getRecord()->uuid.'/beneficiaries')
                                ->visibility('private')
                                ->image()
                                ->acceptedFileTypes(['image/jpeg', 'image/png'])
                                ->maxSize(RegistrationUploads::MAX_KILOBYTES)
                                ->helperText(RegistrationUploads::sizeHint())
                                ->downloadable()
                                ->openable(),
                        ])
                        ->columns(2)
                        ->addable(false)
                        ->deletable(false)
                        ->reorderable(false)
                        ->itemLabel(fn (array $state): ?string => $state['full_name'] ?? null)
                        ->collapsed(false),
                ])
                ->action(function (array $data): void {
                    $this->saveRegistrationPhotos(
                        self::storedUploadPath($data['employee_photo_path'] ?? null),
                        collect($data['beneficiaries'] ?? [])
                            ->mapWithKeys(fn (array $item): array => [
                                (int) ($item['id'] ?? 0) => self::storedUploadPath($item['photo_path'] ?? null),
                            ])
                            ->all(),
                    );
                }),
            Action::make('openFamilyAdditions')
                ->label('السماح بإضافة أفراد عائلة')
                ->icon(Heroicon::OutlinedUserPlus)
                ->color('warning')
                ->visible(fn (): bool => $this->canManageFamilyAdditions()
                    && $this->record->isApproved()
                    && ! $this->record->familyAdditionsAreOpen())
                ->requiresConfirmation()
                ->modalHeading('السماح للموظف بإضافة أفراد عائلة')
                ->modalDescription('يبقى الطلب معتمداً كما هو. يستطيع الموظف إضافة أفراد جدد فقط، ويُراجع كل فرد على حدة.')
                ->action(function (FamilyAdditionService $service): void {
                    abort_unless($this->canManageFamilyAdditions(), 403);

                    $user = Auth::user();
                    assert($user instanceof User);

                    $service->open($this->record, $user);

                    Notification::make()->title('يمكن للموظف الآن إضافة أفراد العائلة')->success()->send();
                    $this->record->refresh();
                }),
            Action::make('closeFamilyAdditions')
                ->label('إيقاف إضافة أفراد العائلة')
                ->icon(Heroicon::OutlinedLockClosed)
                ->color('gray')
                ->visible(fn (): bool => $this->canManageFamilyAdditions() && $this->record->familyAdditionsAreOpen())
                ->requiresConfirmation()
                ->modalDescription('ما أُرسل للمراجعة يبقى كما هو، وما لم يُرسل يبقى محفوظاً لحين إعادة الفتح.')
                ->action(function (FamilyAdditionService $service): void {
                    abort_unless($this->canManageFamilyAdditions(), 403);

                    $service->close($this->record);

                    Notification::make()->title('تم إيقاف إضافة أفراد العائلة')->success()->send();
                    $this->record->refresh();
                }),
            Action::make('viewEmployee')
                ->label('ملف الموظف')
                ->icon('heroicon-o-user')
                ->color('gray')
                ->url(fn (): ?string => $this->record->employee_id
                    ? EmployeeResource::getUrl('view', ['record' => $this->record->employee_id])
                    : null)
                ->visible(fn (): bool => filled($this->record->employee_id)),
            Action::make('downloadInsuranceCards')
                ->label('تحميل PDF')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->visible(fn (): bool => $this->canManageInsuranceCards())
                ->action(fn (): mixed => $this->js('window.exportInsuranceCards("download")')),
            Action::make('printInsuranceCards')
                ->label('طباعة')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->visible(fn (): bool => $this->canManageInsuranceCards())
                ->action(fn (): mixed => $this->js('window.exportInsuranceCards("print")')),
            Action::make('downloadReferenceCard')
                ->label('تحميل بطاقة المراجعة')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->visible(fn (): bool => filled($this->record->reference_number))
                ->action(function (ReferenceCardGenerator $generator): StreamedResponse {
                    $png = $generator->png($this->record);
                    $filename = 'lab-'.$this->record->reference_number.'.png';

                    return response()->streamDownload(
                        function () use ($png): void {
                            echo $png;
                        },
                        $filename,
                        ['Content-Type' => 'image/png'],
                    );
                }),
        ];
    }

    public function canManageInsuranceCards(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->canManageInsuranceCards();
    }

    public function canEditRegistration(): bool
    {
        return $this->canManageInsuranceCards();
    }

    public function canManageFamilyAdditions(): bool
    {
        return Auth::user() instanceof User;
    }

    /**
     * @param  array<int, string|null>  $beneficiaryPhotoPaths
     */
    public function saveRegistrationPhotos(?string $employeePhotoPath, array $beneficiaryPhotoPaths = []): void
    {
        abort_unless($this->canEditRegistration(), 403);

        $registration = $this->getRecord();
        $oldEmployeePhoto = $registration->employee_photo_path;

        $registration->forceFill([
            'employee_photo_path' => $employeePhotoPath,
        ])->save();

        if (
            filled($oldEmployeePhoto)
            && $oldEmployeePhoto !== $employeePhotoPath
            && RegistrationDocuments::disk()->exists($oldEmployeePhoto)
        ) {
            RegistrationDocuments::disk()->delete($oldEmployeePhoto);
        }

        $beneficiariesById = $registration->beneficiaries()->get()->keyBy('id');

        foreach ($beneficiaryPhotoPaths as $beneficiaryId => $photoPath) {
            $beneficiary = $beneficiariesById->get((int) $beneficiaryId);

            if ($beneficiary === null) {
                continue;
            }

            $oldPhoto = $beneficiary->photo_path;

            $beneficiary->forceFill([
                'photo_path' => $photoPath,
            ])->save();

            if (
                filled($oldPhoto)
                && $oldPhoto !== $photoPath
                && RegistrationDocuments::disk()->exists($oldPhoto)
            ) {
                RegistrationDocuments::disk()->delete($oldPhoto);
            }
        }

        $this->getRecord()->refresh()->loadMissing(['employee.cardsDeliveredBy', 'beneficiaries', 'reviewer', 'reviewLogs.user']);

        Notification::make()
            ->title('تم تحديث الصور')
            ->success()
            ->send();
    }

    private static function storedUploadPath(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = array_values(array_filter($value, fn (mixed $item): bool => filled($item)))[0] ?? null;
        }

        return filled($value) ? (string) $value : null;
    }

    public function insuranceCardPrintHtml(?string $personKey = null): string
    {
        abort_unless($this->canManageInsuranceCards(), 403);

        $cards = $this->insuranceCards();

        if (filled($personKey)) {
            $cards = $cards
                ->where('personKey', $personKey)
                ->values();
        }

        abort_if($cards->isEmpty(), 404);

        return view('cards.employee-insurance-card', [
            'cards' => $cards,
            'embedAssets' => false,
            'preview' => false,
            'printPack' => true,
        ])->render();
    }

    /**
     * @return Collection<int, EmployeeInsuranceCard>
     */
    public function insuranceCards(): Collection
    {
        return EmployeeInsuranceCard::collection($this->getRecord());
    }

    public function toggleInsuranceCardPrinted(string $personKey): void
    {
        abort_unless($this->canManageInsuranceCards(), 403);
        abort_if($this->isReviewLocked(), 403);

        app(InsuranceCardPrintMarker::class)->toggle($this->getRecord(), $personKey);

        $this->refreshInsuranceCardRecords();
    }

    public function printedInsuranceCardCount(): int
    {
        $registration = $this->getRecord();
        $registration->loadMissing(['employee', 'beneficiaries']);

        $count = $registration->employee?->cardIsPrinted() ? 1 : 0;

        return $count + $registration->beneficiaries->filter(
            fn (Beneficiary $beneficiary): bool => $beneficiary->cardIsPrinted(),
        )->count();
    }

    public function isReviewLocked(): bool
    {
        $registration = $this->getRecord();
        $registration->unsetRelation('employee');
        $registration->loadMissing('employee');

        return $registration->isLockedByCardDelivery();
    }

    private function refreshInsuranceCardRecords(): void
    {
        $this->record->refresh()->loadMissing(['employee.cardsDeliveredBy', 'beneficiaries', 'reviewer', 'reviewLogs.user']);
    }
}
