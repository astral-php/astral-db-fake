<?php

declare(strict_types=1);

namespace Astral\DbFake\Recipe;

use Astral\DbFake\Plan\Kind;
use Astral\DbFake\Refusal;
use Astral\DbFake\Schema\Table;

/** Recette JSON : ce que le schéma ne dit pas. Toute clé, table ou colonne inconnue est refusée. */
final class Recipe
{
    /** @param array<string, array<string, mixed>> $tables */
    private function __construct(public readonly array $tables, public readonly ?int $date)
    {
    }

    public static function empty(): self
    {
        return new self([], null);
    }

    public static function load(string $path): self
    {
        if (!is_file($path)) {
            throw new Refusal("Recette introuvable : {$path}");
        }

        try {
            $data = json_decode((string) file_get_contents($path), true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new Refusal("Recette illisible : {$e->getMessage()}");
        }

        self::keys($data, ['date', 'tables'], 'recette');
        $date = null;
        if (isset($data['date'])) {
            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $data['date'], new \DateTimeZone('UTC'));
            $date = $parsed === false ? throw new Refusal('Recette : « date » attend AAAA-MM-JJ.') : $parsed->getTimestamp();
        }

        $tables = $data['tables'] ?? [];
        if (!is_array($tables)) {
            throw new Refusal('Recette : « tables » doit être un objet.');
        }

        foreach ($tables as $table => $settings) {
            self::keys($settings, ['count', 'skip', 'columns'], (string) $table);

            if (isset($settings['count']) && (!is_int($settings['count']) || $settings['count'] < 1 || $settings['count'] > 100000)) {
                throw new Refusal("Recette : « count » de {$table} attend un entier de 1 à 100000.");
            }
            if (isset($settings['skip']) && !is_bool($settings['skip'])) {
                throw new Refusal("Recette : « skip » de {$table} attend true ou false.");
            }

            foreach ($settings['columns'] ?? [] as $column => $rule) {
                self::rule($rule, "{$table}.{$column}");
            }
        }

        return new self($tables, $date);
    }

    /** @param array<string, Table> $schema */
    public function assertMatches(array $schema): void
    {
        foreach ($this->tables as $name => $settings) {
            $table = $schema[$name] ?? throw new Refusal("Recette : table inconnue « {$name} ».");

            foreach ($settings['columns'] ?? [] as $column => $rule) {
                if ($table->column((string) $column) === null) {
                    throw new Refusal("Recette : colonne inconnue « {$name}.{$column} ».");
                }
                if (isset($rule['references'])) {
                    [$target, $key] = explode('.', $rule['references']);
                    if (($schema[$target] ?? null)?->column($key) === null) {
                        throw new Refusal("Recette : relation inconnue « {$rule['references']} ».");
                    }
                }
            }
        }
    }

    private static function rule(mixed $rule, string $where): void
    {
        self::keys($rule, ['values', 'value', 'kind', 'references', 'null'], $where);

        if (count(array_diff(array_keys($rule), ['null'])) > 1) {
            throw new Refusal("Recette : {$where} ne prend qu'une règle parmi values, value, kind, references.");
        }
        if (array_key_exists('values', $rule) && (!is_array($rule['values']) || $rule['values'] === []
            || (!array_is_list($rule['values']) && array_filter($rule['values'], static fn (mixed $w): bool => !is_int($w) || $w < 1) !== []))) {
            throw new Refusal("Recette : « values » de {$where} attend une liste, ou un objet valeur → poids entier.");
        }
        if (array_key_exists('value', $rule) && is_array($rule['value'])) {
            throw new Refusal("Recette : « value » de {$where} attend une valeur simple.");
        }
        if (isset($rule['kind']) && !in_array(Kind::tryFrom((string) self::kindLabel($rule['kind'])), Kind::selectable(), true)) {
            throw new Refusal("Recette : « kind » inconnu pour {$where} ({$rule['kind']}).");
        }
        if (isset($rule['references']) && (!is_string($rule['references']) || substr_count($rule['references'], '.') !== 1)) {
            throw new Refusal("Recette : « references » de {$where} attend table.colonne.");
        }
        if (isset($rule['null']) && (!is_int($rule['null']) || $rule['null'] < 0 || $rule['null'] > 100)) {
            throw new Refusal("Recette : « null » de {$where} attend un pourcentage de 0 à 100.");
        }
    }

    /** Traduit le nom écrit dans la recette (« paragraph ») en générateur. */
    public static function kindLabel(mixed $name): ?string
    {
        foreach (Kind::selectable() as $kind) {
            if (is_string($name) && strtolower($kind->name) === $name) {
                return $kind->value;
            }
        }

        return null;
    }

    /** @param list<string> $allowed */
    private static function keys(mixed $data, array $allowed, string $where): void
    {
        if (!is_array($data)) {
            throw new Refusal("Recette : {$where} doit être un objet.");
        }
        $unknown = array_diff(array_keys($data), $allowed);
        if ($unknown !== []) {
            throw new Refusal("Recette : clé inconnue « " . implode(', ', $unknown) . " » dans {$where}.");
        }
    }
}
