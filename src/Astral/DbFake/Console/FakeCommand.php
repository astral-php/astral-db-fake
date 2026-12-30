<?php

declare(strict_types=1);

namespace Astral\DbFake\Console;

use Astral\DbFake\Generate\Values;
use Astral\DbFake\Guard\Environment;
use Astral\DbFake\Plan\Kind;
use Astral\DbFake\Refusal;
use Astral\DbFake\Write\Inserter;
use Core\Console\Console;

/** db:fake — remplit les tables vides d'une base SQLite ou MySQL. */
final class FakeCommand extends AbstractCommand
{
    public function getName(): string
    {
        return 'db:fake';
    }

    public function getDescription(): string
    {
        return 'Remplit les tables vides avec des données inventées (--count, --seed, --table, --edge-cases, --dry-run)';
    }

    protected function options(): array
    {
        return ['count', 'seed', 'admin', 'recipe', 'table', 'dry-run', 'edge-cases'];
    }

    protected function handle(Options $input, Console $console): void
    {

        $count = $this->integer($input, 'count', 20, 1, 100000);
        $seed = $this->integer($input, 'seed', random_int(1, 999999), 0, PHP_INT_MAX);
        $admin = (string) $input->string('admin', 'admin@demo.test');
        if (preg_match('/^[^@\s]+@[^@\s]+\.test$/', $admin) !== 1) {
            throw new Refusal('--admin attend une adresse en .test.');
        }
        $dryRun = $input->has('dry-run');

        Environment::assertDevelopment();
        $database = $this->database(!$dryRun);
        $console->writeln('Base : ' . $database->label());
        $schema = $database->tables();
        $recipe = $this->recipe($input);
        $planner = $this->planner($schema, $recipe);

        $wanted = array_values(array_filter(explode(',', (string) $input->string('table', ''))));
        $unknown = array_diff($wanted, array_keys($schema));
        if ($unknown !== []) {
            throw new Refusal('Table inconnue : ' . implode(', ', $unknown));
        }

        $plans = [];
        $filled = [];
        foreach ($schema as $name => $table) {
            $filled[$name] = !Inserter::isEmpty($database, $name);
            if ($planner->skipped($name) || ($wanted !== [] && !in_array($name, $wanted, true))) {
                continue;
            }
            if ($filled[$name]) {
                $console->writeln("{$name} : déjà remplie, laissée intacte.");
                continue;
            }
            $plans[$name] = $planner->table($table, $count);
        }

        if ($plans === []) {
            throw new Refusal('Aucune table vide à remplir : rien n\'a été écrit.');
        }
        // Sans transaction, « tout ou rien » ne serait pas tenu.
        $unsafe = array_keys(array_filter($plans, static fn ($p): bool => !$p->table->transactional));
        if ($unsafe !== []) {
            throw new Refusal('Tables sans transaction (moteur autre qu\'InnoDB) : ' . implode(', ', $unsafe));
        }
        $ordered = $planner->order($plans, $filled);
        $vague = array_merge(...array_values(array_map(static fn ($p): array => $p->vague, $plans)));
        if ($vague !== []) {
            $console->warning('À préciser dans config/db-fake.json : ' . implode(', ', $vague));
        }

        foreach ($database->triggers() as $trigger) {
            if (isset($plans[$trigger['table']])) {
                $console->warning("Déclencheur {$trigger['name']} sur {$trigger['table']} : il peut écrire ailleurs.");
            }
        }
        $edgeCases = $input->has('edge-cases');
        $short = array_keys(array_filter($plans, static fn ($p): bool => $p->count < 5));
        if ($edgeCases && $short !== []) {
            $console->warning('Moins de 5 lignes, cas limites incomplets : ' . implode(', ', $short));
        }

        if ($dryRun) {
            foreach ($ordered as $plan) {
                $console->writeln("Essai à blanc : {$plan->table->name}, {$plan->count} ligne(s).");
            }

            return;
        }

        $password = bin2hex(random_bytes(9));
        $values = new Values($seed, $recipe->date ?? (int) strtotime(gmdate('Y-m-d') . ' 00:00:00 UTC'));
        $written = (new Inserter($database, $values, password_hash($password, PASSWORD_DEFAULT), $admin, $edgeCases))->insert($ordered);

        foreach ($written as $name => $rows) {
            $console->success("{$name} : {$rows} ligne(s) écrite(s).");
        }
        $console->writeln("Graine : {$seed} (--seed={$seed} pour les mêmes valeurs)");

        $users = $plans['users'] ?? null;
        if ($users !== null && ($users->columns['role'] ?? null)?->kind === Kind::Role) {
            $console->writeln("Administrateur : {$admin}");
        }
        foreach ($plans as $plan) {
            if (array_filter($plan->columns, static fn ($c): bool => $c->kind === Kind::Password) !== []) {
                $console->writeln("Mot de passe de tous les comptes (affiché une seule fois) : {$password}");
                break;
            }
        }
    }

    private function integer(Options $input, string $name, int $default, int $min, int $max): int
    {
        $value = filter_var($input->string($name, (string) $default), FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);

        return $value === false ? throw new Refusal("--{$name} attend un entier de {$min} à {$max}.") : $value;
    }
}
