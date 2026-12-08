<?php

namespace App\Filament\Resources\FamilyMemberAdditions\Tables;

use App\Enums\FamilyMemberAdditionStatus;
use App\Filament\Resources\MedicalRegistrations\MedicalRegistrationResource;
use App\Models\FamilyMemberAddition;
use App\Models\User;
use App\Services\FamilyAdditionService;
use App\Support\LatestReviewSort;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

class FamilyMemberAdditionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('submitted_at')
            ->columns([
                ImageColumn::make('photo')
                    ->label('الصورة')
                    ->state(fn (FamilyMemberAddition $record): ?string => self::photoUrl($record))
                    ->circular()
                    ->imageSize(48),
                TextColumn::make('full_name')
                    ->label('الفرد المضاف')
                    ->searchable()
                    ->sortable()
                    ->description(fn (FamilyMemberAddition $record): string => sprintf(
                        '%s · %s · %s',
                        $record->relationship->label($record->medicalRegistration?->gender),
                        $record->identityLabel(),
                        $record->date_of_birth?->format('Y-m-d') ?? '—',
                    )),
                TextColumn::make('medicalRegistration.full_name')
                    ->label('الموظف')
                    ->description(fn (FamilyMemberAddition $record): string => sprintf(
                        'ملف %s · مرجع %s',
                        $record->medicalRegistration?->employee_number ?? '—',
                        $record->medicalRegistration?->reference_number ?? '—',
                    ))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('status')
                    ->label('الحالة')
                    ->badge()
                    ->description(fn (FamilyMemberAddition $record): ?string => $record->reviewer
                        ? trim($record->reviewer->name.' '.($record->review_note ?? ''))
                        : null)
                    ->sortable(),
                TextColumn::make('submitted_at')
                    ->label('تاريخ الإرسال')
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
                TextColumn::make('reviewed_at')
                    ->label('تاريخ الاعتماد / الرفض')
                    ->dateTime('Y-m-d H:i')
                    ->placeholder('—')
                    ->sortable()
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('الحالة')
                    ->options([
                        FamilyMemberAdditionStatus::Pending->value => FamilyMemberAdditionStatus::Pending->label(),
                        FamilyMemberAdditionStatus::Approved->value => FamilyMemberAdditionStatus::Approved->label(),
                        FamilyMemberAdditionStatus::Declined->value => FamilyMemberAdditionStatus::Declined->label(),
                    ])
                    ->default(FamilyMemberAdditionStatus::Pending->value),
                LatestReviewSort::forColumn(),
            ])
            ->modifyQueryUsing(fn (Builder $query) => $query->where('status', '!=', FamilyMemberAdditionStatus::Draft))
            ->recordActions([
                Action::make('openRegistration')
                    ->label('فتح الطلب')
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->color('gray')
                    ->url(fn (FamilyMemberAddition $record): string => MedicalRegistrationResource::getUrl('view', ['record' => $record->medical_registration_id]))
                    ->openUrlInNewTab()
                    ->visible(fn (): bool => Auth::user() instanceof User),
                Action::make('approve')
                    ->label('اعتماد')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->color('success')
                    ->visible(fn (FamilyMemberAddition $record): bool => $record->isPending())
                    ->requiresConfirmation()
                    ->modalHeading(fn (FamilyMemberAddition $record): string => 'اعتماد '.$record->full_name)
                    ->modalDescription('سيُضاف إلى عائلة الموظف كفرد معتمد وتصدر له بطاقة.')
                    ->action(function (FamilyMemberAddition $record, FamilyAdditionService $service): void {
                        $reviewer = Auth::user();
                        assert($reviewer instanceof User);

                        try {
                            $service->approve($record, $reviewer);
                        } catch (InvalidArgumentException $exception) {
                            Notification::make()->title($exception->getMessage())->danger()->send();

                            return;
                        }

                        Notification::make()->title('تم اعتماد '.$record->full_name)->success()->send();
                    }),
                Action::make('decline')
                    ->label('رفض')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('danger')
                    ->visible(fn (FamilyMemberAddition $record): bool => $record->isPending())
                    ->modalHeading(fn (FamilyMemberAddition $record): string => 'رفض '.$record->full_name)
                    ->modalDescription('سيرى الموظف السبب ويمكنه تعديل الفرد وإعادة إرساله.')
                    ->schema([
                        Textarea::make('review_note')
                            ->label('سبب الرفض')
                            ->required()
                            ->rows(3),
                    ])
                    ->action(function (FamilyMemberAddition $record, array $data, FamilyAdditionService $service): void {
                        $reviewer = Auth::user();
                        assert($reviewer instanceof User);

                        try {
                            $service->decline($record, $reviewer, (string) ($data['review_note'] ?? ''));
                        } catch (InvalidArgumentException $exception) {
                            Notification::make()->title($exception->getMessage())->danger()->send();

                            return;
                        }

                        Notification::make()->title('تم رفض '.$record->full_name)->danger()->send();
                    }),
            ]);
    }

    private static function photoUrl(FamilyMemberAddition $record): ?string
    {
        if (blank($record->photo_path) || $record->medicalRegistration === null) {
            return null;
        }

        return route('registration.documents.addition', [
            'registration' => $record->medicalRegistration,
            'addition' => $record,
        ]);
    }
}
