<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A salary structure: a named pay scale giving the annual basic salary for
 * each grade level and step, with one of them current. The Administrator and
 * the head of Finance & Account add them in Settings and switch between them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_structures', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->date('effective_from');
            $table->text('description')->nullable();
            $table->boolean('is_current')->default(false)->index();
            $table->timestamp('made_current_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('salary_scales', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('salary_structure_id')->index();
            $table->unsignedTinyInteger('grade_level');
            $table->unsignedTinyInteger('step');
            // Naira a year, in kobo's precision.
            $table->decimal('annual_basic', 14, 2);
            $table->timestamps();

            $table->unique(['salary_structure_id', 'grade_level', 'step']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('salary_scales');
        Schema::dropIfExists('salary_structures');
    }
};
