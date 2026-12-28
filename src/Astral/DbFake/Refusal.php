<?php

declare(strict_types=1);

namespace Astral\DbFake;

/** Refus attendu : le message est affiché tel quel et le code de sortie transmis. */
final class Refusal extends \RuntimeException
{
    public const GUARD = 2;
    public const UNFILLABLE = 3;

    public function __construct(string $message, int $code = self::GUARD)
    {
        parent::__construct($message, $code);
    }
}
