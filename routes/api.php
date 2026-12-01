<?php

use App\Http\Controllers\Api\AcceptedEmployeePhotoController;
use App\Http\Controllers\Api\AcceptedEmployeesController;
use App\Http\Controllers\Api\AcceptedFamilyAdditionsController;
use Illuminate\Support\Facades\Route;

Route::middleware('accepted-registrations.key')->group(function (): void {
    Route::get('/accepted-employees', AcceptedEmployeesController::class);

    Route::get('/accepted-family-additions', AcceptedFamilyAdditionsController::class)
        ->name('api.accepted-family-additions');

    Route::get('/accepted-employees/{registration}/photo', [AcceptedEmployeePhotoController::class, 'employee'])
        ->name('api.accepted-employees.photo');

    Route::get('/accepted-employees/{registration}/family-members/{beneficiary}/photo', [AcceptedEmployeePhotoController::class, 'familyMember'])
        ->name('api.accepted-employees.family-member-photo');
});
