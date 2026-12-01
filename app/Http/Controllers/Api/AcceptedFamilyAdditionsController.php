<?php

namespace App\Http\Controllers\Api;

use App\Enums\FamilyMemberAdditionStatus;
use App\Enums\RegistrationStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\AcceptedFamilyAdditionResource;
use App\Models\FamilyMemberAddition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Family members approved after their employee was already approved.
 * Each row names the employee, so the importer only has to attach the
 * new person to someone it already has.
 */
class AcceptedFamilyAdditionsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'since' => ['nullable', 'date'],
        ]);

        $since = filled($validated['since'] ?? null) ? Carbon::parse($validated['since']) : null;

        $additions = FamilyMemberAddition::query()
            ->with(['beneficiary', 'medicalRegistration.employee'])
            ->where('status', FamilyMemberAdditionStatus::Approved)
            ->whereHas('beneficiary')
            ->whereHas('medicalRegistration', fn (Builder $query) => $query->where('status', RegistrationStatus::Approved->value))
            ->when($since !== null, fn (Builder $query) => $query->where('reviewed_at', '>=', $since))
            ->orderBy('reviewed_at')
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => $additions
                ->map(fn (FamilyMemberAddition $addition): array => (new AcceptedFamilyAdditionResource($addition))->resolve($request))
                ->values()
                ->all(),
        ], options: JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
