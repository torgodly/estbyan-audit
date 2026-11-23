<?php

namespace App\Filament\Widgets;

use App\Models\Employee;
use App\Models\MedicalRegistration;
use App\Support\InsuranceCardFamily;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class PrintedCardsStatsOverview extends StatsOverviewWidget
{
    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    /**
     * @return array{employees: int, family_members: int, total: int}
     */
    public static function fullyPrintedCardCounts(): array
    {
        $employees = 0;
        $familyMembers = 0;

        InsuranceCardFamily::constrainEmployeeComplete(Employee::query())
            ->select('id')
            ->with([
                'latestSubmittedRegistration' => fn ($query) => $query->withCount('beneficiaries'),
                'latestMedicalRegistration' => fn ($query) => $query->withCount('beneficiaries'),
            ])
            ->chunkById(500, function ($chunk) use (&$employees, &$familyMembers): void {
                foreach ($chunk as $employee) {
                    /** @var MedicalRegistration|null $registration */
                    $registration = InsuranceCardFamily::registrationFor($employee);

                    $employees++;
                    $familyMembers += (int) ($registration?->beneficiaries_count ?? 0);
                }
            });

        return [
            'employees' => $employees,
            'family_members' => $familyMembers,
            'total' => $employees + $familyMembers,
        ];
    }

    protected function getStats(): array
    {
        $counts = self::fullyPrintedCardCounts();

        return [
            Stat::make('إجمالي البطاقات المطبوعة', number_format($counts['total']))
                ->description('بطاقات الموظفين وأفراد العائلة')
                ->color('primary')
                ->icon('heroicon-o-identification'),
            Stat::make('بطاقات الموظفين', number_format($counts['employees']))
                ->description('عائلات مطبوعة بالكامل')
                ->color('success')
                ->icon('heroicon-o-user'),
            Stat::make('بطاقات أفراد العائلة', number_format($counts['family_members']))
                ->description('الأزواج والأبناء والوالدين')
                ->color('info')
                ->icon('heroicon-o-user-group'),
        ];
    }
}
