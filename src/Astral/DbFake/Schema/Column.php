<?php

declare(strict_types=1);

namespace Astral\DbFake\Schema;

final class Column
{
    /** @param list<string> $choices Valeurs permises lues dans le schéma (ENUM) */
    public function __construct(
        public readonly string $name,
        public readonly string $type,
        public readonly bool $nullable,
        public readonly ?string $default,
        public readonly bool $autoId,
        public readonly bool $generated,
        public readonly ?Reference $reference,
        public readonly array $choices = [],
    ) {
    }

    public function hasDefault(): bool
    {
        return $this->default !== null;
    }

    /** Plus grande valeur d'un DECIMAL(précision, échelle). */
    public function maxDecimal(): ?float
    {
        return preg_match('/^DECIMAL\((\d+),(\d+)\)/', $this->type, $m) === 1
            ? 10 ** ((int) $m[1] - (int) $m[2]) - 10 ** -(int) $m[2]
            : null;
    }

    /** Longueur maximale déclarée, par exemple VARCHAR(100). */
    public function maxLength(): ?int
    {
        return preg_match('/CHAR\s*\((\d+)\)/i', $this->type, $m) === 1 ? (int) $m[1] : null;
    }
}
