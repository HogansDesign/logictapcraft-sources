<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\WeatherAlerts;

use Closure;
use InvalidArgumentException;
use LogicTapcraft\DataSources\Common\Shelf;
use LogicTapcraft\DataSources\Common\ShelvedSourceBase;
use LogicTapcraft\DataSources\TapcraftSourceInterface;
use LogicTapcraft\Exceptions\DataSourceException;

/**
 * US weather alerts, for the states and counties you name, for your rules to read:
 *
 *     weather.<state>.<what>              weather.TX.alerts           every alert in Texas
 *     weather.<state>.<county>.<what>     weather.TX.Travis.severe    the severe ones in Travis County
 *
 * Name your counties, at least one in at least one state, where you make it:
 *
 *     new WeatherAlertsSource($shelf, counties: ['TX' => ['Travis', 'Hays', 'Williamson']])
 *
 * or in a class of your own, which can change its other constants too:
 *
 *     final class OurWeather extends WeatherAlertsSource
 *     {
 *         public const array COUNTIES = ['TX' => ['Travis', 'Hays', 'Williamson']];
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
 * So "no severe weather in Travis" is the target weather.TX.Travis.severe, num_=, [0]. Every county you name is there,
 * at 0 on a quiet day, so its rules always decide; a county you don't name is not, and a rule on it drops out. A state's
 * own counts are the whole state's. A county is named as the weather service names it, an accented letter as its plain one
 * (Doña Ana is Dona_Ana) and _ for a space or a mark:
 * La_Salle; one the service does not list is left out, so a rule on it drops out, named, and never reads as quiet. It
 * knows nothing of which counties border which, or lie between two places: a rule reads the counties it names. Beside
 * the states are updated_at (UTC) and is_stale, true when the copy has not been refreshed in time.
 *
 * It starts with nothing and keeps no list of its own: the Refresher asks the weather service, through
 * WeatherAlertsFeed, and the answer lives in your cache. The source only reads it there, and never calls anyone.
 */
class WeatherAlertsSource extends ShelvedSourceBase implements TapcraftSourceInterface
{
    public const string NAME = 'weather';

    /**
     * The counties you ask about when you name none where you make it, by their state's postal code, at least one county in
     * at least one state: ['TX' => ['Travis', 'Hays']].
     *
     * @var array<string, list<string>>
     */
    public const array COUNTIES = [];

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

    /** @var array<string, list<string>> the counties it asks about, by their state's postal code */
    private readonly array $counties;

    /**
     * @param (Closure(): int)|null $now seconds since the epoch (for tests)
     * @param array<string, list<string>>|null $counties the counties you ask about, written as COUNTIES is; null for COUNTIES itself
     */
    final public function __construct(private readonly Shelf $shelf, private readonly ?Closure $now = null, ?array $counties = null)
    {
        $where = $counties === null ? static::class . '::COUNTIES' : 'the counties given to ' . static::class;
        $named = "Name at least one county in at least one state in $where, such as ['TX' => ['Travis']].";
        $counties ??= static::COUNTIES;
        if ($counties === []) {
            throw new InvalidArgumentException($named);
        }
        foreach ($counties as $state => $ofState) {
            WeatherAlertsFeed::checkState($state);
            if (!is_array($ofState) || $ofState === [] || !array_is_list($ofState)) {
                throw new InvalidArgumentException("$named $state names none.");
            }
            foreach ($ofState as $county) {
                if (!is_string($county) || preg_match('/^[A-Za-z0-9]+(_[A-Za-z0-9]+)*$/D', $county) !== 1) {
                    throw new InvalidArgumentException('Name a county as the weather service names it, _ for a space or a mark, such as "La_Salle": '
                        . json_encode($county, JSON_INVALID_UTF8_SUBSTITUTE) . " in $state is not one.");
                }
            }
        }
        $this->counties = $counties;
    }

    public function shelf(): Shelf
    {
        return $this->shelf;
    }

    public function getName(): string
    {
        return self::NAME;
    }

    public function keys(): array
    {
        return array_keys($this->counties);
    }


    /** One state, "TX", or several for one tap, "TX,OK", as foreign_key. */
    public function validate(array $criteria): array
    {
        $states = $criteria['foreign_key'] ?? null;
        return is_string($states) && preg_match('/^[A-Z]{2}(,[A-Z]{2})*$/D', $states) === 1 ? [] : ['Ask for a state by its postal code, "TX", or several, "TX,OK", as foreign_key.'];
    }

    public function fetch(array $criteria = []): array
    {
        $parts = [];
        foreach (explode(',', (string) ($criteria['foreign_key'] ?? '')) as $state) {
            if (!isset($this->counties[$state])) {
                throw DataSourceException::noRecord(self::NAME, 'this state is not one it is set up for.');
            }
            $parts[$state] = [$state];
        }
        return $this->fromShelf($this->shelf, $parts, fn(array $copies, string $state): array => $this->counted($copies[0], $this->counties[$state]));
    }



    /**
     * The alerts in effect now, and those to come, counted for the whole state and for each county named that the service
     * lists.
     *
     * @param array{counties: array<array-key, string>, alerts: list<array<string, mixed>>} $copy what the feed answered
     * @param list<string> $named the state's counties it asks about
     * @return array<string, mixed>
     */
    private function counted(array $copy, array $named): array
    {
        $none = array_fill_keys(['alerts', 'severe', 'mild', 'upcoming', ...array_keys(self::KINDS)], 0);
        $state = $none;
        $counties = array_fill_keys(array_values(array_intersect($copy['counties'], $named)), $none);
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
                    if (isset($counties[$copy['counties'][$code]])) {
                        $counties[$copy['counties'][$code]][$what]++;
                    }
                }
            }
        }
        return $state + $counties;
    }

    /** Who publishes it, as an author picks one. */
    public function provider(): string
    {
        return 'NWS';
    }

    /** Its worked rules and their cases: fixtures/weather-alerts/. */
    public function workedRules(): string
    {
        return __DIR__ . '/../../fixtures/weather-alerts';
    }

    /** Every state it is set up for. */
    public function sampleKey(): string
    {
        return implode(',', array_keys($this->counties));
    }

    /** Nothing beside the answer: its worked rules read the counties they name, in the answer itself. */
    public function sample(array $answer): array
    {
        return [];
    }
}
