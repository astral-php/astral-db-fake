<?php

declare(strict_types=1);

namespace Astral\DbFake\Schema;

use Astral\DbFake\Refusal;
use PDO;

final class SqliteSchema implements Database
{
    private function __construct(private readonly PDO $pdo, private readonly string $path)
    {
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    public function label(): string
    {
        return "SQLite {$this->path}";
    }

    public function emptyRow(string $table): string
    {
        return 'INSERT INTO ' . $this->quote($table) . ' DEFAULT VALUES';
    }

    public static function open(string $path, bool $write): self
    {
        if (!is_file($path) || file_get_contents($path, length: 16) !== "SQLite format 3\0") {
            throw new Refusal("Base SQLite introuvable (lancer d'abord « migrate ») : {$path}");
        }

        // Jamais de création de fichier.
        $pdo = new PDO('sqlite:' . $path, options: [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::SQLITE_ATTR_OPEN_FLAGS => $write ? PDO::SQLITE_OPEN_READWRITE : PDO::SQLITE_OPEN_READONLY,
        ]);
        if ($write) {
            $pdo->exec('PRAGMA foreign_keys = ON');
        }

        return new self($pdo, $path);
    }

    public function quote(string $identifier): string
    {
        return '"' . str_replace('"', '""', $identifier) . '"';
    }

    /** @return array<string, Table> */
    public function triggers(): array
    {
        $rows = $this->pdo->query("SELECT tbl_name AS t, name AS n FROM sqlite_master WHERE type = 'trigger' ORDER BY 1, 2");

        return array_map(
            static fn (array $row): array => ['table' => (string) $row['t'], 'name' => (string) $row['n']],
            $rows->fetchAll(PDO::FETCH_ASSOC),
        );
    }

    public function tables(): array
    {
        $names = $this->pdo->query(
            "SELECT name FROM sqlite_master WHERE type = 'table' AND substr(name, 1, 7) <> 'sqlite_' ORDER BY name",
        )->fetchAll(PDO::FETCH_COLUMN);
        $tables = [];

        foreach ($names as $name) {
            $tables[(string) $name] = self::table($this->pdo, (string) $name);
        }

        ksort($tables, SORT_STRING);

        return $tables;
    }

    private static function table(PDO $pdo, string $name): Table
    {
        $query = static function (string $sql, string $argument) use ($pdo): array {
            $statement = $pdo->prepare($sql);
            $statement->execute([$argument]);

            return $statement->fetchAll(PDO::FETCH_ASSOC);
        };

        $rows = $query('SELECT name, type, "notnull", dflt_value, pk, hidden FROM pragma_table_xinfo(?) ORDER BY cid', $name);
        $primary = array_filter($rows, static fn (array $row): bool => (int) $row['pk'] > 0);
        usort($primary, static fn (array $a, array $b): int => $a['pk'] <=> $b['pk']);
        $primary = array_map(strval(...), array_column($primary, 'name'));

        $unique = $primary === [] ? [] : [$primary];
        foreach ($query('SELECT name FROM pragma_index_list(?) WHERE "unique" = 1', $name) as $index) {
            $columns = array_column($query('SELECT name FROM pragma_index_info(?)', (string) $index['name']), 'name');
            // Un index sur une expression n'a pas de nom de colonne.
            if ($columns !== [] && !in_array(null, $columns, true) && !in_array($columns, $unique, true)) {
                $unique[] = array_map(strval(...), $columns);
            }
        }

        $foreign = [];
        foreach ($query('SELECT "table", "from", "to" FROM pragma_foreign_key_list(?)', $name) as $key) {
            $foreign[(string) $key['from']] = new Reference((string) $key['table'], (string) ($key['to'] ?? 'id'));
        }

        $columns = [];
        foreach ($rows as $row) {
            $column = (string) $row['name'];
            $columns[] = new Column(
                name: $column,
                type: strtoupper((string) $row['type']),
                nullable: (int) $row['notnull'] === 0,
                default: $row['dflt_value'] === null ? null : (string) $row['dflt_value'],
                autoId: $primary === [$column] && strtoupper((string) $row['type']) === 'INTEGER' && !isset($foreign[$column]),
                generated: (int) $row['hidden'] >= 2,
                reference: $foreign[$column] ?? null,
            );
        }

        return new Table($name, $columns, $unique);
    }
}
