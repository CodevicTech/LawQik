<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

/**
 * @var array<string, array{name: string, expression: string}>
 */
$GLOBALS['legal_advice_schema_checks'] = [];

/**
 * @var array<string, array{name: ?string, columns: array<int, string>}>
 */
$GLOBALS['legal_advice_schema_indexes'] = [];

function db_check(string $table, string $name, string $expression): void
{
    $GLOBALS['legal_advice_schema_checks'][$table][] = [
        'name' => $name,
        'expression' => $expression,
    ];
}

/**
 * @param  array<int, string>  $columns
 */
function db_index(string $table, array $columns, ?string $name = null): void
{
    $GLOBALS['legal_advice_schema_indexes'][$table][] = [
        'name' => $name,
        'columns' => $columns,
    ];
}

function apply_db_checks(): void
{
    foreach ($GLOBALS['legal_advice_schema_checks'] as $table => $checks) {
        foreach ($checks as $check) {
            DB::statement(sprintf(
                'ALTER TABLE %s ADD CONSTRAINT %s CHECK (%s)',
                $table,
                $check['name'],
                $check['expression'],
            ));
        }
    }

    foreach ($GLOBALS['legal_advice_schema_indexes'] as $table => $indexes) {
        foreach ($indexes as $index) {
            $name = $index['name'] ?? $table.'_'.implode('_', array_map(
                static fn (string $column): string => str_replace(' ', '_', $column),
                $index['columns'],
            )).'_index';

            DB::statement(sprintf(
                'CREATE INDEX %s ON %s (%s)',
                $name,
                $table,
                implode(', ', $index['columns']),
            ));
        }
    }

    $GLOBALS['legal_advice_schema_checks'] = [];
    $GLOBALS['legal_advice_schema_indexes'] = [];
}
