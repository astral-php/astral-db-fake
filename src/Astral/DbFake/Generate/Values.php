<?php

declare(strict_types=1);

namespace Astral\DbFake\Generate;

use Astral\DbFake\Plan\Kind;
use Astral\DbFake\Refusal;
use Random\Engine\Mt19937;
use Random\Randomizer;

/** Valeurs inventées, sans dépendance. Même graine et même date de référence : mêmes valeurs. */
final class Values
{
    private const FIRST = ['Alice', 'Amélie', 'Baptiste', 'Chloé', 'Clément', 'Élise', 'Gaël', 'Hugo', 'Inès', 'Jules',
        'Léa', 'Louis', 'Manon', 'Mathis', 'Noémie', 'Océane', 'Paul', 'Romane', 'Théo', 'Zoé'];
    private const LAST = ['Aubert', 'Bernard', 'Blanc', 'Carpentier', 'Dubois', 'Faure', 'Garnier', 'Girard', 'Lambert',
        'Leclerc', 'Lefèvre', 'Marchand', 'Mercier', 'Moreau', 'Perrin', 'Renard', 'Robin', 'Roussel', 'Vidal', 'Weber'];
    private const WORDS = ['atelier', 'balise', 'cahier', 'détail', 'essai', 'fenêtre', 'grille', 'horizon', 'index',
        'journal', 'lanterne', 'module', 'note', 'outil', 'projet', 'repère', 'saison', 'tableau', 'version', 'volet'];
    private const ACCENTS = ['à' => 'a', 'â' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i',
        'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'É' => 'e'];

    private readonly Randomizer $random;

    public function __construct(int $seed, private readonly int $reference)
    {
        $this->random = new Randomizer(new Mt19937($seed));
    }

    public function between(int $min, int $max): int
    {
        return $this->random->getInt($min, $max);
    }

    /** @param list<array{mixed, int}> $choices */
    public function weighted(array $choices): mixed
    {
        $draw = $this->between(1, (int) array_sum(array_column($choices, 1)));
        foreach ($choices as [$value, $weight]) {
            if (($draw -= $weight) <= 0) {
                return $value;
            }
        }

        return $choices[0][0];
    }

    public function value(Kind $kind, int $row, ?int $maxLength, ?string $from = null): string|int|float
    {
        $value = match ($kind) {
            Kind::Name => $this->pick(self::FIRST) . ' ' . $this->pick(self::LAST),
            Kind::Email => $this->email($row, $maxLength),
            Kind::Date => gmdate('Y-m-d H:i:s', $this->reference - $this->between(0, 365 * 86400)),
            Kind::Title => ucfirst($this->words(3)),
            Kind::Text => ucfirst($this->words(5)),
            Kind::Paragraph => implode(' ', array_map(fn (): string => ucfirst($this->words($this->between(6, 12))) . '.', range(1, 4))),
            Kind::Slug => $this->slug($from ?? $this->words(3), $row, $maxLength),
            Kind::External => 'fake_' . bin2hex($this->random->getBytes(10)),
            Kind::Integer => $this->between(0, 100),
            Kind::Amount => $this->between(100, 50000),
            Kind::Quantity => $this->between(1, 5),
            Kind::Decimal => $this->between(100, 100000) / 100,
            Kind::Boolean => $this->between(0, 1),
            Kind::Street => $this->between(1, 120) . ' rue ' . ucfirst($this->pick(self::WORDS)),
            Kind::Postal => '00000',
            Kind::City => ucfirst($this->pick(self::WORDS)) . 'ville',
            default => throw new \LogicException("Aucune valeur pour {$kind->name}."),
        };

        return $maxLength !== null && is_string($value) ? mb_substr($value, 0, $maxLength) : $value;
    }

    /** Jamais tronquée : une adresse coupée pourrait sortir du domaine réservé « .test ». */
    private function email(int $row, ?int $maxLength): string
    {
        $email = "compte{$row}." . bin2hex($this->random->getBytes(3)) . '@example.test';
        if ($maxLength === null || strlen($email) <= $maxLength) {
            return $email;
        }
        $short = "c{$row}@x.test";

        return strlen($short) <= $maxLength ? $short : throw new Refusal(
            "Colonne d'e-mail trop courte ({$maxLength} caractères).",
            Refusal::UNFILLABLE,
        );
    }

    private function slug(string $text, int $row, ?int $maxLength): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower(strtr($text, self::ACCENTS))), '-');
        $suffix = "-{$row}";

        return ($maxLength === null ? $slug : substr($slug, 0, max(0, $maxLength - strlen($suffix)))) . $suffix;
    }

    private function words(int $count): string
    {
        return implode(' ', array_map(fn (): string => $this->pick(self::WORDS), range(1, $count)));
    }

    /** @param list<string> $list */
    private function pick(array $list): string
    {
        return $list[$this->between(0, count($list) - 1)];
    }
}
