<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Query\Builder;

final class LegalSectionSearch
{
    public static function displayBody(string $body): string
    {
        return rtrim(preg_replace('~\R{2,}Source: English (?:BNS|BNSS|BSA)(?:, as on \d{4}-\d{2}-\d{2})?\Rhttps?://[^\r\n]+\.pdf\s*\z~i', '', $body) ?? $body);
    }

    public static function apply(Builder $query, string $search, string $titleColumn, string $bodyColumn): void
    {
        if (preg_match('/^(?:(BNS|BNSS|BSA)\s+)?(?:section\s+)?([1-9]\d{0,3}[a-z]?)$/i', trim($search), $parts)) {
            $acts = $parts[1] === '' ? ['BNS', 'BNSS', 'BSA'] : [strtoupper($parts[1])];
            $query->whereIn($titleColumn, array_map(
                fn (string $act): string => $act.' Section '.strtoupper($parts[2]),
                $acts,
            ));

            return;
        }

        $query->whereAny([$titleColumn, $bodyColumn], 'ilike', '%'.$search.'%');
    }
}
