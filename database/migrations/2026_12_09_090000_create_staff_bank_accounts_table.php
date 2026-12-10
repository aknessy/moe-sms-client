<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The bank account an officer's pay goes into: the bank, its sort code and
 * the account number. One per officer; saving again corrects it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('basic_information_ulid', 26)->unique();
            $table->string('bank_name', 120);
            $table->string('sort_code', 20);
            $table->string('account_number', 20);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_bank_accounts');
    }
};
