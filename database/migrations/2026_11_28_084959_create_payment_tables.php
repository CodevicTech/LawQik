<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('consultation_id')->constrained('consultations')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->bigInteger('amount_minor');
            $table->bigInteger('tax_minor')->default(0);
            $table->bigInteger('total_minor');
            $table->char('currency', 3);
            $table->string('provider', 50);
            $table->string('provider_order_id', 150)->nullable()->unique();
            $table->string('provider_payment_id', 150)->nullable();
            $table->string('method', 50)->nullable();
            $table->string('status', 30)->default('pending');
            $table->timestampTz('authorized_at')->nullable();
            $table->timestampTz('captured_at')->nullable();
            $table->timestampTz('failed_at')->nullable();
            $table->jsonb('metadata')->default('{}');
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();

            db_check('payments', 'payment_amount_check', 'amount_minor >= 0');
            db_check('payments', 'payment_tax_check', 'tax_minor >= 0');
            db_check('payments', 'payment_total_check', 'total_minor >= 0');
            db_check('payments', 'payment_status_check', "status IN ('pending','authorized','captured','failed','refunded','partially_refunded','chargeback')");
            db_index('payments', ['consultation_id', 'created_at DESC'], 'payment_consultation_index');
            db_index('payments', ['customer_id', 'created_at DESC'], 'payment_customer_index');
            db_index('payments', ['status', 'created_at DESC'], 'payment_status_index');
        });

        Schema::create('payment_transactions', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('payment_id')->constrained('payments')->restrictOnDelete();
            $table->string('type', 30);
            $table->bigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('provider_transaction_id', 150)->nullable()->unique();
            $table->string('status', 20);
            $table->jsonb('payload')->default('{}');
            $table->timestampTz('created_at')->useCurrent();

            db_check('payment_transactions', 'payment_transaction_amount_check', 'amount_minor >= 0');
            db_check('payment_transactions', 'payment_transaction_type_check', "type IN ('authorization','capture','void','refund','chargeback','settlement')");
            db_check('payment_transactions', 'payment_transaction_status_check', "status IN ('pending','success','failed')");
            db_index('payment_transactions', ['payment_id', 'created_at DESC']);
        });

        Schema::create('refunds', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('payment_id')->constrained('payments')->restrictOnDelete();
            $table->foreignId('consultation_id')->constrained('consultations')->restrictOnDelete();
            $table->bigInteger('amount_minor');
            $table->char('currency', 3);
            $table->text('reason');
            $table->string('status', 20)->default('requested');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('provider_refund_id', 150)->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('processed_at')->nullable();

            db_check('refunds', 'refund_amount_check', 'amount_minor > 0');
            db_check('refunds', 'refund_status_check', "status IN ('requested','approved','processing','completed','failed','rejected')");
            $table->index(['payment_id', 'status']);
            db_index('refunds', ['consultation_id', 'created_at DESC']);
        });

        Schema::create('ledger_accounts', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('code', 80)->unique();
            $table->string('name', 150);
            $table->string('type', 20);
            $table->string('owner_type', 20);
            $table->bigInteger('owner_id')->nullable();
            $table->char('currency', 3);
            $table->boolean('is_active')->default(true);
            $table->timestampTz('created_at')->useCurrent();

            db_check('ledger_accounts', 'ledger_account_type_check', "type IN ('asset','liability','equity','revenue','expense')");
            db_check('ledger_accounts', 'ledger_account_owner_check', "owner_type IN ('platform','lawyer','tax_authority','gateway','customer')");
            $table->index(['owner_type', 'owner_id']);
        });

        Schema::create('lawyer_wallets', function (Blueprint $table): void {
            $table->foreignId('lawyer_profile_id')->constrained('lawyer_profiles')->restrictOnDelete()->primary();
            $table->char('currency', 3);
            $table->bigInteger('available_minor')->default(0);
            $table->bigInteger('pending_minor')->default(0);
            $table->bigInteger('lifetime_earned_minor')->default(0);
            $table->integer('version')->default(0);
            $table->timestampTz('updated_at')->useCurrent()->useCurrentOnUpdate();

            db_check('lawyer_wallets', 'wallet_available_check', 'available_minor >= 0');
            db_check('lawyer_wallets', 'wallet_pending_check', 'pending_minor >= 0');
            db_check('lawyer_wallets', 'wallet_lifetime_check', 'lifetime_earned_minor >= 0');
        });

        Schema::create('payout_accounts', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->foreignId('lawyer_profile_id')->constrained('lawyer_profiles')->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('holder_name', 150);
            $table->string('bank_name', 150)->nullable();
            $table->text('account_number_enc')->nullable();
            $table->string('ifsc', 20)->nullable();
            $table->text('upi_id_enc')->nullable();
            $table->boolean('is_verified')->default(false);
            $table->boolean('is_default')->default(false);
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();
            $table->timestampTz('deleted_at', 3)->nullable();

            db_check('payout_accounts', 'payout_account_type_check', "type IN ('bank','upi','wallet')");
            $table->index(['lawyer_profile_id', 'deleted_at']);
        });

        DB::statement('CREATE UNIQUE INDEX payout_accounts_default_unique ON payout_accounts (lawyer_profile_id) WHERE is_default = true AND deleted_at IS NULL');

        Schema::create('withdrawal_requests', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->foreignId('lawyer_profile_id')->constrained('lawyer_profiles')->restrictOnDelete();
            $table->foreignId('payout_account_id')->constrained('payout_accounts')->restrictOnDelete();
            $table->bigInteger('amount_minor');
            $table->bigInteger('fee_minor')->default(0);
            $table->bigInteger('net_minor');
            $table->char('currency', 3);
            $table->string('status', 20)->default('requested');
            $table->timestampTz('requested_at')->useCurrent();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestampTz('paid_at')->nullable();
            $table->string('provider_reference', 150)->nullable();
            $table->text('failure_reason')->nullable();
            $table->jsonb('metadata')->default('{}');
            $table->timestampTz('created_at', 3)->useCurrent();
            $table->timestampTz('updated_at', 3)->useCurrent()->useCurrentOnUpdate();

            db_check('withdrawal_requests', 'withdrawal_amount_check', 'amount_minor > 0');
            db_check('withdrawal_requests', 'withdrawal_fee_check', 'fee_minor >= 0');
            db_check('withdrawal_requests', 'withdrawal_net_check', 'net_minor > 0');
            db_check('withdrawal_requests', 'withdrawal_status_check', "status IN ('requested','reviewing','approved','rejected','paid','failed')");
            $table->index(['status', 'requested_at']);
            db_index('withdrawal_requests', ['lawyer_profile_id', 'requested_at DESC']);
        });

        Schema::create('ledger_entries', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('transaction_id', 26);
            $table->foreignId('ledger_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->string('direction', 10);
            $table->bigInteger('amount_minor');
            $table->char('currency', 3);
            $table->foreignId('consultation_id')->nullable()->constrained('consultations')->restrictOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->restrictOnDelete();
            $table->foreignId('refund_id')->nullable()->constrained('refunds')->restrictOnDelete();
            $table->foreignId('withdrawal_id')->nullable()->constrained('withdrawal_requests')->restrictOnDelete();
            $table->text('description');
            $table->jsonb('metadata')->default('{}');
            $table->timestampTz('created_at')->useCurrent();

            db_check('ledger_entries', 'ledger_direction_check', "direction IN ('debit','credit')");
            db_check('ledger_entries', 'ledger_amount_check', 'amount_minor > 0');
            $table->index('transaction_id');
            db_index('ledger_entries', ['ledger_account_id', 'created_at DESC']);
            $table->index('consultation_id');
            $table->index('payment_id');
        });

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION enforce_ledger_balance() RETURNS trigger AS $$
            DECLARE
                debit_total BIGINT;
                credit_total BIGINT;
            BEGIN
                SELECT
                    COALESCE(SUM(CASE WHEN direction = 'debit' THEN amount_minor ELSE 0 END), 0),
                    COALESCE(SUM(CASE WHEN direction = 'credit' THEN amount_minor ELSE 0 END), 0)
                INTO debit_total, credit_total
                FROM ledger_entries
                WHERE transaction_id = NEW.transaction_id;

                IF debit_total <> credit_total THEN
                    RAISE EXCEPTION 'Ledger transaction % is unbalanced (debit %, credit %)', NEW.transaction_id, debit_total, credit_total;
                END IF;

                RETURN NULL;
            END;
            $$ LANGUAGE plpgsql
        SQL);

        DB::statement('CREATE CONSTRAINT TRIGGER ledger_entries_balanced AFTER INSERT OR UPDATE ON ledger_entries DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION enforce_ledger_balance()');

        Schema::create('invoices', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->char('public_id', 26)->unique();
            $table->string('invoice_type', 20);
            $table->foreignId('subject_user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('consultation_id')->nullable()->constrained('consultations')->restrictOnDelete();
            $table->bigInteger('amount_minor');
            $table->bigInteger('tax_minor')->default(0);
            $table->char('currency', 3);
            $table->foreignId('file_attachment_id')->nullable()->constrained('attachments')->nullOnDelete();
            $table->timestampTz('issued_at')->useCurrent();
            $table->timestampTz('created_at')->useCurrent();

            db_check('invoices', 'invoice_type_check', "invoice_type IN ('customer','lawyer','platform')");
            db_check('invoices', 'invoice_amount_check', 'amount_minor >= 0');
            db_index('invoices', ['subject_user_id', 'issued_at DESC']);
        });
        apply_db_checks();
    }

    public function down(): void
    {
        DB::statement('DROP TRIGGER IF EXISTS ledger_entries_balanced ON ledger_entries');
        DB::statement('DROP FUNCTION IF EXISTS enforce_ledger_balance()');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('ledger_entries');
        Schema::dropIfExists('withdrawal_requests');
        Schema::dropIfExists('payout_accounts');
        Schema::dropIfExists('lawyer_wallets');
        Schema::dropIfExists('ledger_accounts');
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('payment_transactions');
        Schema::dropIfExists('payments');
    }
};
