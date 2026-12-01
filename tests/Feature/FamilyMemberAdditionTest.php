<?php

use App\Enums\BeneficiaryRelationship;
use App\Enums\CardDeliveryRecipient;
use App\Enums\FamilyMemberAdditionStatus;
use App\Enums\Gender;
use App\Enums\MaritalStatus;
use App\Enums\RegistrationStatus;
use App\Filament\Resources\FamilyMemberAdditions\Pages\ListFamilyMemberAdditions;
use App\Filament\Resources\MedicalRegistrations\Pages\ViewMedicalRegistration;
use App\Livewire\MedicalRegistrationForm;
use App\Models\Beneficiary;
use App\Models\Employee;
use App\Models\FamilyMemberAddition;
use App\Models\MedicalRegistration;
use App\Models\User;
use App\Services\FamilyAdditionService;
use App\Settings\RegistrationSettings;
use App\Support\LibyanNationalId;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $settings = app(RegistrationSettings::class);
    $settings->form_enabled = true;
    $settings->save();

    Storage::fake('local');
});

/**
 * An approved, delivered married male employee with one approved wife.
 *
 * @return array{employee: Employee, registration: MedicalRegistration, wife: Beneficiary}
 */
function approvedFamily(bool $openForAdditions = false): array
{
    $nationalId = LibyanNationalId::generate(Gender::Male, 1980);

    $employee = Employee::factory()->create([
        'employee_number' => '8800',
        'national_id' => $nationalId,
        'full_name' => 'سالم المعتمد',
        'workplace' => 'general_admin',
    ]);

    $registration = MedicalRegistration::factory()->approved()->create([
        'employee_id' => $employee->id,
        'employee_number' => '8800',
        'national_id' => $nationalId,
        'full_name' => 'سالم المعتمد',
        'gender' => Gender::Male,
        'marital_status' => MaritalStatus::Married,
        'beneficiaries_count' => 1,
        'reference_number' => 'SC26-08800',
        'family_additions_opened_at' => $openForAdditions ? now() : null,
    ]);

    $wife = Beneficiary::factory()->create([
        'medical_registration_id' => $registration->id,
        'full_name' => 'مريم الزوجة',
        'relationship' => BeneficiaryRelationship::Spouse,
    ]);

    $employee->markCardsDelivered(User::factory()->hr()->create(), CardDeliveryRecipient::Employee);

    return ['employee' => $employee->fresh(), 'registration' => $registration->fresh(), 'wife' => $wife];
}

function loginAsEmployee(Employee $employee): Testable
{
    return Livewire::test(MedicalRegistrationForm::class)
        ->set('employeeNumber', $employee->employee_number)
        ->set('nationalId', $employee->national_id)
        ->set('consent', true)
        ->call('verifyIdentity');
}

function fillNewSon(Testable $component, string $name, string $nationalId): Testable
{
    return $component
        ->call('toggleBeneficiaryForm')
        ->set('beneficiaryName', $name)
        ->set('beneficiaryRelationship', 'son')
        ->set('beneficiaryIsLibyan', true)
        ->set('beneficiaryNationalId', $nationalId)
        ->set('beneficiaryDateOfBirth', LibyanNationalId::birthYear($nationalId).'-03-15')
        ->set('beneficiaryBloodType', 'o_positive')
        ->set('beneficiaryPhoto', UploadedFile::fake()->image('son.jpg'));
}

it('keeps an approved registration fully locked until additions are opened', function () {
    ['employee' => $employee] = approvedFamily();

    loginAsEmployee($employee)
        ->assertSet('approvedLocked', true)
        ->assertSet('addingFamilyMembers', false)
        ->call('toggleBeneficiaryForm')
        ->assertSet('showBeneficiaryForm', false);

    expect(FamilyMemberAddition::query()->count())->toBe(0);
});

it('lets support open and close family additions on an approved registration', function () {
    ['registration' => $registration] = approvedFamily();
    $this->actingAs(User::factory()->smartCare()->create());

    Livewire::test(ViewMedicalRegistration::class, ['record' => $registration->getRouteKey()])
        ->assertActionHidden('closeFamilyAdditions')
        ->callAction('openFamilyAdditions')
        ->assertNotified();

    expect($registration->fresh()->familyAdditionsAreOpen())->toBeTrue()
        ->and($registration->fresh()->status)->toBe(RegistrationStatus::Approved);

    Livewire::test(ViewMedicalRegistration::class, ['record' => $registration->getRouteKey()])
        ->assertActionHidden('openFamilyAdditions')
        ->callAction('closeFamilyAdditions');

    expect($registration->fresh()->familyAdditionsAreOpen())->toBeFalse();
});

it('does not offer additions on a registration that is not approved', function () {
    $registration = MedicalRegistration::factory()->submitted()->create();
    $this->actingAs(User::factory()->smartCare()->create());

    Livewire::test(ViewMedicalRegistration::class, ['record' => $registration->getRouteKey()])
        ->assertActionHidden('openFamilyAdditions');
});

it('lets the employee add a forgotten family member without touching the approved family', function () {
    ['employee' => $employee, 'registration' => $registration, 'wife' => $wife] = approvedFamily(openForAdditions: true);
    $sonNationalId = LibyanNationalId::generate(Gender::Male, 2012);

    $component = loginAsEmployee($employee)
        ->assertSet('addingFamilyMembers', true)
        ->assertSet('approvedLocked', false)
        ->assertSee('إضافة أفراد العائلة')
        ->assertSee('مريم الزوجة');

    fillNewSon($component, 'يوسف سالم', $sonNationalId)
        ->call('saveBeneficiary')
        ->assertHasNoErrors();

    $addition = FamilyMemberAddition::query()->sole();

    expect($addition->status)->toBe(FamilyMemberAdditionStatus::Draft)
        ->and($addition->national_id)->toBe($sonNationalId)
        ->and($addition->photo_path)->not->toBeNull()
        ->and(Storage::disk('local')->exists($addition->photo_path))->toBeTrue()
        ->and($registration->beneficiaries()->pluck('id')->all())->toBe([$wife->id])
        ->and($registration->fresh()->status)->toBe(RegistrationStatus::Approved)
        ->and($registration->fresh()->beneficiaries_count)->toBe(1);
});

it('does not let the employee change the approved family or the registration while adding', function () {
    ['employee' => $employee, 'registration' => $registration, 'wife' => $wife] = approvedFamily(openForAdditions: true);

    loginAsEmployee($employee)
        ->call('editBeneficiary', 0)
        ->assertSet('editingBeneficiaryIndex', null)
        ->call('deleteBeneficiary', 0)
        ->set('address', 'عنوان جديد')
        ->call('saveEmployeeDetails')
        ->call('submitRegistration');

    expect($wife->fresh())->not->toBeNull()
        ->and($registration->fresh()->address)->not->toBe('عنوان جديد')
        ->and($registration->fresh()->status)->toBe(RegistrationStatus::Approved);
});

it('checks additions against the whole approved family', function () {
    ['employee' => $employee] = approvedFamily(openForAdditions: true);

    // Marital status always comes from the approved registration, not the browser.
    $component = loginAsEmployee($employee)->set('maritalStatus', 'single');

    fillNewSon($component, 'ابن', LibyanNationalId::generate(Gender::Male, 2014))
        ->call('saveBeneficiary')
        ->assertHasNoErrors();

    fillNewSon($component, 'ابن مكرر', FamilyMemberAddition::query()->sole()->national_id)
        ->call('saveBeneficiary')
        ->assertHasErrors('beneficiaryNationalId');

    expect(FamilyMemberAddition::query()->count())->toBe(1);
});

it('rejects a national id already waiting for review in another family', function () {
    ['employee' => $employee] = approvedFamily(openForAdditions: true);
    $taken = FamilyMemberAddition::factory()->pending()->create();

    fillNewSon(loginAsEmployee($employee), 'ابن', $taken->national_id)
        ->call('saveBeneficiary')
        ->assertHasErrors('beneficiaryNationalId');
});

it('sends additions for review, closes the window and keeps them out of the accepted api', function () {
    ['employee' => $employee, 'registration' => $registration] = approvedFamily(openForAdditions: true);

    fillNewSon(loginAsEmployee($employee), 'يوسف سالم', LibyanNationalId::generate(Gender::Male, 2012))
        ->call('saveBeneficiary')
        ->call('submitFamilyAdditions')
        ->assertHasNoErrors();

    $addition = FamilyMemberAddition::query()->sole();

    expect($addition->status)->toBe(FamilyMemberAdditionStatus::Pending)
        ->and($addition->submitted_at)->not->toBeNull()
        ->and($registration->fresh()->familyAdditionsAreOpen())->toBeFalse()
        ->and(Beneficiary::query()->where('full_name', 'يوسف سالم')->exists())->toBeFalse();

    loginAsEmployee($employee)
        ->assertSet('approvedLocked', true)
        ->assertSet('addingFamilyMembers', false)
        ->assertSee('أفراد العائلة الذين أضفتهم بانتظار المراجعة', false);

    $this->withHeader('X-Api-Key', 'test-accepted-registrations-key')
        ->getJson('/api/accepted-employees')
        ->assertOk()
        ->assertJsonCount(1, 'data.0.family_members')
        ->assertJsonMissing(['full_name' => 'يوسف سالم']);

    $this->withHeader('X-Api-Key', 'test-accepted-registrations-key')
        ->getJson('/api/accepted-family-additions')
        ->assertOk()
        ->assertJsonCount(0, 'data');
});

it('does not send anything when there is nothing new', function () {
    ['employee' => $employee, 'registration' => $registration] = approvedFamily(openForAdditions: true);

    loginAsEmployee($employee)
        ->call('submitFamilyAdditions')
        ->assertHasErrors('submit');

    expect($registration->fresh()->familyAdditionsAreOpen())->toBeTrue();
});

it('approves an addition into a real family member with a card', function () {
    ['registration' => $registration, 'wife' => $wife] = approvedFamily();
    $addition = FamilyMemberAddition::factory()->pending()->create([
        'medical_registration_id' => $registration->id,
        'full_name' => 'يوسف سالم',
    ]);
    $this->actingAs($reviewer = User::factory()->smartCare()->create());

    Livewire::test(ListFamilyMemberAdditions::class)
        ->assertCanSeeTableRecords([$addition])
        ->callAction(TestAction::make('approve')->table($addition))
        ->assertNotified('تم اعتماد يوسف سالم');

    $addition->refresh();
    $beneficiary = $addition->beneficiary;

    expect($addition->status)->toBe(FamilyMemberAdditionStatus::Approved)
        ->and($addition->reviewed_by)->toBe($reviewer->id)
        ->and($beneficiary)->not->toBeNull()
        ->and($beneficiary->medical_registration_id)->toBe($registration->id)
        ->and($beneficiary->national_id)->toBe($addition->national_id)
        ->and($beneficiary->relationship)->toBe(BeneficiaryRelationship::Son)
        ->and($beneficiary->card_number)->not->toBeNull()
        ->and($beneficiary->card_printed_at)->toBeNull()
        ->and($wife->fresh()->id)->toBe($wife->id)
        ->and($registration->fresh()->beneficiaries_count)->toBe(2)
        ->and($registration->fresh()->status)->toBe(RegistrationStatus::Approved);
});

it('declines an addition with a reason and reopens additions so the employee can fix it', function () {
    ['employee' => $employee, 'registration' => $registration] = approvedFamily();
    $sonNationalId = LibyanNationalId::generate(Gender::Male, 2012);
    $addition = FamilyMemberAddition::factory()->pending()->create([
        'medical_registration_id' => $registration->id,
        'full_name' => 'يوسف سالم',
        'national_id' => $sonNationalId,
        'date_of_birth' => '2012-03-15',
    ]);
    $this->actingAs(User::factory()->smartCare()->create());

    Livewire::test(ListFamilyMemberAdditions::class)
        ->callAction(TestAction::make('decline')->table($addition), ['review_note' => 'الصورة غير واضحة'])
        ->assertNotified();

    expect($addition->fresh()->status)->toBe(FamilyMemberAdditionStatus::Declined)
        ->and($addition->fresh()->beneficiary_id)->toBeNull()
        ->and($registration->fresh()->familyAdditionsAreOpen())->toBeTrue();

    auth()->logout();

    $component = loginAsEmployee($employee)
        ->assertSet('addingFamilyMembers', true)
        ->assertSee('الصورة غير واضحة');

    $index = collect($component->get('beneficiaries'))
        ->search(fn (array $member): bool => ($member['addition_id'] ?? null) === $addition->id);

    $component
        ->call('editBeneficiary', $index)
        ->assertSet('editingBeneficiaryIndex', $index)
        ->set('beneficiaryPhoto', UploadedFile::fake()->image('clear.jpg'))
        ->call('saveBeneficiary')
        ->assertHasNoErrors()
        ->call('submitFamilyAdditions')
        ->assertHasNoErrors();

    expect($addition->fresh()->status)->toBe(FamilyMemberAdditionStatus::Pending)
        ->and($addition->fresh()->review_note)->toBeNull();
});

it('refuses to approve when the national id was registered elsewhere meanwhile', function () {
    ['registration' => $registration] = approvedFamily();
    $addition = FamilyMemberAddition::factory()->pending()->create([
        'medical_registration_id' => $registration->id,
    ]);
    Beneficiary::factory()->create(['national_id' => $addition->national_id]);

    expect(fn () => app(FamilyAdditionService::class)->approve($addition, User::factory()->smartCare()->create()))
        ->toThrow(InvalidArgumentException::class);

    expect($addition->fresh()->status)->toBe(FamilyMemberAdditionStatus::Pending)
        ->and($registration->beneficiaries()->count())->toBe(1);
});

it('lists approved additions in the additions api and the normal accepted api', function () {
    ['registration' => $registration] = approvedFamily();
    $addition = FamilyMemberAddition::factory()->pending()->create([
        'medical_registration_id' => $registration->id,
        'full_name' => 'يوسف سالم',
    ]);
    app(FamilyAdditionService::class)->approve($addition, User::factory()->smartCare()->create());
    $addition->refresh();

    $this->withHeader('X-Api-Key', 'test-accepted-registrations-key')
        ->getJson('/api/accepted-family-additions')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.addition_id', $addition->id)
        ->assertJsonPath('data.0.employee.id', $registration->employee_id)
        ->assertJsonPath('data.0.employee.employee_number', '8800')
        ->assertJsonPath('data.0.employee.national_id', $registration->national_id)
        ->assertJsonPath('data.0.family_member.id', $addition->beneficiary_id)
        ->assertJsonPath('data.0.family_member.full_name', 'يوسف سالم')
        ->assertJsonPath('data.0.family_member.relationship', 'son');

    $this->withHeader('X-Api-Key', 'test-accepted-registrations-key')
        ->getJson('/api/accepted-family-additions?since='.urlencode(now()->addMinute()->toIso8601String()))
        ->assertOk()
        ->assertJsonCount(0, 'data');

    $this->withHeader('X-Api-Key', 'test-accepted-registrations-key')
        ->getJson('/api/accepted-employees')
        ->assertOk()
        ->assertJsonCount(2, 'data.0.family_members');
});

it('protects the additions api with the api key', function () {
    $this->getJson('/api/accepted-family-additions')->assertUnauthorized();
});

it('serves an addition photo only to its owner or staff', function () {
    ['registration' => $registration] = approvedFamily(openForAdditions: true);
    $addition = FamilyMemberAddition::factory()->create([
        'medical_registration_id' => $registration->id,
        'photo_path' => 'registrations/x/addition.jpg',
    ]);
    Storage::disk('local')->put('registrations/x/addition.jpg', 'photo');
    $url = route('registration.documents.addition', ['registration' => $registration, 'addition' => $addition]);

    $this->get($url)->assertForbidden();

    $this->withSession(['registration_id' => $registration->id])->get($url)->assertOk();

    $other = FamilyMemberAddition::factory()->create(['photo_path' => 'registrations/x/addition.jpg']);

    $this->withSession(['registration_id' => $registration->id])
        ->get(route('registration.documents.addition', ['registration' => $registration, 'addition' => $other]))
        ->assertNotFound();
});
