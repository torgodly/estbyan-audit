<?php

namespace App\Services;

use App\Enums\FamilyMemberAdditionStatus;
use App\Models\Beneficiary;
use App\Models\FamilyMemberAddition;
use App\Models\MedicalRegistration;
use App\Models\User;
use App\Support\FamilyMemberIdentityGuard;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Lets an approved employee add family members they forgot, without
 * reopening (and so un-approving) the whole registration. Each addition is
 * approved on its own; only then it becomes a real beneficiary.
 */
class FamilyAdditionService
{
    public function open(MedicalRegistration $registration, User $user): void
    {
        if (! $registration->isApproved()) {
            throw new InvalidArgumentException('يمكن فتح الإضافة لطلب معتمد فقط.');
        }

        $registration->update([
            'family_additions_opened_at' => now(),
            'family_additions_opened_by' => $user->id,
        ]);
    }

    public function close(MedicalRegistration $registration): void
    {
        $registration->update([
            'family_additions_opened_at' => null,
        ]);
    }

    /**
     * Sends every unsent addition to the reviewers and closes the window
     * until a reviewer declines something the employee must fix.
     *
     * @return int The number of additions sent for review.
     */
    public function submit(MedicalRegistration $registration): int
    {
        if (! $registration->familyAdditionsAreOpen()) {
            throw new InvalidArgumentException('إضافة أفراد العائلة غير متاحة لهذا الطلب.');
        }

        return DB::transaction(function () use ($registration): int {
            $sent = FamilyMemberAddition::query()
                ->where('medical_registration_id', $registration->id)
                ->where('status', FamilyMemberAdditionStatus::Draft)
                ->lockForUpdate()
                ->get();

            if ($sent->isEmpty()) {
                throw new InvalidArgumentException('أضف فرداً واحداً على الأقل قبل الإرسال.');
            }

            $sent->each(fn (FamilyMemberAddition $addition) => $addition->update([
                'status' => FamilyMemberAdditionStatus::Pending,
                'submitted_at' => now(),
                'review_note' => null,
            ]));

            $registration->update(['family_additions_opened_at' => null]);

            return $sent->count();
        });
    }

    public function approve(FamilyMemberAddition $addition, User $reviewer): Beneficiary
    {
        return DB::transaction(function () use ($addition, $reviewer): Beneficiary {
            $addition = FamilyMemberAddition::query()
                ->whereKey($addition->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $addition->isPending()) {
                throw new InvalidArgumentException('لا يمكن اعتماد هذا الفرد في حالته الحالية.');
            }

            $registration = $addition->medicalRegistration;

            if ($registration === null || ! $registration->isApproved()) {
                throw new InvalidArgumentException('طلب الموظف لم يعد معتمداً، فلا يمكن اعتماد الإضافة.');
            }

            $this->ensureIdentityIsStillFree($addition, $registration);

            $beneficiary = Beneficiary::query()->create($addition->beneficiaryAttributes());

            $addition->update([
                'status' => FamilyMemberAdditionStatus::Approved,
                'beneficiary_id' => $beneficiary->id,
                'reviewed_at' => now(),
                'reviewed_by' => $reviewer->id,
                'review_note' => null,
            ]);

            $registration->update([
                'beneficiaries_count' => $registration->beneficiaries()->count(),
            ]);

            return $beneficiary;
        });
    }

    /**
     * The employee sees the reason and may fix the member, so the
     * registration is reopened for additions.
     */
    public function decline(FamilyMemberAddition $addition, User $reviewer, string $note): void
    {
        $note = trim($note);

        if ($note === '') {
            throw new InvalidArgumentException('سبب الرفض مطلوب.');
        }

        DB::transaction(function () use ($addition, $reviewer, $note): void {
            $addition = FamilyMemberAddition::query()
                ->whereKey($addition->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $addition->isPending()) {
                throw new InvalidArgumentException('لا يمكن رفض هذا الفرد في حالته الحالية.');
            }

            $addition->update([
                'status' => FamilyMemberAdditionStatus::Declined,
                'reviewed_at' => now(),
                'reviewed_by' => $reviewer->id,
                'review_note' => $note,
            ]);

            $registration = $addition->medicalRegistration;

            if ($registration?->isApproved() && $registration->family_additions_opened_at === null) {
                $registration->update(['family_additions_opened_at' => now()]);
            }
        });
    }

    /**
     * Someone else may have registered the same person while this
     * addition waited for review.
     */
    private function ensureIdentityIsStillFree(FamilyMemberAddition $addition, MedicalRegistration $registration): void
    {
        $message = FamilyMemberIdentityGuard::message(
            nationalId: $addition->is_libyan ? $addition->national_id : null,
            passportNumber: $addition->is_libyan ? null : $addition->passport_number,
            nationality: $addition->is_libyan ? null : $addition->nationality,
            registrationId: $registration->id,
            familyMembers: $registration->beneficiaries()
                ->get(['national_id', 'passport_number', 'nationality'])
                ->map(fn (Beneficiary $beneficiary): array => $beneficiary->only(['national_id', 'passport_number', 'nationality']))
                ->all(),
            ignoreAdditionId: $addition->id,
        );

        if ($message !== null) {
            throw new InvalidArgumentException($message);
        }
    }
}
