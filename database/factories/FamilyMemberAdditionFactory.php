<?php

namespace Database\Factories;

use App\Enums\BeneficiaryRelationship;
use App\Enums\BloodType;
use App\Enums\FamilyMemberAdditionStatus;
use App\Enums\Gender;
use App\Models\FamilyMemberAddition;
use App\Models\MedicalRegistration;
use App\Support\LibyanNationalId;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FamilyMemberAddition>
 */
class FamilyMemberAdditionFactory extends Factory
{
    protected $model = FamilyMemberAddition::class;

    public function definition(): array
    {
        $birthYear = fake()->numberBetween(2005, 2020);

        return [
            'medical_registration_id' => MedicalRegistration::factory()->approved(),
            'status' => FamilyMemberAdditionStatus::Draft,
            'full_name' => fake()->name(),
            'relationship' => BeneficiaryRelationship::Son,
            'is_libyan' => true,
            'nationality' => null,
            'national_id' => LibyanNationalId::generate(Gender::Male, $birthYear),
            'passport_number' => null,
            'date_of_birth' => sprintf('%d-%02d-%02d', $birthYear, fake()->numberBetween(1, 12), fake()->numberBetween(1, 28)),
            'blood_type' => BloodType::OPositive,
            'has_chronic_conditions' => false,
            'chronic_conditions' => null,
            'has_tumor' => false,
            'has_surgery_history' => false,
            'uses_medical_devices' => false,
            'hospitalized_recently' => false,
            'traveled_for_treatment' => false,
            'photo_path' => 'registrations/demo/addition.jpg',
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (): array => [
            'status' => FamilyMemberAdditionStatus::Pending,
            'submitted_at' => now(),
        ]);
    }

    public function declined(): static
    {
        return $this->pending()->state(fn (): array => [
            'status' => FamilyMemberAdditionStatus::Declined,
            'reviewed_at' => now(),
            'review_note' => 'الصورة غير واضحة',
        ]);
    }
}
