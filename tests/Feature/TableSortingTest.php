<?php

use App\Enums\FamilyMemberAdditionStatus;
use App\Filament\Resources\Employees\Pages\ListEmployees;
use App\Filament\Resources\FamilyMemberAdditions\Pages\ListFamilyMemberAdditions;
use App\Filament\Resources\MedicalRegistrations\Pages\ListMedicalRegistrations;
use App\Models\Beneficiary;
use App\Models\Employee;
use App\Models\FamilyMemberAddition;
use App\Models\MedicalRegistration;
use App\Models\User;
use Livewire\Livewire;

it('sorts every employees table column in both directions', function () {
    MedicalRegistration::factory()->approved()->count(2)->create();
    $this->actingAs(User::factory()->smartCare()->create());

    $component = Livewire::test(ListEmployees::class);

    foreach ([
        'full_name', 'employee_number', 'card_number', 'card_printed_at', 'printed_family_cards',
        'unprinted_family_cards', 'national_id', 'workplace', 'has_submitted_form',
        'latestSubmittedRegistration.status', 'latestSubmittedRegistration.submitted_at',
        'latestSubmittedRegistration.reviewed_at', 'latestSubmittedRegistration.reference_number',
        'is_active', 'medical_registrations_count',
    ] as $column) {
        $component->assertTableColumnExists($column, fn ($tableColumn): bool => $tableColumn->isSortable())
            ->sortTable($column)
            ->assertSuccessful()
            ->sortTable($column, 'desc')
            ->assertSuccessful();
    }
});

it('sorts every registrations table column in both directions', function () {
    MedicalRegistration::factory()->approved()->count(2)->create();
    $this->actingAs(User::factory()->smartCare()->create());

    $component = Livewire::test(ListMedicalRegistrations::class)->set('activeTab', 'all');

    foreach ([
        'reference_number', 'full_name', 'employee_number', 'national_id', 'workplace', 'city', 'status',
        'beneficiaries_count', 'printed_family_cards', 'unprinted_family_cards', 'reviewer.name',
        'reviewed_at', 'submitted_at', 'pending_age', 'created_at',
    ] as $column) {
        $component->assertTableColumnExists($column, fn ($tableColumn): bool => $tableColumn->isSortable())
            ->sortTable($column)
            ->assertSuccessful()
            ->sortTable($column, 'desc')
            ->assertSuccessful();
    }
});

it('sorts every family additions table column in both directions', function () {
    FamilyMemberAddition::factory()->pending()->count(2)->create();
    $this->actingAs(User::factory()->smartCare()->create());

    $component = Livewire::test(ListFamilyMemberAdditions::class);

    foreach (['full_name', 'medicalRegistration.full_name', 'status', 'submitted_at', 'reviewed_at'] as $column) {
        $component->assertTableColumnExists($column, fn ($tableColumn): bool => $tableColumn->isSortable())
            ->sortTable($column)
            ->assertSuccessful()
            ->sortTable($column, 'desc')
            ->assertSuccessful();
    }
});

it('orders registrations by printed family cards', function () {
    $none = MedicalRegistration::factory()->approved()->create();
    $two = MedicalRegistration::factory()->approved()->create();
    $two->employee->update(['card_printed_at' => now()]);
    Beneficiary::factory()->create(['medical_registration_id' => $two->id, 'card_printed_at' => now()]);

    $this->actingAs(User::factory()->smartCare()->create());

    Livewire::test(ListMedicalRegistrations::class)
        ->set('activeTab', 'all')
        ->sortTable('printed_family_cards', 'desc')
        ->assertCanSeeTableRecords([$two, $none], inOrder: true)
        ->sortTable('unprinted_family_cards', 'desc')
        ->assertCanSeeTableRecords([$none, $two], inOrder: true);
});

it('orders employees by printed family cards', function () {
    $none = MedicalRegistration::factory()->approved()->create()->employee;
    $registration = MedicalRegistration::factory()->approved()->create();
    $two = $registration->employee;
    $two->update(['card_printed_at' => now()]);
    Beneficiary::factory()->create(['medical_registration_id' => $registration->id, 'card_printed_at' => now()]);

    $this->actingAs(User::factory()->smartCare()->create());

    Livewire::test(ListEmployees::class)
        ->sortTable('printed_family_cards', 'desc')
        ->assertCanSeeTableRecords([$two, $none], inOrder: true)
        ->sortTable('unprinted_family_cards', 'desc')
        ->assertCanSeeTableRecords([$none, $two], inOrder: true);
});

it('filters registrations to reviewed ones ordered by latest approval or rejection', function () {
    $older = MedicalRegistration::factory()->approved()->create(['reviewed_at' => now()->subDays(3)]);
    $newer = MedicalRegistration::factory()->declined()->create(['reviewed_at' => now()->subDay()]);
    $pending = MedicalRegistration::factory()->submitted()->create();

    $this->actingAs(User::factory()->smartCare()->create());

    Livewire::test(ListMedicalRegistrations::class)
        ->set('activeTab', 'all')
        ->filterTable('latest_review', 'desc')
        ->assertCanSeeTableRecords([$newer, $older], inOrder: true)
        ->assertCanNotSeeTableRecords([$pending])
        ->filterTable('latest_review', 'asc')
        ->assertCanSeeTableRecords([$older, $newer], inOrder: true);
});

it('filters employees to reviewed ones ordered by latest approval or rejection', function () {
    $older = MedicalRegistration::factory()->approved()->create(['reviewed_at' => now()->subDays(3)])->employee;
    $newer = MedicalRegistration::factory()->declined()->create(['reviewed_at' => now()->subDay()])->employee;
    $pending = MedicalRegistration::factory()->submitted()->create()->employee;
    $notSubmitted = Employee::factory()->create();

    $this->actingAs(User::factory()->smartCare()->create());

    Livewire::test(ListEmployees::class)
        ->filterTable('latest_review', 'desc')
        ->assertCanSeeTableRecords([$newer, $older], inOrder: true)
        ->assertCanNotSeeTableRecords([$pending, $notSubmitted])
        ->filterTable('latest_review', 'asc')
        ->assertCanSeeTableRecords([$older, $newer], inOrder: true);
});

it('filters family additions to reviewed ones ordered by latest approval or rejection', function () {
    $older = FamilyMemberAddition::factory()->declined()->create(['reviewed_at' => now()->subDays(3)]);
    $newer = FamilyMemberAddition::factory()->declined()->create([
        'status' => FamilyMemberAdditionStatus::Approved,
        'reviewed_at' => now()->subDay(),
    ]);
    $pending = FamilyMemberAddition::factory()->pending()->create();

    $this->actingAs(User::factory()->smartCare()->create());

    Livewire::test(ListFamilyMemberAdditions::class)
        ->removeTableFilter('status')
        ->filterTable('latest_review', 'desc')
        ->assertCanSeeTableRecords([$newer, $older], inOrder: true)
        ->assertCanNotSeeTableRecords([$pending])
        ->filterTable('latest_review', 'asc')
        ->assertCanSeeTableRecords([$older, $newer], inOrder: true);
});
