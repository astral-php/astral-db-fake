<?php

declare(strict_types=1);

namespace Astral\DbFake\Plan;

use Astral\DbFake\Recipe\Recipe;
use Astral\DbFake\Refusal;
use Astral\DbFake\Schema\Column;
use Astral\DbFake\Schema\Reference;
use Astral\DbFake\Schema\Table;

/** Choisit le générateur de chaque colonne, puis l'ordre des tables. */
final class Planner
{
    /** Tables techniques : une ligne inventée pourrait être exécutée ou ouvrir une session. */
    private const TECHNICAL = ['migrations', 'jobs', 'failed_jobs', 'sessions', 'remember_tokens', 'password_resets', 'password_reset_tokens'];

    /** @param array<string, Table> $schema */
    public function __construct(private readonly array $schema, private readonly Recipe $recipe)
    {
        $recipe->assertMatches($schema);
    }

    public function skipped(string $table): bool
    {
        return $this->recipe->tables[$table]['skip'] ?? in_array($table, self::TECHNICAL, true);
    }

    public function table(Table $table, int $count): TablePlan
    {
        $columns = [];
        $vague = [];

        foreach ($table->columns as $column) {
            $rule = $this->recipe->tables[$table->name]['columns'][$column->name] ?? null;
            $columns[$column->name] = $rule === null
                ? $this->guess($table, $column)
                : $this->fromRecipe($table, $column, $rule);

            if ($rule === null && !$column->hasDefault() && $column->choices === [] && preg_match('/^(status|state|type|action|kind)$|_(status|type)$/i', $column->name) === 1) {
                $vague[] = "{$table->name}.{$column->name}";
            }
        }

        return new TablePlan($table, $columns, $this->recipe->tables[$table->name]['count'] ?? $count, [], $vague);
    }

    /**
     * Ordre d'insertion : les tables visées d'abord. Un cycle est rompu par une relation nullable.
     *
     * @param array<string, TablePlan> $plans Tables à remplir
     * @param array<string, bool> $filled Tables qui ont déjà des lignes
     * @return list<TablePlan>
     */
    public function order(array $plans, array $filled): array
    {
        foreach ($plans as $plan) {
            foreach ($plan->columns as $name => $column) {
                $target = $column->reference?->table;
                if ($target === null || isset($plans[$target]) || ($filled[$target] ?? false)) {
                    continue;
                }
                if (!$plan->table->column($name)->nullable) {
                    throw new Refusal("Colonne obligatoire impossible à remplir : {$plan->table->name}.{$name} ({$target} restera vide).", Refusal::UNFILLABLE);
                }
            }
        }

        $ordered = [];
        $waiting = $plans;

        while ($waiting !== []) {
            $next = null;
            // D'abord une table dont toutes les cibles sont prêtes, sinon une dont les cibles obligatoires le sont.
            foreach ([false, true] as $defer) {
                foreach ($waiting as $name => $plan) {
                    $blocking = [];
                    foreach ($plan->columns as $columnName => $column) {
                        $target = $column->reference?->table;
                        if ($target !== null && $target !== $name && isset($waiting[$target])) {
                            $blocking[$columnName] = $plan->table->column($columnName)->nullable;
                        }
                    }
                    if ($blocking === [] || ($defer && !in_array(false, $blocking, true))) {
                        $next = $name;
                        $plan->deferred = array_keys($blocking);
                        break 2;
                    }
                }
            }

            if ($next === null) {
                throw new Refusal('Relations obligatoires en boucle : ' . implode(', ', array_keys($waiting)), Refusal::UNFILLABLE);
            }

            $ordered[] = $waiting[$next];
            unset($waiting[$next]);
        }

        return $ordered;
    }

    /** @param array<string, mixed> $rule */
    private function fromRecipe(Table $table, Column $column, array $rule): ColumnPlan
    {
        $null = $rule['null'] ?? 0;
        if ($null > 0 && !$column->nullable) {
            throw new Refusal("Recette : {$table->name}.{$column->name} n'accepte pas NULL.");
        }

        if (array_key_exists('value', $rule)) {
            return new ColumnPlan(Kind::Fixed, fixed: $rule['value'], nullPercent: $null);
        }
        if (isset($rule['values'])) {
            $choices = [];
            $list = array_is_list($rule['values']);
            foreach ($rule['values'] as $key => $value) {
                $choices[] = $list ? [$value, 1] : [$key, $value];
            }

            return new ColumnPlan(Kind::Choice, choices: $choices, nullPercent: $null);
        }
        if (isset($rule['references'])) {
            [$target, $key] = explode('.', $rule['references']);

            return new ColumnPlan(Kind::Reference, new Reference($target, $key, false), nullPercent: $null);
        }
        if (isset($rule['kind'])) {
            return new ColumnPlan(Kind::from((string) Recipe::kindLabel($rule['kind'])), nullPercent: $null);
        }

        $guess = $this->guess($table, $column, true);

        return new ColumnPlan($guess->kind, $guess->reference, nullPercent: $null);
    }

    private function guess(Table $table, Column $column, bool $optional = false): ColumnPlan
    {
        $name = strtolower($column->name);
        $type = $column->type;
        $integer = str_contains($type, 'INT');

        if ($column->autoId || $column->generated) {
            return new ColumnPlan(Kind::Skip);
        }
        // Jetons et secrets : jamais de valeur inventée.
        if (preg_match('/token|secret|selector|reset|expires/', $name) === 1) {
            return new ColumnPlan($column->nullable ? Kind::Null : ($column->hasDefault() ? Kind::Skip : $this->refuse($table, $column)));
        }

        $reference = $column->reference ?? ($integer ? $this->infer($table, $name) : null);
        if ($reference !== null) {
            return new ColumnPlan(Kind::Reference, $reference);
        }
        if ($column->choices !== [] && $name !== 'role') {
            // Une valeur par défaut reste préférable à un tirage au sort.
            return $column->hasDefault() && !$optional
                ? new ColumnPlan(Kind::Skip)
                : new ColumnPlan(Kind::Choice, choices: array_map(static fn (string $v): array => [$v, 1], $column->choices));
        }
        if (str_contains($type, 'JSON')) {
            return new ColumnPlan($column->nullable ? Kind::Null : Kind::Fixed, fixed: '{}');
        }
        if ($name === 'role') {
            return new ColumnPlan($table->name === 'users' ? Kind::Role : Kind::Skip);
        }
        if (str_contains($name, 'password')) {
            return new ColumnPlan(Kind::Password);
        }
        if (str_ends_with($name, '_at') || str_contains($type, 'DATE') || str_contains($type, 'TIME')) {
            // « remboursé le », « expédié le » : une date dirait que l'événement a eu lieu.
            $usual = preg_match('/^(created|updated|published|email_verified|executed|last_post)_at$/', $name) === 1;

            return new ColumnPlan($column->nullable && !$usual && !$optional ? Kind::Null : Kind::Date);
        }
        if (str_contains($name, 'email') && !$integer) {
            return new ColumnPlan(Kind::Email);
        }
        if (preg_match('/_(path|url)$/', $name) === 1 && $column->nullable) {
            return new ColumnPlan(Kind::Null);
        }
        if (str_ends_with($name, '_id') && !$integer) {
            return new ColumnPlan($column->nullable ? Kind::Null : ($column->hasDefault() ? Kind::Skip : Kind::External));
        }

        // Motif d'un remboursement ou d'un refus : vide tant que l'événement n'a pas eu lieu.
        // (MySQL interdit une valeur par défaut sur TEXT, là où SQLite a « '' ».)
        if (preg_match('/(refund|reject|cancel)\w*_(reason|note)$/', $name) === 1) {
            return $column->hasDefault() ? new ColumnPlan(Kind::Skip)
                : new ColumnPlan($column->nullable ? Kind::Null : Kind::Fixed, fixed: '');
        }

        $content = preg_match('/^(body|content|excerpt|description|message)$/', $name) === 1;
        // Une valeur par défaut vaut mieux qu'une valeur devinée (statuts, drapeaux), sauf pour un contenu vide.
        if ($column->hasDefault() && !$optional && !($content && $column->default === "''")) {
            return new ColumnPlan(Kind::Skip);
        }

        return new ColumnPlan(match (true) {
            str_contains($type, 'BOOL'), preg_match('/^(is|has|can|allow)_/', $name) === 1 => Kind::Boolean,
            $integer && str_ends_with($name, '_cents') => Kind::Amount,
            $integer && $name === 'quantity' => Kind::Quantity,
            $integer => Kind::Integer,
            preg_match('/REAL|DEC|NUM|FLOA|DOUB/', $type) === 1 => Kind::Decimal,
            str_contains($type, 'BLOB') => $column->nullable ? Kind::Null : $this->refuse($table, $column),
            $name === 'slug' => Kind::Slug,
            $name === 'title' => Kind::Title,
            $content => Kind::Paragraph,
            preg_match('/^(name|full_?name|nom|author)$/', $name) === 1
                => preg_match('/(categor|tag|product|forum)/', $table->name) === 1 ? Kind::Title : Kind::Name,
            default => Kind::Text,
        });
    }

    /** Relation non déclarée, déduite d'une colonne entière : user_id → users, category_id → blog_categories. */
    private function infer(Table $table, string $column): ?Reference
    {
        if (in_array($column, ['created_by', 'updated_by', 'reviewed_by'], true)) {
            $words = ['user'];
        } elseif (str_ends_with($column, '_id')) {
            $words = explode('_', substr($column, 0, -3));
        } else {
            return null;
        }

        // first_post_id : « first_post » puis « post ».
        for (; $words !== []; array_shift($words)) {
            $base = implode('_', $words);
            $plurals = [$base . 's', str_ends_with($base, 'y') ? substr($base, 0, -1) . 'ies' : $base . 'es', $base];

            foreach ($plurals as $candidate) {
                if (($this->schema[$candidate] ?? null)?->column('id') !== null) {
                    return new Reference($candidate, 'id', false);
                }
            }
            $prefixed = [];
            foreach ($this->schema as $name => $other) {
                foreach ($plurals as $candidate) {
                    if (str_ends_with((string) $name, "_{$candidate}") && $other->column('id') !== null) {
                        $prefixed[] = (string) $name;
                    }
                }
            }
            // Plusieurs candidates : celle qui partage le préfixe de la table, sinon rien.
            $prefix = explode('_', $table->name)[0] . '_';
            $same = array_values(array_filter($prefixed, static fn (string $n): bool => str_starts_with($n, $prefix)));
            if (count($same) === 1 || count($prefixed) === 1) {
                return new Reference($same[0] ?? $prefixed[0], 'id', false);
            }
        }

        return null;
    }

    private function refuse(Table $table, Column $column): never
    {
        throw new Refusal("Colonne obligatoire impossible à remplir : {$table->name}.{$column->name}", Refusal::UNFILLABLE);
    }
}
