<?php

declare(strict_types=1);

namespace App\Support;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Cache;
use LogicException;

/**
 * "Hoje" e "agora" de contrato e de dinheiro. O instante é UTC, como no banco. O dia é o de Brasília,
 * à meia-noite em UTC, igual às colunas de data, para os dois se compararem direto.
 */
final class BusinessClock
{
    public const string TIMEZONE = 'America/Sao_Paulo';

    private const string CACHE_KEY = 'business-clock';

    public static function now(): CarbonImmutable
    {
        $fixedAt = self::canBeFixed() ? Cache::get(self::CACHE_KEY) : null;

        return is_string($fixedAt) ? CarbonImmutable::parse($fixedAt, 'UTC') : CarbonImmutable::now('UTC');
    }

    public static function today(): CarbonImmutable
    {
        return self::dayOf(self::now());
    }

    public static function dayOf(CarbonImmutable $instant): CarbonImmutable
    {
        return CarbonImmutable::parse($instant->setTimezone(self::TIMEZONE)->toDateString(), 'UTC');
    }

    /**
     * Quando só se sabe o dia, vale o meio-dia de Brasília: o dia não muda na conversão para UTC.
     */
    public static function noonOf(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse("{$date} 12:00", self::TIMEZONE)->utc();
    }

    /**
     * @param  string|null  $instant  no horário de Brasília; nulo volta ao relógio de verdade
     */
    public static function fix(?string $instant): void
    {
        if (! self::canBeFixed()) {
            throw new LogicException('O relógio só aceita data fixada em ambiente local ou de teste.');
        }

        if (is_null($instant)) {
            Cache::forget(self::CACHE_KEY);

            return;
        }

        Cache::forever(self::CACHE_KEY, CarbonImmutable::parse($instant, self::TIMEZONE)->utc()->toDateTimeString());
    }

    /**
     * Roda com o relógio parado em $instant e devolve o relógio como estava.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    public static function at(string $instant, Closure $callback): mixed
    {
        $previous = Cache::get(self::CACHE_KEY);
        self::fix($instant);

        try {
            return $callback();
        } finally {
            is_null($previous) ? Cache::forget(self::CACHE_KEY) : Cache::forever(self::CACHE_KEY, $previous);
        }
    }

    private static function canBeFixed(): bool
    {
        return app()->environment('local', 'testing');
    }
}
