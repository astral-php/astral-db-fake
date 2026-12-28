<?php

declare(strict_types=1);

namespace Astral\DbFake\Write;

use Astral\DbFake\Generate\Values;
use Astral\DbFake\Plan\Kind;
use Astral\DbFake\Plan\TablePlan;
use Astral\DbFake\Schema\SqliteSchema;
use PDO;

/** Insère toutes les tables dans une seule transaction : tout ou rien. */
final class Inserter
{
    /** @var array<string, list<mixed>> Valeurs visables par une relation, lues une fois par table remplie */
    private array $targets = [];

    public function __construct(
        private readonly PDO $pdo,
        private readonly Values $values,
        private readonly string $passwordHash,
        private readonly string $adminEmail,
    ) {
    }

    public static function isEmpty(PDO $pdo, string $table): bool
    {
        return (int) $pdo->query('SELECT EXISTS (SELECT 1 FROM ' . SqliteSchema::quote($table) . ')')->fetchColumn() === 0;
    }

    /**
     * @param list<TablePlan> $plans Dans l'ordre d'insertion
     * @return array<string, int> table => lignes écrites
     */
    public function insert(array $plans): array
    {
        $written = [];
        $this->pdo->beginTransaction();

        try {
            foreach ($plans as $plan) {
                if (!self::isEmpty($this->pdo, $plan->table->name)) {
                    throw new \RuntimeException('Table remplie entre-temps.');
                }
                $written[$plan->table->name] = $this->table($plan);
            }
            foreach ($plans as $plan) {
                foreach ($plan->deferred as $column) {
                    $this->link($plan, $column);
                }
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }

        return $written;
    }

    private function table(TablePlan $plan): int
    {
        $table = $plan->table;
        $seen = array_fill(0, count($table->unique), []);
        $statements = [];
        $written = 0;

        for ($row = 1; $row <= $plan->count; $row++) {
            // Quelques essais : les combinaisons possibles d'une table de liaison peuvent s'épuiser.
            for ($attempt = 0; $attempt < 30; $attempt++) {
                $data = $this->row($plan, $row);
                $keys = [];
                foreach ($table->unique as $i => $columns) {
                    $parts = array_map(static fn (string $c): mixed => $data[$c] ?? null, $columns);
                    if (!in_array(null, $parts, true)) {
                        $keys[$i] = json_encode($parts);
                    }
                }
                foreach ($keys as $i => $key) {
                    if (isset($seen[$i][$key])) {
                        continue 2;
                    }
                }
                foreach ($keys as $i => $key) {
                    $seen[$i][$key] = true;
                }

                $names = implode(', ', array_map(SqliteSchema::quote(...), array_keys($data)));
                $marks = implode(', ', array_fill(0, count($data), '?'));
                $sql = $data === []
                    ? 'INSERT INTO ' . SqliteSchema::quote($table->name) . ' DEFAULT VALUES'
                    : 'INSERT INTO ' . SqliteSchema::quote($table->name) . " ({$names}) VALUES ({$marks})";
                ($statements[$sql] ??= $this->pdo->prepare($sql))->execute(array_values($data));
                $written++;
                break;
            }
        }

        return $written;
    }

    /** @return array<string, mixed> */
    private function row(TablePlan $plan, int $row): array
    {
        $admin = $row === 1 && isset($plan->columns['role']) && $plan->columns['role']->kind !== Kind::Skip
            && $plan->table->name === 'users';
        $data = [];

        foreach ($plan->columns as $name => $column) {
            $definition = $plan->table->column($name);

            if ($admin && $name === 'role') {
                $data[$name] = 'admin';
                continue;
            }
            if ($column->kind === Kind::Skip || in_array($name, $plan->deferred, true)) {
                continue;
            }
            if ($column->kind === Kind::Role) {
                if (!$definition->hasDefault()) {
                    $data[$name] = 'user';
                }
                continue;
            }
            if ($column->nullPercent > 0 && $this->values->between(1, 100) <= $column->nullPercent) {
                $data[$name] = null;
                continue;
            }

            $data[$name] = match ($column->kind) {
                Kind::Null => null,
                Kind::Password => $this->passwordHash,
                Kind::Fixed => $column->fixed,
                Kind::Choice => $this->values->weighted($column->choices),
                Kind::Reference => $this->target($column->reference->table, $column->reference->column, $plan->table->name),
                Kind::Email => $admin ? $this->adminEmail : $this->values->value($column->kind, $row, $definition->maxLength()),
                Kind::Slug => $this->values->value($column->kind, $row, $definition->maxLength(), $data['title'] ?? $data['name'] ?? null),
                default => $this->values->value($column->kind, $row, $definition->maxLength()),
            };
        }

        return $data;
    }

    private function target(string $table, string $column, string $from): mixed
    {
        // Une table qui se référence elle-même n'a pas de parent au départ.
        if ($table === $from) {
            return null;
        }

        $values = $this->targets["{$table}.{$column}"] ??= $this->pdo->query(
            'SELECT ' . SqliteSchema::quote($column) . ' FROM ' . SqliteSchema::quote($table)
            . ' ORDER BY ' . SqliteSchema::quote($column),
        )->fetchAll(PDO::FETCH_COLUMN);

        return $values === [] ? null : $values[$this->values->between(0, count($values) - 1)];
    }

    /** Relation d'un cycle : de préférence une ligne qui désigne celle-ci (premier message d'un sujet). */
    private function link(TablePlan $plan, string $name): void
    {
        $column = $plan->columns[$name];
        if ($column->reference === null) {
            return;
        }

        $child = SqliteSchema::quote($column->reference->table);
        $key = SqliteSchema::quote($column->reference->column);
        $back = null;
        foreach (SqliteSchema::read($this->pdo)[$column->reference->table]->columns as $candidate) {
            // La relation retour est déclarée, ou porte le nom usuel (topic_id pour topics).
            if ($candidate->reference?->table === $plan->table->name
                || $candidate->name === rtrim($plan->table->name, 's') . '_id') {
                $back = $candidate->name;
                break;
            }
        }
        if ($back === null) {
            return;
        }

        $parent = SqliteSchema::quote($plan->table->name);
        $this->pdo->exec(
            "UPDATE {$parent} SET " . SqliteSchema::quote($name) . " = (SELECT MIN({$key}) FROM {$child}"
            . " WHERE {$child}." . SqliteSchema::quote($back) . " = {$parent}.\"id\")",
        );
    }
}
