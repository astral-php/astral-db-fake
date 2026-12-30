<?php

declare(strict_types=1);

namespace Astral\DbFake\Console;

use Astral\DbFake\Refusal;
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
        $database = $this->database(false);
        $console->writeln('Base : ' . $database->label());
        $schema = $database->tables();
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

        foreach ($database->triggers() as $trigger) {
            $console->warning("Déclencheur {$trigger['name']} sur {$trigger['table']} : il peut écrire ailleurs.");
        }
        if ($failure !== null) {
            throw $failure;
        }
    }
}
