<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Wyciągi bankowe w formacie MT940 + warstwa mapowań do kosztów i KSeF.
 *
 * bank_accounts          — konto spółki (pole :25: Account Identification)
 * bank_statement_imports — jeden plik / komunikat MT940 (:20:, :28C:, :60F:/:62F:)
 * bank_transactions      — linie :61: + opis :86:
 * cost_links             — alokacje N:M między bankiem, KSeF i rejestrem kosztów
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('account_identification', 64)->comment('MT940 :25: — zwykle IBAN');
            $table->string('iban', 34)->nullable();
            $table->string('bic', 11)->nullable();
            $table->char('currency', 3)->default('PLN');
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'account_identification']);
            $table->index('iban');
        });

        Schema::create('bank_statement_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bank_account_id')->constrained()->cascadeOnDelete();
            $table->string('format', 16)->default('mt940');
            $table->string('transaction_reference', 64)->nullable()->comment('MT940 :20:');
            $table->string('statement_number', 32)->nullable()->comment('MT940 :28C: numer');
            $table->unsignedSmallInteger('statement_sequence')->nullable()->comment('MT940 :28C: /sekwencja');
            $table->date('opening_balance_date')->nullable();
            $table->char('opening_balance_dc', 1)->nullable()->comment('C credit / D debit');
            $table->decimal('opening_balance', 15, 2)->nullable();
            $table->date('closing_balance_date')->nullable();
            $table->char('closing_balance_dc', 1)->nullable();
            $table->decimal('closing_balance', 15, 2)->nullable();
            $table->char('currency', 3)->nullable();
            $table->string('original_filename')->nullable();
            $table->string('content_sha256', 64);
            $table->string('storage_path')->nullable();
            $table->unsignedInteger('transaction_count')->default(0);
            $table->unsignedInteger('created_count')->default(0);
            $table->unsignedInteger('duplicate_count')->default(0);
            $table->string('status', 16)->default('imported');
            $table->text('error')->nullable();
            $table->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('imported_at')->nullable();
            $table->timestamps();

            $table->unique(['bank_account_id', 'content_sha256']);
            $table->index(['company_id', 'imported_at']);
            $table->index(['statement_number', 'statement_sequence']);
        });

        Schema::create('bank_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bank_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bank_statement_import_id')->constrained()->cascadeOnDelete();
            $table->date('value_date')->comment('MT940 :61: data waluty');
            $table->date('entry_date')->nullable()->comment('MT940 :61: data księgowania');
            $table->char('debit_credit', 1)->comment('D / C (także RD / RC)');
            $table->decimal('amount', 15, 2)->comment('Zawsze dodatnia; stronę daje debit_credit');
            $table->char('currency', 3);
            $table->string('funds_code', 1)->nullable();
            $table->string('transaction_type', 8)->nullable()->comment('np. NTRF, NCHK');
            $table->string('customer_reference', 64)->nullable();
            $table->string('bank_reference', 64)->nullable();
            $table->string('supplementary_details', 255)->nullable();
            $table->text('information')->nullable()->comment('MT940 :86: pełny opis');
            $table->string('counterparty_name')->nullable();
            $table->string('counterparty_iban', 34)->nullable();
            $table->string('counterparty_account', 64)->nullable();
            $table->string('counterparty_bic', 11)->nullable();
            $table->string('fingerprint', 64)->comment('SHA-256 anty-dubli w ramach konta');
            $table->string('raw_61', 512)->nullable();
            $table->text('raw_86')->nullable();
            $table->timestamps();

            $table->unique(['bank_account_id', 'fingerprint']);
            $table->index(['company_id', 'value_date']);
            $table->index(['bank_account_id', 'value_date']);
            $table->index(['debit_credit', 'amount']);
            $table->index('counterparty_iban');
        });

        Schema::create('cost_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bank_transaction_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('ksef_invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('cost_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 15, 2);
            $table->char('currency', 3)->default('PLN');
            $table->string('status', 16)->default('proposed');
            $table->string('match_method', 32)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
            $table->index('bank_transaction_id');
            $table->index('ksef_invoice_id');
            $table->index('cost_entry_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cost_links');
        Schema::dropIfExists('bank_transactions');
        Schema::dropIfExists('bank_statement_imports');
        Schema::dropIfExists('bank_accounts');
    }
};
