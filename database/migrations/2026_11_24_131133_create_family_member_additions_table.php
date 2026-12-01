<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Family members an employee adds after their registration was approved.
     * They live here until a reviewer approves them; only then a real
     * beneficiary is created, so nothing else in the system sees them early.
     */
    public function up(): void
    {
        Schema::create('family_member_additions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('medical_registration_id')->constrained()->cascadeOnDelete();
            $table->foreignId('beneficiary_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status')->index();
            $table->string('full_name');
            $table->string('relationship');
            $table->boolean('is_libyan')->default(true);
            $table->string('nationality')->nullable();
            $table->string('national_id')->nullable()->index();
            $table->string('passport_number')->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('blood_type')->nullable();
            $table->boolean('has_chronic_conditions')->default(false);
            $table->json('chronic_conditions')->nullable();
            $table->boolean('has_tumor')->default(false);
            $table->boolean('has_surgery_history')->default(false);
            $table->boolean('uses_medical_devices')->default(false);
            $table->boolean('hospitalized_recently')->default(false);
            $table->boolean('traveled_for_treatment')->default(false);
            $table->string('photo_path')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable()->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('review_note')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('family_member_additions');
    }
};
