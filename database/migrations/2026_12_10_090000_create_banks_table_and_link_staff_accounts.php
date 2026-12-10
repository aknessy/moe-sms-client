<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The banks an officer's pay may go into, with their sort codes, kept in
 * Settings by the Administrator. A staff account points at one rather than
 * carrying its own copy of the name and sort code, so correcting a bank
 * corrects every account held with it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('banks', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->string('sort_code', 20);
            $table->timestamps();
        });

        Schema::table('staff_bank_accounts', function (Blueprint $table) {
            $table->unsignedBigInteger('bank_id')->nullable()->after('basic_information_ulid');
        });

        // Accounts already recorded keep their bank: it becomes a row here.
        foreach (DB::table('staff_bank_accounts')->select('bank_name', 'sort_code')->distinct()->get() as $row) {
            $id = DB::table('banks')->insertGetId([
                'name' => $row->bank_name, 'sort_code' => $row->sort_code,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            DB::table('staff_bank_accounts')
                ->where('bank_name', $row->bank_name)->where('sort_code', $row->sort_code)
                ->update(['bank_id' => $id]);
        }

        Schema::table('staff_bank_accounts', function (Blueprint $table) {
            $table->dropColumn(['bank_name', 'sort_code']);
        });
    }

    public function down(): void
    {
        Schema::table('staff_bank_accounts', function (Blueprint $table) {
            $table->string('bank_name', 120)->default('');
            $table->string('sort_code', 20)->default('');
        });

        foreach (DB::table('banks')->get() as $bank) {
            DB::table('staff_bank_accounts')->where('bank_id', $bank->id)
                ->update(['bank_name' => $bank->name, 'sort_code' => $bank->sort_code]);
        }

        Schema::table('staff_bank_accounts', function (Blueprint $table) {
            $table->dropColumn('bank_id');
        });

        Schema::dropIfExists('banks');
    }
};
