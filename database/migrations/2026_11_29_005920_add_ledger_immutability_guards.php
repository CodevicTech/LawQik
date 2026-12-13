<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * @var array<int, string>
     */
    private const IMMUTABLE_TABLES = [
        'ledger_entries',
        'payment_transactions',
        'webhook_events',
        'audit_logs',
        'consultation_events',
    ];

    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION reject_immutable_financial_row() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION '% records are immutable; corrections must be compensating entries', TG_TABLE_NAME;
            END;
            $$ LANGUAGE plpgsql
        SQL);

        foreach (self::IMMUTABLE_TABLES as $table) {
            DB::statement(sprintf(
                'CREATE TRIGGER %s_immutable_update BEFORE UPDATE ON %s FOR EACH ROW EXECUTE FUNCTION reject_immutable_financial_row()',
                $table,
                $table,
            ));
            DB::statement(sprintf(
                'CREATE TRIGGER %s_immutable_delete BEFORE DELETE ON %s FOR EACH ROW EXECUTE FUNCTION reject_immutable_financial_row()',
                $table,
                $table,
            ));
        }

        DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS ledger_entries_posting_key_unique ON ledger_entries (transaction_id, ledger_account_id, direction, amount_minor)');
    }

    public function down(): void
    {
        foreach (self::IMMUTABLE_TABLES as $table) {
            DB::statement(sprintf('DROP TRIGGER IF EXISTS %s_immutable_update ON %s', $table, $table));
            DB::statement(sprintf('DROP TRIGGER IF EXISTS %s_immutable_delete ON %s', $table, $table));
        }

        DB::statement('DROP INDEX IF EXISTS ledger_entries_posting_key_unique');
        DB::statement('DROP FUNCTION IF EXISTS reject_immutable_financial_row()');
    }
};
