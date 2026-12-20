<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\CarRecalls;

use InvalidArgumentException;
use LogicTapcraft\DataSources\Common\Shelf;
use LogicTapcraft\DataSources\Common\ShelvedSource;
use LogicTapcraft\DataSources\Common\Tuning;
use LogicTapcraft\Exceptions\DataSourceException;
use RuntimeException;
use Throwable;

/**
 * US car recalls, for the cars you name, for your rules to read:
 *
 *     recalls.<car>.<what>         recalls.Ford_F_150_2021.do_not_drive
 *
 * Extend it, and name your cars, each by its make, model and year, as NHTSA does:
 *
 *     final class OurRecalls extends CarRecallsSource
 *     {
 *         public const array CARS = ['Ford | F-150 | 2021', 'Honda | Civic | 2024'];
 *     }
 *
 * Each <what> is a count, 0 for none, of the safety recalls on record for that model and year:
 *
 *     all            every one
 *     do_not_drive   of those, the ones that tell owners not to drive until it is repaired
 *     park_outside   of those, the ones that tell owners to park outside, away from buildings: it may catch fire
 *
 * A recall is of a model and year: it never says whether your very car is in it, nor whether it was repaired.
 *
 * So "no do-not-drive recall" is the target recalls.Ford_F_150_2021.do_not_drive, num_=, [0]. Every car you name is
 * there, at 0 when NHTSA has nothing, so its rules always decide; one NHTSA does not know is never at 0, its refresh
 * fails. A car is keyed by its make, model and year, with _ for a space or a mark. Beside them are updated_at (UTC)
 * and is_stale, true when a copy has not been refreshed in time.
 *
 * It starts with nothing and keeps no list of its own: the Refresher asks NHTSA, through CarRecallsFeed, and the
 * answer lives in your cache. The source only reads it there, and never calls anyone.
 */
abstract class CarRecallsSource implements ShelvedSource
{
    public const string NAME = 'recalls';

    /** Yours to set: the cars you ask about, "<make> | <model> | <year>", at least one. */
    public const array CARS = [];

    /** Yours to change, in seconds (BREAK_AFTER is a count): see Tuning. A recall is news of the day, not the minute. */
    public const int FRESH_FOR = 86400;
    public const int KEEP_FOR = 259200;
    public const int TIMEOUT = 10;
    public const int BREAK_AFTER = 3;
    public const int BREAK_FOR = 3600;

    /** @var array<string, string> each car, by its key in a rule's path */
    private readonly array $cars;

    final public function __construct(private readonly Shelf $shelf)
    {
        $cars = [];
        foreach (static::CARS as $car) {
            CarRecallsFeed::checkCar($car);
            $key = self::keyOf($car);
            if (isset($cars[$key])) {
                throw new InvalidArgumentException("Two cars in " . static::class . "::CARS are both $key to a rule.");
            }
            $cars[$key] = $car;
        }
        if ($cars === []) {
            throw new InvalidArgumentException('Name at least one car in ' . static::class . '::CARS.');
        }
        $this->cars = $cars;
    }

    /** A car as a rule's path names it: "Ford | F-150 | 2021" is Ford_F_150_2021. */
    public static function keyOf(string $car): string
    {
        return trim((string) preg_replace('/[^A-Za-z0-9]+/', '_', $car), '_');
    }

    public function getName(): string
    {
        return self::NAME;
    }

    public function keys(): array
    {
        return array_values($this->cars);
    }

    public function tuning(): Tuning
    {
        return new Tuning(static::FRESH_FOR, static::KEEP_FOR, static::TIMEOUT, static::BREAK_AFTER, static::BREAK_FOR);
    }

    /** One car, "Ford_F_150_2021", or several for one tap, with commas between, as foreign_key. */
    public function validate(array $criteria): array
    {
        $asked = $criteria['foreign_key'] ?? null;
        return is_string($asked) && preg_match('/^\w+(,\w+)*$/D', $asked) === 1 ? []
            : ['Ask for a car as a rule names it, "Ford_F_150_2021", or several with commas between, as foreign_key.'];
    }

    public function fetch(array $criteria = []): array
    {
        $oldest = null;
        $stale = false;
        $recalls = [];
        foreach (explode(',', (string) ($criteria['foreign_key'] ?? '')) as $key) {
            if (!isset($this->cars[$key])) {
                throw DataSourceException::noRecord(self::NAME, 'this car is not one it is set up for.');
            }
            try {
                $copy = $this->shelf->get(self::NAME, $this->cars[$key], $this->tuning());
            } catch (Throwable $e) {
                throw DataSourceException::fetchFailed(self::NAME, $e);
            }
            if ($copy === null) {
                throw DataSourceException::fetchFailed(self::NAME, new RuntimeException("Nothing is kept for $key yet: has the refresh run?"));
            }
            $oldest = min($oldest ?? $copy['at'], $copy['at']);
            $stale = $stale || $copy['is_stale'];
            $recalls[$key] = $copy['data'];
        }
        return ['updated_at' => gmdate('Y-m-d H:i:s', $oldest), 'is_stale' => $stale] + $recalls;
    }

    public function getCacheKey(array $criteria): string
    {
        return (string) json_encode($criteria['foreign_key'] ?? null);
    }

    /** 0: the car's copy on the Shelf is the cache. */
    public function getCacheTTL(): int
    {
        return 0;
    }
}
