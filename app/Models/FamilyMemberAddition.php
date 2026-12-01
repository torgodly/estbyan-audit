<?php

namespace App\Models;

use App\Enums\BeneficiaryRelationship;
use App\Enums\BloodType;
use App\Enums\FamilyMemberAdditionStatus;
use Database\Factories\FamilyMemberAdditionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A family member added by an employee after their registration was approved.
 * It stays here (invisible to cards, reports and the API) until a reviewer
 * approves it, which creates the real {@see Beneficiary}.
 */
#[Fillable([
    'medical_registration_id',
    'beneficiary_id',
    'status',
    'full_name',
    'relationship',
    'is_libyan',
    'nationality',
    'national_id',
    'passport_number',
    'date_of_birth',
    'blood_type',
    'has_chronic_conditions',
    'chronic_conditions',
    'has_tumor',
    'has_surgery_history',
    'uses_medical_devices',
    'hospitalized_recently',
    'traveled_for_treatment',
    'photo_path',
    'submitted_at',
    'reviewed_at',
    'reviewed_by',
    'review_note',
])]
class FamilyMemberAddition extends Model
{
    /** @use HasFactory<FamilyMemberAdditionFactory> */
    use HasFactory, SoftDeletes;

    protected $attributes = [
        'is_libyan' => true,
    ];

    protected function casts(): array
    {
        return [
            'status' => FamilyMemberAdditionStatus::class,
            'relationship' => BeneficiaryRelationship::class,
            'blood_type' => BloodType::class,
            'is_libyan' => 'boolean',
            'date_of_birth' => 'date',
            'has_chronic_conditions' => 'boolean',
            'chronic_conditions' => 'array',
            'has_tumor' => 'boolean',
            'has_surgery_history' => 'boolean',
            'uses_medical_devices' => 'boolean',
            'hospitalized_recently' => 'boolean',
            'traveled_for_treatment' => 'boolean',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function medicalRegistration(): BelongsTo
    {
        return $this->belongsTo(MedicalRegistration::class);
    }

    public function beneficiary(): BelongsTo
    {
        return $this->belongsTo(Beneficiary::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @param  Builder<FamilyMemberAddition>  $query
     * @return Builder<FamilyMemberAddition>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', FamilyMemberAdditionStatus::Pending);
    }

    /**
     * Not approved yet (draft, pending or declined). These still hold their
     * identity, so no other family may take the same national ID meanwhile.
     *
     * @param  Builder<FamilyMemberAddition>  $query
     * @return Builder<FamilyMemberAddition>
     */
    public function scopeOutstanding(Builder $query): Builder
    {
        return $query->where('status', '!=', FamilyMemberAdditionStatus::Approved);
    }

    public function isPending(): bool
    {
        return $this->status === FamilyMemberAdditionStatus::Pending;
    }

    public function isEditableByEmployee(): bool
    {
        return $this->status->isEditableByEmployee();
    }

    public function nationalityLabel(): ?string
    {
        if ($this->is_libyan) {
            return 'ليبيا';
        }

        if (! filled($this->nationality)) {
            return null;
        }

        return config('registration.nationalities.'.$this->nationality) ?? $this->nationality;
    }

    public function identityLabel(): string
    {
        if ($this->is_libyan) {
            return filled($this->national_id) ? (string) $this->national_id : '—';
        }

        $parts = array_filter([
            $this->nationalityLabel(),
            filled($this->passport_number) ? 'جواز: '.$this->passport_number : null,
        ]);

        return $parts !== [] ? implode(' · ', $parts) : '—';
    }

    /**
     * The attributes the approved beneficiary is created with.
     *
     * @return array<string, mixed>
     */
    public function beneficiaryAttributes(): array
    {
        return [
            'medical_registration_id' => $this->medical_registration_id,
            'full_name' => $this->full_name,
            'relationship' => $this->relationship,
            'is_libyan' => $this->is_libyan,
            'nationality' => $this->is_libyan ? null : $this->nationality,
            'national_id' => $this->is_libyan ? $this->national_id : null,
            'passport_number' => $this->is_libyan ? null : $this->passport_number,
            'date_of_birth' => $this->date_of_birth?->format('Y-m-d'),
            'blood_type' => $this->blood_type,
            'has_chronic_condition' => $this->has_chronic_conditions,
            'has_chronic_conditions' => $this->has_chronic_conditions,
            'chronic_conditions' => $this->has_chronic_conditions ? ($this->chronic_conditions ?? []) : [],
            'has_tumor' => $this->has_tumor,
            'has_surgery_history' => $this->has_surgery_history,
            'uses_medical_devices' => $this->uses_medical_devices,
            'hospitalized_recently' => $this->hospitalized_recently,
            'traveled_for_treatment' => $this->traveled_for_treatment,
            'photo_path' => $this->photo_path,
        ];
    }
}
