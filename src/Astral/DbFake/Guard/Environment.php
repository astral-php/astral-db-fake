<?php

declare(strict_types=1);

namespace Astral\DbFake\Guard;

use Astral\DbFake\Refusal;

/** Aucune écriture hors d'un environnement de développement déclaré (fail-closed). */
final class Environment
{
    private const ALLOWED = ['development', 'dev', 'local', 'testing'];

    public static function assertDevelopment(): void
    {
        $env = $_ENV['APP_ENV'] ?? getenv('APP_ENV');

        if (!is_string($env) || !in_array(strtolower($env), self::ALLOWED, true)) {
            throw new Refusal('Refus : APP_ENV doit valoir ' . implode(', ', self::ALLOWED) . '.');
        }
    }
}
