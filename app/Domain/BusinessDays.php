<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

final readonly class BusinessDays
{
    /**
     * @param  array<int, string>  $holidays  "MM-DD" para o que se repete todo ano, "AAAA-MM-DD" para uma vez só
     */
    public function __construct(private array $holidays) {}

    public function nth(int $position, Competence $month): DateTimeImmutable
    {
        $day = $month->firstDay();
        $count = $this->isBusinessDay($day) ? 1 : 0;
        while ($count < $position) {
            $day = $day->modify('+1 day');
            $count += $this->isBusinessDay($day) ? 1 : 0;
        }

        return $day;
    }

    private function isBusinessDay(DateTimeImmutable $day): bool
    {
        return (int) $day->format('N') < 6
            && ! in_array($day->format('m-d'), $this->holidays, true)
            && ! in_array($day->format('Y-m-d'), $this->holidays, true);
    }
}
