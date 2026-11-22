<?php

namespace App\Support;

use App\Enums\RegistrationStatus;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ApprovedUnprintedEmployeesExport
{
    public const STATUS = 'مقبول - غير مطبوع';

    /**
     * @return list<string>
     */
    public static function headings(): array
    {
        return ['الاسم', 'الرقم التأميني', 'الرقم الوطني', 'مكان العمل', 'رقم المرجع', 'تاريخ القبول', 'الحالة'];
    }

    /**
     * Employees whose latest submitted registration is approved but whose own card is not marked as printed.
     *
     * @return Builder<Employee>
     */
    public static function query(): Builder
    {
        return Employee::query()
            ->whereNull('card_printed_at')
            ->whereHas(
                'latestSubmittedRegistration',
                fn (Builder $query) => $query->where('status', RegistrationStatus::Approved->value),
            )
            ->with('latestSubmittedRegistration')
            ->orderBy('full_name')
            ->orderBy('id');
    }

    /**
     * @return list<array{name: string, employee_number: string, national_id: string, workplace: string, reference_number: string, approved_at: string, status: string}>
     */
    public static function rows(): array
    {
        return self::query()
            ->get()
            ->map(function (Employee $employee): array {
                $registration = $employee->latestSubmittedRegistration;

                return [
                    'name' => $employee->full_name ?: ($registration?->full_name ?: '—'),
                    'employee_number' => (string) ($employee->employee_number ?: '—'),
                    'national_id' => (string) ($employee->national_id ?: '—'),
                    'workplace' => $employee->workplaceLabel()
                        ?? $registration?->workplaceLabel()
                        ?? '—',
                    'reference_number' => $registration?->reference_number ?: '—',
                    'approved_at' => $registration?->reviewed_at
                        ?->timezone(PrintedEmployeesPeriodExport::TIMEZONE)
                        ->format('Y-m-d H:i') ?? '—',
                    'status' => self::STATUS,
                ];
            })
            ->values()
            ->all();
    }

    public static function binary(): string
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getDefaultStyle()->getFont()->setName('Tahoma')->setSize(11);

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('مقبول غير مطبوع');
        $sheet->setRightToLeft(true);

        $headings = self::headings();
        $lastColumn = chr(ord('A') + count($headings) - 1);

        foreach ($headings as $index => $heading) {
            $sheet->setCellValueExplicit(chr(ord('A') + $index).'1', $heading, DataType::TYPE_STRING);
        }

        $headerRange = 'A1:'.$lastColumn.'1';
        $sheet->getStyle($headerRange)->getFont()->setBold(true);
        $sheet->getStyle($headerRange)->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()
            ->setRGB('1E3A5F');
        $sheet->getStyle($headerRange)->getFont()->getColor()->setRGB('FFFFFF');

        $rowNumber = 2;

        foreach (self::rows() as $row) {
            foreach (array_values($row) as $index => $value) {
                $sheet->setCellValueExplicit(chr(ord('A') + $index).$rowNumber, $value, DataType::TYPE_STRING);
            }

            $rowNumber++;
        }

        $lastRow = max(1, $rowNumber - 1);
        $sheet->getStyle('A1:A'.$lastRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle('B1:'.$lastColumn.$lastRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        foreach (['A' => 36, 'B' => 16, 'C' => 18, 'D' => 30, 'E' => 16, 'F' => 18, 'G' => 20] as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }

        $writer = new Xlsx($spreadsheet);

        ob_start();
        $writer->save('php://output');

        return (string) ob_get_clean();
    }

    public static function download(): StreamedResponse
    {
        $binary = self::binary();
        $filename = 'المقبولين-غير-المطبوعين-'.now(PrintedEmployeesPeriodExport::TIMEZONE)->format('Y-m-d_H-i').'.xlsx';

        return response()->streamDownload(
            function () use ($binary): void {
                echo $binary;
            },
            $filename,
            [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ],
        );
    }
}
