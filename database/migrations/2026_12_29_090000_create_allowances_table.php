<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An allowance: a kind of extra pay (housing, transport, hazard...) and what it
 * is worth a year at one grade level. Kept by the Administrator and the head
 * of Finance & Account.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('allowances', function (Blueprint $table) {
            $table->id();
            $table->string('type', 80);
            $table->unsignedTinyInteger('grade_level');
            // Naira a year, in kobo's precision, as the basic salary is.
            $table->decimal('amount', 14, 2);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['type', 'grade_level']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('allowances');
    }
};
