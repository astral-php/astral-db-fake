<?php

declare(strict_types=1);

namespace Astral\DbFake\Console;

use Astral\DbFake\Refusal;

/** Options « --nom », « --nom=valeur » ou « --nom valeur ». astral-core 2.1 n'a pas de classe Input. */
final class Options
{
    /** @var array<string, string|true> */
    private array $values = [];

    /**
     * @param list<string> $args
     * @param list<string> $allowed
     */
    public function __construct(array $args, array $allowed)
    {
        for ($i = 0, $count = count($args); $i < $count; $i++) {
            if (in_array($args[$i], ['--no-ansi', '--no-interaction'], true)) {
                continue;
            }
            [$name, $value] = array_pad(explode('=', substr($args[$i], 2), 2), 2, null);
            if (!str_starts_with($args[$i], '--') || !in_array($name, $allowed, true)) {
                throw new Refusal("Argument inconnu : {$args[$i]}");
            }
            if ($value === null && isset($args[$i + 1]) && !str_starts_with($args[$i + 1], '-')) {
                $value = $args[++$i];
            }
            $this->values[$name] = $value ?? true;
        }
    }

    public function has(string $name): bool
    {
        return isset($this->values[$name]);
    }

    public function string(string $name, ?string $default = null): ?string
    {
        $value = $this->values[$name] ?? null;
        if ($value === true) {
            throw new Refusal("L'option --{$name} attend une valeur.");
        }

        return $value ?? $default;
    }
}
