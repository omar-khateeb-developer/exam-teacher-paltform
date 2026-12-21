<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            $table->foreignId('grade_id')->nullable()->after('branch_id')->constrained('grades')->nullOnDelete();
        });

        Schema::table('class_teachers', function (Blueprint $table) {
            $table->foreignId('subject_id')->nullable()->after('teacher_profile_id')->constrained('subjects')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('class_teachers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('subject_id');
        });

        Schema::table('classes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('grade_id');
        });
    }
};
