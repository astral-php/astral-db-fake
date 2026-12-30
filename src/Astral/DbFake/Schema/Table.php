<?php

declare(strict_types=1);

namespace Astral\DbFake\Schema;

final class Table
{
    /**
     * @param list<Column> $columns
     * @param list<list<string>> $unique Colonnes de chaque index unique, clé primaire comprise
     */
    public function __construct(
        public readonly string $name,
        public readonly array $columns,
        public readonly array $unique = [],
        public readonly bool $transactional = true,
    ) {
    }

    public function column(string $name): ?Column
    {
        foreach ($this->columns as $column) {
            if ($column->name === $name) {
                return $column;
            }
        }

        return null;
    }
}
