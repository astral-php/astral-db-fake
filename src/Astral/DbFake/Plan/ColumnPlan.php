<?php

declare(strict_types=1);

namespace Astral\DbFake\Plan;

use Astral\DbFake\Schema\Reference;

final class ColumnPlan
{
    /** @param list<array{mixed, int}> $choices Valeurs et poids */
    public function __construct(
        public readonly Kind $kind,
        public readonly ?Reference $reference = null,
        public readonly array $choices = [],
        public readonly mixed $fixed = null,
        public readonly int $nullPercent = 0,
    ) {
    }

    public function label(): string
    {
        return $this->reference === null
            ? $this->kind->value
            : "relation vers {$this->reference->table}.{$this->reference->column}" . ($this->reference->declared ? '' : ' (non déclarée)');
    }
}
