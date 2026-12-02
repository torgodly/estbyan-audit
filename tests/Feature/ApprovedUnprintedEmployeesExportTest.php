<?php

use App\Filament\Pages\ExportApprovedUnprinted;
use App\Filament\Pages\ExportPrintedCards;
use App\Filament\Resources\MedicalRegistrations\Pages\ListMedicalRegistrations;
use App\Models\Employee;
use App\Models\MedicalRegistration;
use App\Models\User;
use App\Support\ApprovedUnprintedEmployeesExport;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;

it('exports only approved employees whose card is not printed', function () {
    $approvedUnprinted = Employee::factory()->create([
        'full_name' => 'مقبول غير مطبوع',
        'workplace' => 'tripoli',
        'card_printed_at' => null,
    ]);
    MedicalRegistration::factory()->approved()->create(['employee_id' => $approvedUnprinted->id]);

    $approvedPrinted = Employee::factory()->create([
        'full_name' => 'مقبول مطبوع',
        'card_printed_at' => now(),
    ]);
    MedicalRegistration::factory()->approved()->create(['employee_id' => $approvedPrinted->id]);

    $pending = Employee::factory()->create([
        'full_name' => 'قيد المراجعة',
        'card_printed_at' => null,
    ]);
    MedicalRegistration::factory()->submitted()->create(['employee_id' => $pending->id]);

    Employee::factory()->create([
        'full_name' => 'بدون طلب',
        'card_printed_at' => null,
    ]);

    $rows = ApprovedUnprintedEmployeesExport::rows();

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['name'])->toBe('مقبول غير مطبوع')
        ->and($rows[0]['workplace'])->toBe('طرابلس')
        ->and($rows[0]['status'])->toBe('مقبول - غير مطبوع');
});

it('ignores an older approval when the latest registration is not approved', function () {
    $employee = Employee::factory()->create(['card_printed_at' => null]);
    MedicalRegistration::factory()->approved()->create(['employee_id' => $employee->id]);
    MedicalRegistration::factory()->declined()->create(['employee_id' => $employee->id]);

    expect(ApprovedUnprintedEmployeesExport::rows())->toBeEmpty();
});

it('builds an arabic excel workbook of approved unprinted employees', function () {
    $employee = Employee::factory()->create([
        'full_name' => 'نورة العابد',
        'card_printed_at' => null,
    ]);
    MedicalRegistration::factory()->approved()->create(['employee_id' => $employee->id]);

    $temporary = tempnam(sys_get_temp_dir(), 'approved-unprinted-');
    file_put_contents($temporary, ApprovedUnprintedEmployeesExport::binary());

    $sheet = IOFactory::load($temporary)->getActiveSheet();
    unlink($temporary);

    expect($sheet->getRightToLeft())->toBeTrue()
        ->and($sheet->getCell('A1')->getValue())->toBe('الاسم')
        ->and($sheet->getCell('G1')->getValue())->toBe('الحالة')
        ->and($sheet->getCell('A2')->getValue())->toBe('نورة العابد')
        ->and($sheet->getCell('G2')->getValue())->toBe('مقبول - غير مطبوع');
});

it('downloads the approved unprinted export from the export page', function () {
    $this->actingAs(User::factory()->smartCare()->create());

    Livewire::test(ExportPrintedCards::class)
        ->assertSee('تصدير المقبولين غير المطبوعين')
        ->call('exportApprovedUnprinted')
        ->assertFileDownloaded();
});

it('lets hr users download the approved unprinted export', function () {
    $this->actingAs(User::factory()->hr()->create());

    Livewire::test(ExportApprovedUnprinted::class)
        ->assertSuccessful()
        ->assertSee('تصدير المقبولين غير المطبوعين')
        ->call('exportApprovedUnprinted')
        ->assertFileDownloaded();
});

it('keeps the hr approved unprinted page out of smart care navigation', function () {
    $this->actingAs(User::factory()->smartCare()->create());

    Livewire::test(ExportApprovedUnprinted::class)->assertForbidden();
});

it('filters requests to approved employees whose card is not printed', function () {
    $approvedUnprinted = Employee::factory()->create(['card_printed_at' => null]);
    $match = MedicalRegistration::factory()->approved()->create(['employee_id' => $approvedUnprinted->id]);

    $approvedPrinted = Employee::factory()->create(['card_printed_at' => now()]);
    $printed = MedicalRegistration::factory()->approved()->create(['employee_id' => $approvedPrinted->id]);

    $pendingEmployee = Employee::factory()->create(['card_printed_at' => null]);
    $pending = MedicalRegistration::factory()->submitted()->create(['employee_id' => $pendingEmployee->id]);

    $supersededEmployee = Employee::factory()->create(['card_printed_at' => null]);
    $superseded = MedicalRegistration::factory()->approved()->create(['employee_id' => $supersededEmployee->id]);
    $declined = MedicalRegistration::factory()->declined()->create(['employee_id' => $supersededEmployee->id]);

    $this->actingAs(User::factory()->hr()->create());

    Livewire::test(ListMedicalRegistrations::class)
        ->set('activeTab', 'all')
        ->filterTable('approved_unprinted')
        ->assertCanSeeTableRecords([$match])
        ->assertCanNotSeeTableRecords([$printed, $pending, $superseded, $declined]);
});
