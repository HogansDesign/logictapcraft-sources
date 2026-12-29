<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\Tests\DrugShortages;

use InvalidArgumentException;
use LogicTapcraft\DataSources\Common\{Breaker, Feed, Refresher, Shelf, ShelvedSource};
use LogicTapcraft\DataSources\MemoryCache;
use LogicTapcraft\Exceptions\DataSourceException;
use LogicTapcraft\Sources\DrugShortages\DrugShortagesSource;
use LogicTapcraft\Testing\DataSource\ShelvedSourceContractTestCase;
use LogicTapcraft\Testing\DataSource\Support\TestHelpers;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;

/** The medicines an adopter names, as rules read them; their life in the cache; and the data source contract. */
final class DrugShortagesSourceTest extends ShelvedSourceContractTestCase
{
    use TestHelpers;

    private const int NOW = 1_797_440_400;

    #[Test]
    public function eachMedicineIsThereByItsKeyListedOrNot(): void
    {
        $shelf = new Shelf($cache = new MemoryCache());
        $source = new RecordedShortages($shelf);
        (new Refresher($shelf, new Breaker($cache), new NullLogger()))->refresh($source, RecordedShortages::feed());
        $shortages = $source->fetch(['foreign_key' => 'Ketorolac_Tromethamine_Injection,Amoxicillin_Capsule']);

        self::assertSame(['updated_at', 'is_stale', 'Ketorolac_Tromethamine_Injection', 'Amoxicillin_Capsule'], array_keys($shortages));
        self::assertSame(['current' => 25, 'in_supply' => 12, 'resolved' => 0, 'discontinued' => 0], $shortages['Ketorolac_Tromethamine_Injection']);
        self::assertSame(['current' => 0, 'in_supply' => 0, 'resolved' => 0, 'discontinued' => 0], $shortages['Amoxicillin_Capsule']);
    }

    #[Test]
    public function aKeyIsTheMedicineAndItsFormWithAnUnderscoreForAnyMark(): void
    {
        self::assertSame(['Lorazepam_Injection', 'Dextrose_Monohydrate_5_Injection', 'Quinapril_Hydrochlorothiazide_Tablet', 'Methylphenidate_Film_Extended_Release'],
            array_map(RecordedShortages::keyOf(...), ['Lorazepam | Injection', 'Dextrose Monohydrate 5% | Injection', 'Quinapril/Hydrochlorothiazide | Tablet', 'Methylphenidate | Film, Extended Release']));
    }

    /** Two medicines refreshed a day apart: the answer is as old as the older, and stale when either is. */
    #[Test]
    public function aCopyIsFreshForADayAndGoneAtThree(): void
    {
        $now = self::NOW;
        $clock = static function () use (&$now): int {
            return $now;
        };
        $shelf = new Shelf(new MemoryCache($clock), $clock);
        $source = new RecordedShortages($shelf);
        $counts = ['current' => 0, 'in_supply' => 0, 'resolved' => 0, 'discontinued' => 0];
        $shelf->put('shortages', 'Ketorolac Tromethamine | Injection', $counts, $source->tuning());
        $now += 86399;
        $shelf->put('shortages', 'Amoxicillin | Capsule', $counts, $source->tuning());
        $both = ['foreign_key' => 'Amoxicillin_Capsule,Ketorolac_Tromethamine_Injection'];

        self::assertSame([gmdate('Y-m-d H:i:s', self::NOW), false], array_values(array_slice($source->fetch($both), 0, 2)));
        $now++;
        self::assertTrue($source->fetch($both)['is_stale']);
        self::assertFalse($source->fetch(['foreign_key' => 'Amoxicillin_Capsule'])['is_stale']);
        $now = self::NOW + 259200;
        $refused = self::thrown(static fn() => $source->fetch($both), DataSourceException::class);
        self::assertSame('fetch_failed', $refused instanceof DataSourceException ? $refused->reason : null);
    }

    #[Test]
    public function itsConstantsAreTheAdoptersToSet(): void
    {
        $slower = new class (new Shelf(new MemoryCache())) extends DrugShortagesSource {
            public const array MEDICINES = ['Lorazepam | Injection'];
            public const int KEEP_FOR = 604800;
        };

        self::assertSame([['Lorazepam | Injection'], 86400, 604800], [$slower->keys(), $slower->tuning()->freshFor, $slower->tuning()->keepFor]);
    }

    /** A medicine given where it is made is read as one in MEDICINES is, with no class of the adopter's; it goes before the constant. */
    #[Test]
    public function itsMedicinesAreGivenAsValuesToo(): void
    {
        $shelf = new Shelf(new MemoryCache());
        $source = new DrugShortagesSource($shelf, medicines: ['Lorazepam | Injection']);
        $shelf->put('shortages', 'Lorazepam | Injection', ['all' => 7], $source->tuning());

        self::assertSame([['Lorazepam | Injection'], 'Lorazepam_Injection'], [$source->keys(), $source->sampleKey()]);
        self::assertSame(['all' => 7], $source->fetch(['foreign_key' => 'Lorazepam_Injection'])['Lorazepam_Injection']);
        self::assertSame(['Lorazepam | Injection'], (new RecordedShortages($shelf, medicines: ['Lorazepam | Injection']))->keys());
    }

    #[Test]
    public function medicinesGivenWrongAreRefusedAndTheMessageSaysWhere(): void
    {
        $shelf = new Shelf(new MemoryCache());
        $given = 'the medicines given to ' . DrugShortagesSource::class;
        foreach ([[[], "Name at least one medicine in $given."], [[7], 'Name a medicine and its form as the FDA does, such as "Lorazepam | Injection": 7 is not one.'],
            [['Quinapril/Hydrochlorothiazide | Tablet', 'Quinapril Hydrochlorothiazide | Tablet'], "Two medicines in $given are both Quinapril_Hydrochlorothiazide_Tablet to a rule."]] as [$medicines, $message]) {
            self::assertSame($message, self::thrown(static fn() => new DrugShortagesSource($shelf, medicines: $medicines), InvalidArgumentException::class)?->getMessage());
        }
        self::assertSame('Name at least one medicine in ' . DrugShortagesSource::class . '::MEDICINES.', self::thrown(static fn() => new DrugShortagesSource($shelf), InvalidArgumentException::class)?->getMessage());
    }

    #[Test]
    public function aSourceThatNamesNoMedicineNotOneOrTwoAlikeIsRefused(): void
    {
        $shelf = new Shelf(new MemoryCache());
        $make = [
            static fn() => new class ($shelf) extends DrugShortagesSource {
            },
            static fn() => new class ($shelf) extends DrugShortagesSource {
                public const array MEDICINES = ['Lorazepam'];
            },
            static fn() => new class ($shelf) extends DrugShortagesSource {
                public const array MEDICINES = ['Quinapril/Hydrochlorothiazide | Tablet', 'Quinapril Hydrochlorothiazide | Tablet'];
            },
        ];
        foreach ($make as $source) {
            self::assertInstanceOf(InvalidArgumentException::class, self::thrown($source));
        }
    }

    #[Test]
    public function itsShelfIsTheOneItWasGiven(): void
    {
        $shelf = new Shelf(new MemoryCache());
        self::assertSame($shelf, (new DrugShortagesSource($shelf, medicines: ['Lorazepam | Injection']))->shelf());
    }

    protected function shelvedSource(Shelf $shelf): ShelvedSource
    {
        return new RecordedShortages($shelf);
    }

    protected function feed(): Feed
    {
        return RecordedShortages::feed();
    }

    protected function answeredCriteria(): array
    {
        return ['foreign_key' => 'Ketorolac_Tromethamine_Injection'];
    }

    protected function otherAnsweredCriteria(): array
    {
        return ['foreign_key' => 'Amoxicillin_Capsule'];
    }

    protected function noRecordCriteria(): array
    {
        return ['foreign_key' => 'Lorazepam_Injection'];
    }

    protected function refusedCriteria(): array
    {
        return ['foreign_key' => '../Lorazepam'];
    }
}
