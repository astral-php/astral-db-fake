<?php

declare(strict_types=1);

namespace Astral\DbFake\Console;

use Astral\DbFake\Plan\Planner;
use Astral\DbFake\Recipe\Recipe;
use Astral\DbFake\Refusal;
use Astral\DbFake\Schema\Database;
use Astral\DbFake\Schema\MysqlSchema;
use Astral\DbFake\Schema\SqliteSchema;
use Astral\DbFake\Schema\Table;
use Core\Console\CommandInterface;
use Core\Console\Console;

abstract class AbstractCommand implements CommandInterface
{
    private readonly string $basePath;

    public function __construct(?string $basePath = null)
    {
        $this->basePath = $basePath ?? (defined('BASE_PATH') ? (string) constant('BASE_PATH') : (string) getcwd());
    }

    /** @return list<CommandInterface> Pour les consoles qui enregistrent leurs commandes à la main. */
    public static function all(?string $basePath = null): array
    {
        return [new InspectCommand($basePath), new FakeCommand($basePath)];
    }

    /** @return list<string> Options acceptées */
    abstract protected function options(): array;

    abstract protected function handle(Options $input, Console $console): void;

    /** @param list<string> $args */
    public function execute(array $args, Console $console): int
    {
        try {
            $this->handle(new Options($args, $this->options()), $console);

            return 0;
        } catch (Refusal $e) {
            $console->error($e->getMessage());

            return $e->getCode();
        } catch (\Throwable $e) {
            // Le message d'une erreur SQL peut contenir des valeurs : seule sa classe est affichée.
            $console->error('Erreur interne : ' . $e::class);

            return 1;
        }
    }

    /** --recipe, sinon config/db-fake.json s'il existe. */
    protected function recipe(Options $input): Recipe
    {
        $path = $input->string('recipe');
        if ($path !== null) {
            return Recipe::load($path);
        }
        $default = $this->basePath . '/config/db-fake.json';

        return is_file($default) ? Recipe::load($default) : Recipe::empty();
    }

    /** @param array<string, Table> $schema */
    protected function planner(array $schema, Recipe $recipe): Planner
    {
        return new Planner($schema, $recipe);
    }

    /** Base déclarée par l'application, dans config/database.php. */
    protected function database(bool $write): Database
    {
        $file = $this->basePath . '/config/database.php';
        $config = is_file($file) ? require $file : null;

        if (!is_array($config) || !isset($config['driver'], $config['database'])) {
            throw new Refusal('config/database.php introuvable ou incomplet.');
        }

        return match ($config['driver']) {
            'sqlite' => SqliteSchema::open((string) $config['database'], $write),
            'mysql' => MysqlSchema::open($config),
            default => throw new Refusal('Seuls SQLite et MySQL sont pris en charge.'),
        };
    }
}
