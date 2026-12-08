<?php

namespace App\Filament\Resources\Employees\Tables;

use App\Enums\RegistrationStatus;
use App\Models\Employee;
use App\Models\MedicalRegistration;
use App\Models\User;
use App\Support\InsuranceCardFamily;
use App\Support\InsuranceCardNumber;
use App\Support\LatestReviewSort;
use App\Support\PeopleSearch;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class EmployeesTable
{
    public static function configure(Table $table): Table
    {
        $canManageInsuranceCards = self::canManageInsuranceCards();

        return $table
            ->defaultSort('full_name')
            ->searchPlaceholder('الاسم، رقم البطاقة، رقم فرد العائلة، الرقم الوطني، الرقم التأميني')
            ->searchable([
                fn (Builder $query, string $search): Builder => tap(
                    $query,
                    fn (Builder $query): mixed => PeopleSearch::constrainEmployees($query, $search),
                ),
            ])
            ->columns([
                TextColumn::make('full_name')
                    ->label('الاسم')
                    ->searchable()
                    ->sortable()
                    ->description(fn (Employee $record): string => $record->employee_number),
                TextColumn::make('employee_number')
                    ->label('الرقم التأميني')
                    ->searchable()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('card_number')
                    ->label('رقم البطاقة')
                    ->formatStateUsing(fn (?string $state): string => InsuranceCardNumber::display($state))
                    ->searchable()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('card_printed_at')
                    ->label('طباعة البطاقة')
                    ->badge()
                    ->getStateUsing(fn (Employee $record): bool => $record->cardIsPrinted())
                    ->formatStateUsing(fn (bool $state): string => $state ? 'طُبعت' : 'لم تُطبع')
                    ->color(fn (bool $state): string => $state ? 'success' : 'warning')
                    ->sortable()
                    ->toggleable()
                    ->visible($canManageInsuranceCards),
                TextColumn::make('printed_family_cards')
                    ->label('مطبوعة')
                    ->state(fn (Employee $record): string => (string) InsuranceCardFamily::statsForEmployee($record)['printed'])
                    ->sortable(query: fn (Builder $query, string $direction): Builder => InsuranceCardFamily::orderEmployeesByCardCount($query, $direction, printed: true)),
                TextColumn::make('unprinted_family_cards')
                    ->label('غير مطبوعة')
                    ->state(fn (Employee $record): string => (string) InsuranceCardFamily::statsForEmployee($record)['unprinted'])
                    ->sortable(query: fn (Builder $query, string $direction): Builder => InsuranceCardFamily::orderEmployeesByCardCount($query, $direction, printed: false)),
                TextColumn::make('national_id')
                    ->label('الرقم الوطني')
                    ->searchable()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('workplace')
                    ->label('مكان العمل')
                    ->formatStateUsing(fn (?string $state, Employee $record): string => $record->workplaceLabel() ?? '—')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('has_submitted_form')
                    ->label('تعبئة النموذج')
                    ->badge()
                    ->getStateUsing(fn (Employee $record): bool => $record->hasSubmittedForm())
                    ->formatStateUsing(fn (bool $state): string => $state ? 'أرسل النموذج' : 'لم يرسل')
                    ->color(fn (bool $state): string => $state ? 'success' : 'warning')
                    ->sortable(query: function ($query, string $direction) {
                        return $query->orderBy('has_submitted_form', $direction);
                    }),
                TextColumn::make('latestSubmittedRegistration.status')
                    ->label('حالة الطلب')
                    ->badge()
                    ->formatStateUsing(fn (?RegistrationStatus $state): string => $state?->label() ?? '—')
                    ->color(fn (?RegistrationStatus $state): string => $state?->color() ?? 'gray')
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('latestSubmittedRegistration.submitted_at')
                    ->label('تاريخ الإرسال')
                    ->dateTime('Y-m-d H:i')
                    ->placeholder('—')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('latestSubmittedRegistration.reviewed_at')
                    ->label('تاريخ الاعتماد / الرفض')
                    ->dateTime('Y-m-d H:i')
                    ->placeholder('—')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('latestSubmittedRegistration.reference_number')
                    ->label('المرجع')
                    ->placeholder('—')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_active')
                    ->label('نشط')
                    ->boolean()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('medical_registrations_count')
                    ->label('عدد الطلبات')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                LatestReviewSort::using(
                    constrainReviewed: fn (Builder $query): Builder => $query->whereHas(
                        'latestSubmittedRegistration',
                        fn (Builder $registrationQuery): Builder => $registrationQuery->whereNotNull('reviewed_at'),
                    ),
                    orderByReview: fn (Builder $query, string $direction): Builder => $query->orderBy(self::latestReviewedAtSubquery(), $direction),
                ),
                SelectFilter::make('workplace')
                    ->label('مكان العمل')
                    ->options(fn (): array => config('registration.workplaces', [])),
                TernaryFilter::make('has_submitted_form')
                    ->label('تعبئة النموذج')
                    ->placeholder('الكل')
                    ->trueLabel('أرسلوا النموذج')
                    ->falseLabel('لم يرسلوا')
                    ->queries(
                        true: fn ($query) => $query->submittedForm(),
                        false: fn ($query) => $query->notSubmittedForm(),
                        blank: fn ($query) => $query,
                    ),
                TernaryFilter::make('is_active')
                    ->label('الحالة')
                    ->trueLabel('نشط')
                    ->falseLabel('غير نشط')
                    ->placeholder('الكل'),
                TernaryFilter::make('family_cards_incomplete')
                    ->label('طباعة العائلة')
                    ->placeholder('الكل')
                    ->trueLabel('غير مكتملة')
                    ->falseLabel('مكتملة بالكامل')
                    ->queries(
                        true: fn ($query) => InsuranceCardFamily::constrainEmployeeIncomplete($query),
                        false: fn ($query) => InsuranceCardFamily::constrainEmployeeComplete($query),
                        blank: fn ($query) => $query,
                    ),
            ])
            ->recordActions([
                ViewAction::make()
                    ->label('الملف'),
            ])
            ->toolbarActions([]);
    }

    /**
     * The review time of each employee's latest submitted registration.
     */
    private static function latestReviewedAtSubquery(): Builder
    {
        return MedicalRegistration::query()
            ->select('reviewed_at')
            ->whereColumn('medical_registrations.employee_id', 'employees.id')
            ->whereIn('status', Employee::submittedFormStatuses())
            ->orderByDesc('id')
            ->limit(1);
    }

    private static function canManageInsuranceCards(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->canManageInsuranceCards();
    }
}
