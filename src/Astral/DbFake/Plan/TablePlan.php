<?php

declare(strict_types=1);

namespace Astral\DbFake\Plan;

use Astral\DbFake\Schema\Table;

final class TablePlan
{
    /**
     * @param array<string, ColumnPlan> $columns
     * @param list<string> $deferred Relations remplies dans un second temps (cycle)
     * @param list<string> $vague Colonnes à valeurs fermées (statut, type) à préciser dans la recette
     */
    public function __construct(
        public readonly Table $table,
        public readonly array $columns,
        public readonly int $count,
        public array $deferred = [],
        public readonly array $vague = [],
    ) {
    }
}
