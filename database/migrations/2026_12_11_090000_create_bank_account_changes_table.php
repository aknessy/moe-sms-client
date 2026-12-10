<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A staff member's request to be paid through another bank, or through one
 * for the first time. It goes to the head of Finance & Account, and the
 * Administrator sees it too; nothing is written to the officer's account
 * until one of them approves it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_account_changes', function (Blueprint $table) {
            $table->id();
            $table->string('basic_information_ulid', 26)->index();
            // Null where the officer has no account on record yet.
            $table->unsignedBigInteger('from_bank_id')->nullable();
            $table->string('old_account_number', 20)->nullable();
            $table->unsignedBigInteger('to_bank_id')->index();
            $table->string('new_account_number', 20);
            // pending | approved | rejected
            $table->string('status', 20)->default('pending')->index();
            $table->unsignedBigInteger('requested_by');
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_account_changes');
    }
};
