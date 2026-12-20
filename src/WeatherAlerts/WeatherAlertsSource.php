<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\WeatherAlerts;

use Closure;
use InvalidArgumentException;
use LogicTapcraft\DataSources\Common\Shelf;
use LogicTapcraft\DataSources\Common\ShelvedSource;
use LogicTapcraft\DataSources\Common\Tuning;
use LogicTapcraft\Exceptions\DataSourceException;
use RuntimeException;
use Throwable;

/**
 * US weather alerts, a whole state at a time, keyed by county, for your rules to read:
 *
 *     weather.<state>.<what>              weather.TX.alerts           every alert in Texas
 *     weather.<state>.<county>.<what>     weather.TX.Travis.severe    the severe ones in Travis County
 *
 * Extend it, and name your states:
 *
 *     final class OurWeather extends WeatherAlertsSource
 *     {
 *         public const array STATES = ['TX'];
 *     }
 *
 * Each <what> is a count, 0 for none, of the alerts in effect as the tap reads it: from the moment each starts until it
 * ends. One issued for later is in upcoming alone until it starts:
 *
 *     alerts         all of them
 *     severe, mild   severe or extreme; anything less
 *     upcoming       issued, and not begun yet: in none of the others
 *     winter, wind, thunderstorm, tornado, flood, tropical, fog, heat, fire     by type, whatever the severity
 *
 * So "no severe weather in Travis" is the target weather.TX.Travis.severe, num_=, [0]. Every county of the state is
 * there, at 0 on a quiet day, so its rules always decide. A county is keyed by the name the weather service gives it,
 * with _ for a space or a mark: La_Salle. Beside the states are updated_at (UTC) and is_stale, true when the copy has
 * not been refreshed in time.
 *
 * It starts with nothing and keeps no list of its own: the Refresher asks the weather service, through
 * WeatherAlertsFeed, and the answer lives in your cache. The source only reads it there, and never calls anyone.
 */
abstract class WeatherAlertsSource implements ShelvedSource
{
    public const string NAME = 'weather';

    /** Yours to set: the states you ask about, by postal code, at least one. */
    public const array STATES = [];

    /** Yours to change, in seconds (BREAK_AFTER is a count): see Tuning. An answer is kept in your cache for KEEP_FOR. */
    public const int FRESH_FOR = 600;
    public const int KEEP_FOR = 7200;
    public const int TIMEOUT = 10;
    public const int BREAK_AFTER = 3;
    public const int BREAK_FOR = 600;

    /** The types, each by the words the service's event names use. */
    private const array KINDS = [
        'winter' => '/\b(winter|ice|snow|blizzard|freez\w*|frost|cold|sleet)\b/i',
        'wind' => '/\b(wind|gale|dust)\b/i',
        'thunderstorm' => '/\bthunderstorm\b/i',
        'tornado' => '/\btornado\b/i',
        'flood' => '/\b(flood|surge)\b/i',
        'tropical' => '/\b(hurricane|tropical|typhoon)\b/i',
        'fog' => '/\b(fog|smoke)\b/i',
        'heat' => '/\bheat\b/i',
        'fire' => '/\b(fire|red flag)\b/i',
    ];

    /** @param (Closure(): int)|null $now seconds since the epoch (for tests) */
    final public function __construct(private readonly Shelf $shelf, private readonly ?Closure $now = null)
    {
        if (static::STATES === []) {
            throw new InvalidArgumentException('Name at least one state in ' . static::class . '::STATES.');
        }
        array_map(WeatherAlertsFeed::checkState(...), static::STATES);
    }

    public function getName(): string
    {
        return self::NAME;
    }

    public function keys(): array
    {
        return static::STATES;
    }

    public function tuning(): Tuning
    {
        return new Tuning(static::FRESH_FOR, static::KEEP_FOR, static::TIMEOUT, static::BREAK_AFTER, static::BREAK_FOR);
    }

    /** One state, "TX", or several for one tap, "TX,OK", as foreign_key. */
    public function validate(array $criteria): array
    {
        $states = $criteria['foreign_key'] ?? null;
        return is_string($states) && preg_match('/^[A-Z]{2}(,[A-Z]{2})*$/D', $states) === 1 ? [] : ['Ask for a state by its postal code, "TX", or several, "TX,OK", as foreign_key.'];
    }

    public function fetch(array $criteria = []): array
    {
        $oldest = null;
        $stale = false;
        $weather = [];
        foreach (explode(',', (string) ($criteria['foreign_key'] ?? '')) as $state) {
            if (!in_array($state, static::STATES, true)) {
                throw DataSourceException::noRecord(self::NAME, 'this state is not one it is set up for.');
            }
            try {
                $copy = $this->shelf->get(self::NAME, $state, $this->tuning());
            } catch (Throwable $e) {
                throw DataSourceException::fetchFailed(self::NAME, $e);
            }
            if ($copy === null) {
                throw DataSourceException::fetchFailed(self::NAME, new RuntimeException("Nothing is kept for $state yet: has the refresh run?"));
            }
            $oldest = min($oldest ?? $copy['at'], $copy['at']);
            $stale = $stale || $copy['is_stale'];
            $weather[$state] = $this->counted($copy['data']);
        }
        return ['updated_at' => gmdate('Y-m-d H:i:s', $oldest), 'is_stale' => $stale] + $weather;
    }

    public function getCacheKey(array $criteria): string
    {
        return (string) json_encode($criteria['foreign_key'] ?? null);
    }

    /** 0: the state's copy on the Shelf is the cache. */
    public function getCacheTTL(): int
    {
        return 0;
    }

    /**
     * The alerts in effect now, and those to come, counted for the state and for each of its counties.
     *
     * @param array{counties: array<array-key, string>, alerts: list<array<string, mixed>>} $copy what the feed answered
     * @return array<string, mixed>
     */
    private function counted(array $copy): array
    {
        $none = array_fill_keys(['alerts', 'severe', 'mild', 'upcoming', ...array_keys(self::KINDS)], 0);
        $state = $none;
        $counties = array_fill_keys($copy['counties'], $none);
        $now = $this->now !== null ? ($this->now)() : time();
        foreach ($copy['alerts'] as $alert) {
            if ($alert['ends'] !== null && strtotime($alert['ends']) <= $now) {
                continue;
            }
            // One that names no start is in effect: it is never quietly left out.
            $begun = $alert['starts'] === null || strtotime($alert['starts']) <= $now;
            $kinds = array_keys(array_filter(self::KINDS, static fn(string $words): bool => preg_match($words, $alert['event']) === 1));
            $counts = $begun ? ['alerts', in_array($alert['severity'], ['Severe', 'Extreme'], true) ? 'severe' : 'mild', ...$kinds] : ['upcoming'];
            foreach ($counts as $what) {
                $state[$what]++;
                foreach ($alert['counties'] as $code) {
                    $counties[$copy['counties'][$code]][$what]++;
                }
            }
        }
        return $state + $counties;
    }
}
