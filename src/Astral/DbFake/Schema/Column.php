<?php

declare(strict_types=1);

namespace Astral\DbFake\Schema;

final class Column
{
    public function __construct(
        public readonly string $name,
        public readonly string $type,
        public readonly bool $nullable,
        public readonly ?string $default,
        public readonly bool $autoId,
        public readonly bool $generated,
        public readonly ?Reference $reference,
    ) {
    }

    public function hasDefault(): bool
    {
        return $this->default !== null;
    }

    /** Longueur maximale déclarée, par exemple VARCHAR(100). */
    public function maxLength(): ?int
    {
        return preg_match('/CHAR\s*\((\d+)\)/i', $this->type, $m) === 1 ? (int) $m[1] : null;
    }
}
