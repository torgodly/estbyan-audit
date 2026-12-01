<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medical_registrations', function (Blueprint $table): void {
            $table->timestamp('family_additions_opened_at')->nullable()->after('reviewed_by');
            $table->foreignId('family_additions_opened_by')->nullable()->after('family_additions_opened_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('medical_registrations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('family_additions_opened_by');
            $table->dropColumn('family_additions_opened_at');
        });
    }
};
