<?php

declare(strict_types=1);

namespace Astral\DbFake\Schema;

/** Une colonne qui pointe vers une autre table : déclarée par le schéma, déduite du nom ou donnée par la recette. */
final class Reference
{
    public function __construct(
        public readonly string $table,
        public readonly string $column,
        public readonly bool $declared = true,
    ) {
    }
}
