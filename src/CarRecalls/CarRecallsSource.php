<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\CarRecalls;

use LogicTapcraft\Sources\PathKey;
use InvalidArgumentException;
use LogicTapcraft\DataSources\Common\Shelf;
use LogicTapcraft\DataSources\Common\ShelvedSourceBase;
use LogicTapcraft\DataSources\TapcraftSourceInterface;
use LogicTapcraft\Exceptions\DataSourceException;

/**
 * US car recalls, for the cars you name, for your rules to read:
 *
 *     recalls.<car>.<what>         recalls.Ford_F_150_2021.do_not_drive
 *
 * Name your cars, each by its make, model and year, as NHTSA does, where you make it:
 *
 *     new CarRecallsSource($shelf, cars: ['Ford | F-150 | 2021', 'Honda | Civic | 2024'])
 *
 * or in a class of your own, which can change its other constants too:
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
class CarRecallsSource extends ShelvedSourceBase implements TapcraftSourceInterface
{
    public const string NAME = 'recalls';

    /** The cars you ask about when you name none where you make it, "<make> | <model> | <year>", at least one. */
    public const array CARS = [];

    /** Yours to change, in seconds (BREAK_AFTER is a count): see Tuning. A recall is news of the day, not the minute. */
    public const int FRESH_FOR = 86400;
    public const int KEEP_FOR = 259200;
    public const int TIMEOUT = 10;
    public const int BREAK_AFTER = 3;
    public const int BREAK_FOR = 3600;

    /** @var array<string, string> each car, by its key in a rule's path */
    private readonly array $cars;

    /** @param list<string>|null $cars the cars you ask about, written as CARS is; null for CARS itself */
    final public function __construct(private readonly Shelf $shelf, ?array $cars = null)
    {
        $where = $cars === null ? static::class . '::CARS' : 'the cars given to ' . static::class;
        $byKey = [];
        foreach ($cars ?? static::CARS as $car) {
            CarRecallsFeed::checkCar($car);
            $key = self::keyOf($car);
            if (isset($byKey[$key])) {
                throw new InvalidArgumentException("Two cars in $where are both $key to a rule.");
            }
            $byKey[$key] = $car;
        }
        if ($byKey === []) {
            throw new InvalidArgumentException("Name at least one car in $where.");
        }
        $this->cars = $byKey;
    }

    /** A car as a rule's path names it: "Ford | F-150 | 2021" is Ford_F_150_2021. */
    public static function keyOf(string $car): string
    {
        return PathKey::of($car);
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
        return array_values($this->cars);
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
        $parts = [];
        foreach (explode(',', (string) ($criteria['foreign_key'] ?? '')) as $key) {
            if (!isset($this->cars[$key])) {
                throw DataSourceException::noRecord(self::NAME, 'this car is not one it is set up for.');
            }
            $parts[$key] = [$this->cars[$key]];
        }
        return $this->fromShelf($this->shelf, $parts, static fn(array $copies): array => $copies[0]);
    }



    /** Who publishes it, as an author picks one. */
    public function provider(): string
    {
        return 'NHTSA';
    }

    /** Its worked rules and their cases: fixtures/car-recalls/. */
    public function workedRules(): string
    {
        return __DIR__ . '/../../fixtures/car-recalls';
    }

    /** Every car it is set up for. */
    public function sampleKey(): string
    {
        return implode(',', array_keys($this->cars));
    }

    /** Nothing beside the answer: its worked rules read the car they name, in the answer itself. */
    public function sample(array $answer): array
    {
        return [];
    }
}
