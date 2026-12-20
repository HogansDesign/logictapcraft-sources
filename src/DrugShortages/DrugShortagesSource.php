<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\DrugShortages;

use InvalidArgumentException;
use LogicTapcraft\DataSources\Common\Shelf;
use LogicTapcraft\DataSources\Common\ShelvedSource;
use LogicTapcraft\DataSources\Common\Tuning;
use LogicTapcraft\Exceptions\DataSourceException;
use RuntimeException;
use Throwable;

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
abstract class DrugShortagesSource implements ShelvedSource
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
        return trim((string) preg_replace('/[^A-Za-z0-9]+/', '_', $medicine), '_');
    }

    public function getName(): string
    {
        return self::NAME;
    }

    public function keys(): array
    {
        return array_values($this->medicines);
    }

    public function tuning(): Tuning
    {
        return new Tuning(static::FRESH_FOR, static::KEEP_FOR, static::TIMEOUT, static::BREAK_AFTER, static::BREAK_FOR);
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
        $oldest = null;
        $stale = false;
        $shortages = [];
        foreach (explode(',', (string) ($criteria['foreign_key'] ?? '')) as $key) {
            if (!isset($this->medicines[$key])) {
                throw DataSourceException::noRecord(self::NAME, 'this medicine is not one it is set up for.');
            }
            try {
                $copy = $this->shelf->get(self::NAME, $this->medicines[$key], $this->tuning());
            } catch (Throwable $e) {
                throw DataSourceException::fetchFailed(self::NAME, $e);
            }
            if ($copy === null) {
                throw DataSourceException::fetchFailed(self::NAME, new RuntimeException("Nothing is kept for $key yet: has the refresh run?"));
            }
            $oldest = min($oldest ?? $copy['at'], $copy['at']);
            $stale = $stale || $copy['is_stale'];
            $shortages[$key] = $copy['data'];
        }
        return ['updated_at' => gmdate('Y-m-d H:i:s', $oldest), 'is_stale' => $stale] + $shortages;
    }

    public function getCacheKey(array $criteria): string
    {
        return (string) json_encode($criteria['foreign_key'] ?? null);
    }

    /** 0: the medicine's copy on the Shelf is the cache. */
    public function getCacheTTL(): int
    {
        return 0;
    }
}
