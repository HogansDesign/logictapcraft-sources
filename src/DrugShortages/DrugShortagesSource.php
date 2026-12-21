<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\DrugShortages;

use LogicTapcraft\Sources\PathKey;
use InvalidArgumentException;
use LogicTapcraft\DataSources\Common\Shelf;
use LogicTapcraft\DataSources\Common\ShelvedSourceBase;
use LogicTapcraft\DataSources\TapcraftSourceInterface;
use LogicTapcraft\Exceptions\DataSourceException;

/**
 * US drug shortages, for the medicines you name, for your rules to read:
 *
 *     shortages.<medicine>.<what>         shortages.Lorazepam_Injection.current
 *
 * Extend it, and name your medicines, each with its form, as the FDA's list does:
 *
 *     final class OurShortages extends DrugShortagesSource
 *     {
 *         public const array MEDICINES = ['Lorazepam | Injection', 'Amoxicillin | Capsule'];
 *     }
 *
 * Each <what> is a count, 0 for none, of the packages (one maker's, one size) the FDA lists:
 *
 *     current        in a shortage now
 *     in_supply      of those, the ones their maker still has, in full or limited supply
 *     resolved       of a shortage that has ended
 *     discontinued   that their maker is giving up
 *
 * So "not in shortage" is the target shortages.Lorazepam_Injection.current, num_=, [0]. Every medicine you name is
 * there, at 0 when the FDA lists nothing, so its rules always decide; one the FDA does not know is never at 0, its
 * refresh fails. A medicine is keyed by its name and form, with _ for a space or a mark. Beside them are updated_at
 * (UTC) and is_stale, true when a copy has not been refreshed in time.
 *
 * It starts with nothing and keeps no list of its own: the Refresher asks the FDA, through DrugShortagesFeed, and the
 * answer lives in your cache. The source only reads it there, and never calls anyone.
 */
abstract class DrugShortagesSource extends ShelvedSourceBase implements TapcraftSourceInterface
{
    public const string NAME = 'shortages';

    /** Yours to set: the medicines you ask about, "<name> | <form>", at least one. */
    public const array MEDICINES = [];

    /** Yours to change, in seconds (BREAK_AFTER is a count): see Tuning. The FDA's list changes once a day. */
    public const int FRESH_FOR = 86400;
    public const int KEEP_FOR = 259200;
    public const int TIMEOUT = 10;
    public const int BREAK_AFTER = 3;
    public const int BREAK_FOR = 3600;

    /** @var array<string, string> each medicine, by its key in a rule's path */
    private readonly array $medicines;

    final public function __construct(private readonly Shelf $shelf)
    {
        $medicines = [];
        foreach (static::MEDICINES as $medicine) {
            DrugShortagesFeed::checkMedicine($medicine);
            $key = self::keyOf($medicine);
            if (isset($medicines[$key])) {
                throw new InvalidArgumentException("Two medicines in " . static::class . "::MEDICINES are both $key to a rule.");
            }
            $medicines[$key] = $medicine;
        }
        if ($medicines === []) {
            throw new InvalidArgumentException('Name at least one medicine in ' . static::class . '::MEDICINES.');
        }
        $this->medicines = $medicines;
    }

    /** A medicine as a rule's path names it: "Lorazepam | Injection" is Lorazepam_Injection. */
    public static function keyOf(string $medicine): string
    {
        return PathKey::of($medicine);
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
        return array_values($this->medicines);
    }


    /** One medicine, "Lorazepam_Injection", or several for one tap, with commas between, as foreign_key. */
    public function validate(array $criteria): array
    {
        $asked = $criteria['foreign_key'] ?? null;
        return is_string($asked) && preg_match('/^\w+(,\w+)*$/D', $asked) === 1 ? []
            : ['Ask for a medicine as a rule names it, "Lorazepam_Injection", or several with commas between, as foreign_key.'];
    }

    public function fetch(array $criteria = []): array
    {
        $parts = [];
        foreach (explode(',', (string) ($criteria['foreign_key'] ?? '')) as $key) {
            if (!isset($this->medicines[$key])) {
                throw DataSourceException::noRecord(self::NAME, 'this medicine is not one it is set up for.');
            }
            $parts[$key] = [$this->medicines[$key]];
        }
        return $this->fromShelf($this->shelf, $parts, static fn(array $copies): array => $copies[0]);
    }



    /** Who publishes it, as an author picks one. */
    public function provider(): string
    {
        return 'FDA';
    }

    /** Its worked rules and their cases: examples/drug-shortages/rules/. */
    public function workedRules(): string
    {
        return __DIR__ . '/../../examples/drug-shortages/rules';
    }

    /** Every medicine it is set up for. */
    public function sampleKey(): string
    {
        return implode(',', array_keys($this->medicines));
    }

    /** Nothing beside the answer: its worked rules read the medicine they name, in the answer itself. */
    public function sample(array $answer): array
    {
        return [];
    }
}
