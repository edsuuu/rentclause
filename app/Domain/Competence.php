<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * O mês de uso a que a cobrança se refere.
 */
final readonly class Competence
{
    private const array MONTHS = [
        1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho',
        'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro',
    ];

    private function __construct(private DateTimeImmutable $firstDay) {}

    public static function fromDate(DateTimeInterface $date): self
    {
        return self::fromString($date->format('Y-m'));
    }

    public static function fromString(string $value): self
    {
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) !== 1) {
            throw new InvalidArgumentException("Competência inválida: {$value}.");
        }

        return new self(new DateTimeImmutable("{$value}-01"));
    }

    public function next(): self
    {
        return new self($this->firstDay->modify('+1 month'));
    }

    public function firstDay(): DateTimeImmutable
    {
        return $this->firstDay;
    }

    public function lastDay(): DateTimeImmutable
    {
        return $this->day($this->days());
    }

    /**
     * Dia 31 vira o último dia do mês.
     */
    public function day(int $day): DateTimeImmutable
    {
        return $this->firstDay->modify('+'.(min($day, $this->days()) - 1).' days');
    }

    public function days(): int
    {
        return (int) $this->firstDay->format('t');
    }

    public function isAfter(self $other): bool
    {
        return $this->firstDay > $other->firstDay;
    }

    public function label(): string
    {
        return self::MONTHS[(int) $this->firstDay->format('n')].' de '.$this->firstDay->format('Y');
    }

    public function toString(): string
    {
        return $this->firstDay->format('Y-m');
    }
}
