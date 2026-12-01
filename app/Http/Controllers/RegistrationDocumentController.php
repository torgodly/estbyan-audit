<?php

namespace App\Http\Controllers;

use App\Models\Beneficiary;
use App\Models\FamilyMemberAddition;
use App\Models\MedicalRegistration;
use App\Support\RegistrationDocuments;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RegistrationDocumentController extends Controller
{
    public function show(Request $request, MedicalRegistration $registration, string $document): Response
    {
        abort_unless(in_array($document, [
            RegistrationDocuments::FAMILY_STATUS,
            RegistrationDocuments::EMPLOYEE_PHOTO,
        ], true), 404);

        $this->authorizeAccess($request, $registration);

        $path = RegistrationDocuments::pathFor($registration, $document);

        abort_unless(filled($path) && RegistrationDocuments::disk()->exists($path), 404);

        return RegistrationDocuments::disk()->response(
            $path,
            headers: [
                'Content-Type' => RegistrationDocuments::mimeType($path),
                'Cache-Control' => 'private, no-store, max-age=0',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    public function beneficiary(Request $request, MedicalRegistration $registration, Beneficiary $beneficiary): Response
    {
        abort_unless($beneficiary->medical_registration_id === $registration->id, 404);

        $this->authorizeAccess($request, $registration);

        abort_unless(
            filled($beneficiary->photo_path) && RegistrationDocuments::disk()->exists($beneficiary->photo_path),
            404,
        );

        return RegistrationDocuments::disk()->response(
            $beneficiary->photo_path,
            headers: [
                'Content-Type' => RegistrationDocuments::mimeType($beneficiary->photo_path),
                'Cache-Control' => 'private, no-store, max-age=0',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    public function addition(Request $request, MedicalRegistration $registration, FamilyMemberAddition $addition): Response
    {
        abort_unless($addition->medical_registration_id === $registration->id, 404);

        $this->authorizeAccess($request, $registration);

        abort_unless(
            filled($addition->photo_path) && RegistrationDocuments::disk()->exists($addition->photo_path),
            404,
        );

        return RegistrationDocuments::disk()->response(
            $addition->photo_path,
            headers: self::documentHeaders($addition->photo_path),
        );
    }

    /**
     * @return array<string, string>
     */
    protected function documentHeaders(string $path): array
    {
        return [
            'Content-Type' => RegistrationDocuments::mimeType($path),
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ];
    }

    protected function authorizeAccess(Request $request, MedicalRegistration $registration): void
    {
        $isOwner = (int) $request->session()->get('registration_id') === (int) $registration->id
            || (int) $request->session()->get('reference_download_id') === (int) $registration->id;

        $isAdmin = $request->user() !== null;

        abort_unless($isOwner || $isAdmin, 403);
    }
}
