<?php

declare(strict_types=1);

namespace Astral\DbFake\Schema;

use PDO;

/** Une base ouverte : ce qui diffère entre SQLite et MySQL. */
interface Database
{
    public function pdo(): PDO;

    /** Ce qui est affiché avant toute écriture, sans identifiant de connexion. */
    public function label(): string;

    public function quote(string $identifier): string;

    /** Insertion d'une ligne dont toutes les colonnes gardent leur valeur par défaut. */
    public function emptyRow(string $table): string;

    /** @return list<array{table: string, name: string}> Ils peuvent écrire ailleurs pendant l'insertion. */
    public function triggers(): array;

    /** @return array<string, Table> Triées par nom, de la même façon sur les deux moteurs. */
    public function tables(): array;
}
