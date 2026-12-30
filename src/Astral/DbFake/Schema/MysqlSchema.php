<?php

declare(strict_types=1);

namespace Astral\DbFake\Schema;

use Astral\DbFake\Refusal;
use PDO;

final class MysqlSchema implements Database
{
    private function __construct(private readonly PDO $pdo, private readonly string $database, private readonly string $server)
    {
    }

    /** @param array<string, mixed> $config Contenu de config/database.php */
    public static function open(array $config): self
    {
        $host = (string) ($config['host'] ?? '127.0.0.1');
        $port = (int) ($config['port'] ?? 3306);
        $database = (string) $config['database'];
        $server = "{$host}:{$port}";

        if (!extension_loaded('pdo_mysql')) {
            throw new Refusal('L\'extension pdo_mysql est absente.');
        }

        try {
            $pdo = new PDO(
                "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
                (string) ($config['username'] ?? 'root'),
                (string) ($config['password'] ?? ''),
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false],
            );
        } catch (\PDOException) {
            // Le message d'origine peut citer l'utilisateur et l'hôte : il n'est pas repris.
            throw new Refusal("Connexion MySQL refusée ou base absente : {$server}/{$database}.");
        }

        $pdo->exec("SET SESSION time_zone = '+00:00'");

        return new self($pdo, $database, $server);
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    public function label(): string
    {
        return "MySQL {$this->server}/{$this->database}";
    }

    public function quote(string $identifier): string
    {
        return '`' . str_replace('`', '``', $identifier) . '`';
    }

    public function emptyRow(string $table): string
    {
        return 'INSERT INTO ' . $this->quote($table) . ' () VALUES ()';
    }

    public function tables(): array
    {
        $engines = array_column($this->select(
            "SELECT TABLE_NAME AS name, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'",
        ), 'engine', 'name');

        $columns = [];
        foreach ($this->select(
            'SELECT TABLE_NAME AS t, COLUMN_NAME AS name, DATA_TYPE AS data_type, COLUMN_TYPE AS column_type,'
            . ' IS_NULLABLE AS nullable, COLUMN_DEFAULT AS dflt, EXTRA AS extra, CHARACTER_SET_NAME AS charset'
            . ' FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME, ORDINAL_POSITION',
        ) as $row) {
            $columns[$row['t']][] = $row;
        }

        $unique = [];
        foreach ($this->select(
            'SELECT TABLE_NAME AS t, INDEX_NAME AS i, COLUMN_NAME AS c FROM information_schema.STATISTICS'
            . ' WHERE TABLE_SCHEMA = ? AND NON_UNIQUE = 0 ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX',
        ) as $row) {
            $unique[$row['t']][$row['i']][] = (string) $row['c'];
        }

        $foreign = [];
        foreach ($this->select(
            'SELECT TABLE_NAME AS t, COLUMN_NAME AS c, REFERENCED_TABLE_NAME AS rt, REFERENCED_COLUMN_NAME AS rc'
            . ' FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND REFERENCED_TABLE_SCHEMA = TABLE_SCHEMA',
        ) as $row) {
            $foreign[$row['t']][$row['c']] = new Reference((string) $row['rt'], (string) $row['rc']);
        }

        $tables = [];
        foreach ($engines as $name => $engine) {
            $name = (string) $name;
            $primary = $unique[$name]['PRIMARY'] ?? [];
            $list = [];

            foreach ($columns[$name] ?? [] as $row) {
                $column = (string) $row['name'];
                $extra = strtolower((string) $row['extra']);
                $list[] = new Column(
                    name: $column,
                    type: self::type((string) $row['data_type'], (string) $row['column_type']),
                    nullable: $row['nullable'] === 'YES',
                    // « DEFAULT '' » est noté comme dans SQLite.
                    default: $row['dflt'] === null ? null : ($row['dflt'] === '' ? "''" : (string) $row['dflt']),
                    autoId: str_contains($extra, 'auto_increment'),
                    // « DEFAULT_GENERATED » désigne une valeur par défaut, pas une colonne calculée.
                    generated: str_contains($extra, 'virtual generated') || str_contains($extra, 'stored generated'),
                    reference: $foreign[$name][$column] ?? null,
                    choices: self::choices((string) $row['data_type'], (string) $row['column_type']),
                    emoji: in_array($row['charset'], [null, 'utf8mb4'], true),
                );
            }

            $tables[$name] = new Table($name, $list, array_values($unique[$name] ?? []), strtolower((string) $engine) === 'innodb');
        }
        ksort($tables, SORT_STRING);

        return $tables;
    }

    public function triggers(): array
    {
        return array_map(
            static fn (array $row): array => ['table' => (string) $row['t'], 'name' => (string) $row['n']],
            $this->select('SELECT EVENT_OBJECT_TABLE AS t, TRIGGER_NAME AS n FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ? ORDER BY 1, 2'),
        );
    }

    /** @return list<array<string, mixed>> */
    private function select(string $sql): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute([$this->database]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Ramène les types MySQL aux familles que le plan reconnaît. */
    private static function type(string $data, string $column): string
    {
        return match (true) {
            strtolower($column) === 'tinyint(1)' => 'BOOLEAN',
            // « POINT » contient « INT ».
            in_array(strtolower($data), ['point', 'multipoint', 'geometry', 'linestring', 'polygon'], true) => 'BLOB',
            default => strtoupper($column),
        };
    }

    /** @return list<string> Valeurs d'une colonne ENUM ou SET. */
    private static function choices(string $data, string $column): array
    {
        if (!in_array(strtolower($data), ['enum', 'set'], true)) {
            return [];
        }
        preg_match_all("/'((?:[^']|'')*)'/", $column, $matches);

        return array_map(static fn (string $v): string => str_replace("''", "'", $v), $matches[1]);
    }
}
