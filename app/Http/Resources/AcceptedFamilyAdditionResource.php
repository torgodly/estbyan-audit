<?php

namespace App\Http\Resources;

use App\Models\FamilyMemberAddition;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin FamilyMemberAddition */
class AcceptedFamilyAdditionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var FamilyMemberAddition $addition */
        $addition = $this->resource;
        $registration = $addition->medicalRegistration;
        $employee = $registration?->employee;
        $beneficiary = $addition->beneficiary;
        $beneficiary?->setRelation('medicalRegistration', $registration);

        return [
            'addition_id' => $addition->id,
            'approved_at' => $addition->reviewed_at?->toIso8601String(),
            'employee' => [
                'id' => $registration?->employee_id,
                'registration_id' => $registration?->id,
                'reference_number' => $registration?->reference_number,
                'employee_number' => $registration?->employee_number,
                'national_id' => $registration?->national_id,
                'full_name' => $registration?->full_name,
                'gender' => $registration?->gender?->value,
                'card_number' => $employee?->card_number,
                'is_active' => $employee?->is_active,
                'cards_delivered_at' => $employee?->cards_delivered_at?->toIso8601String(),
            ],
            'family_member' => $beneficiary === null
                ? null
                : (new AcceptedFamilyMemberResource($beneficiary))->resolve($request),
        ];
    }
}
