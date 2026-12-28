<?php

declare(strict_types=1);

namespace Astral\DbFake\Console;

use Astral\DbFake\Refusal;
use Astral\DbFake\Schema\SqliteSchema;
use Core\Console\Console;

/** db:fake:inspect — lecture seule : montre ce qui serait généré. */
final class InspectCommand extends AbstractCommand
{
    public function getName(): string
    {
        return 'db:fake:inspect';
    }

    public function getDescription(): string
    {
        return 'Montre, colonne par colonne, ce que db:fake écrirait';
    }

    protected function options(): array
    {
        return ['recipe'];
    }

    protected function handle(Options $input, Console $console): void
    {
        $path = $this->databasePath();
        $console->writeln("Base : SQLite {$path}");
        $schema = SqliteSchema::read(SqliteSchema::open($path, false));
        $planner = $this->planner($schema, $this->recipe($input));
        $failure = null;

        foreach ($schema as $name => $table) {
            $console->writeln('');
            if ($planner->skipped($name)) {
                $console->writeln("{$name} (ignorée)");
                continue;
            }
            $console->writeln($name);

            try {
                $plan = $planner->table($table, 1);
            } catch (Refusal $e) {
                $console->writeln('  ' . $e->getMessage());
                $failure ??= $e;
                continue;
            }

            foreach ($plan->columns as $column => $columnPlan) {
                $note = in_array("{$name}.{$column}", $plan->vague, true) ? '  ← à préciser dans la recette' : '';
                $console->writeln(sprintf('  %-28s %s%s', $column, $columnPlan->label(), $note));
            }
        }

        if ($failure !== null) {
            throw $failure;
        }
    }
}
