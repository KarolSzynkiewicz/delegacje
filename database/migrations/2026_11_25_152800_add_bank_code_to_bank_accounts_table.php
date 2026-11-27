<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * bank_code — dialekt banku / etykieta (paribas, mbank, …); uzupełniane z IBAN PL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_accounts', function (Blueprint $table) {
            $table->string('bank_code', 32)->nullable()->after('bic');
        });

        $accounts = DB::table('bank_accounts')->select('id', 'iban', 'account_identification')->get();
        foreach ($accounts as $account) {
            $iban = $account->iban ?: $account->account_identification;
            $code = \App\Models\BankAccount::guessBankCodeFromIban((string) $iban);
            if ($code !== null) {
                DB::table('bank_accounts')->where('id', $account->id)->update(['bank_code' => $code]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('bank_accounts', function (Blueprint $table) {
            $table->dropColumn('bank_code');
        });
    }
};
