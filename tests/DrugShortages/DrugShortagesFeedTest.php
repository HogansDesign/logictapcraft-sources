<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\Tests\DrugShortages;

use InvalidArgumentException;
use LogicTapcraft\Cases\RuleCases;
use LogicTapcraft\Controllers\EvaluationController;
use LogicTapcraft\DataSources\Common\{Breaker, Refresher, Shelf};
use LogicTapcraft\DataSources\MemoryCache;
use LogicTapcraft\DataSources\TapcraftSourceInterface;
use LogicTapcraft\Exceptions\DataSourceException;
use LogicTapcraft\Repositories\RuleSourceInterface;
use LogicTapcraft\Services\DataSourceService;
use LogicTapcraft\Sources\DrugShortages\DrugShortagesFeed;
use LogicTapcraft\Sources\{HttpGet, HttpStatusException};
use LogicTapcraft\Testing\DataSource\Support\TestHelpers;
use PHPUnit\Framework\Attributes\{DataProvider, Test, TestWith};
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/** The feed on answers the FDA gave, and a tap that reads what it left. No test calls the FDA. */
final class DrugShortagesFeedTest extends TestCase
{
    use TestHelpers;

    private const array NONE = ['current' => 0, 'in_supply' => 0, 'resolved' => 0, 'discontinued' => 0];

    #[Test]
    public function aMedicinesPackagesAreCountedByWhatTheListSaysOfThem(): void
    {
        self::assertSame(['current' => 25, 'in_supply' => 12, 'resolved' => 0, 'discontinued' => 0], RecordedShortages::feed()->download('Ketorolac Tromethamine | Injection', 5));
        self::assertSame(['current' => 0, 'in_supply' => 0, 'resolved' => 0, 'discontinued' => 1], RecordedShortages::feed()->download('Ketorolac Tromethamine | Tablet', 5));
    }

    #[Test]
    public function onlyTheMedicineItselfInItsFormIsCounted(): void
    {
        $feed = RecordedShortages::answering(static fn(): string => RecordedShortages::listed(array_map(static fn(string $name): array => ['generic_name' => $name, 'status' => 'Resolved'], [
            'Morphine  Sulfate Injection', 'MORPHINE SULFATE INJECTION, SOLUTION', 'Morphine Sulfate Tablet', 'Morphine Sulfate, Naltrexone Injection', 'Epinephrine, Morphine Sulfate Injection', 'Morphine Sulfate Injectionable',
        ])));

        self::assertSame(2, $feed->download('Morphine Sulfate | Injection', 5)['resolved']);
    }

    /** @return iterable<string, array{?string, int}> */
    public static function availabilities(): iterable
    {
        yield 'available' => ['Available', 1];
        yield 'limited' => ['Limited Availability', 1];
        yield 'limited, with more to come' => ['Limited Availability, Next Delivery and Estimated Recovery: December 2029', 1];
        yield 'unavailable' => ['Unavailable', 0];
        yield 'the FDA\'s own misspelling' => ['Unvailable', 0];
        yield 'only a date' => ['Next Delivery and Estimated Recovery: December 2029', 0];
        yield 'nothing said' => [null, 0];
    }

    #[Test]
    #[DataProvider('availabilities')]
    public function aPackageIsInSupplyOnlyWhenItsMakerSaysSo(?string $availability, int $inSupply): void
    {
        $package = array_filter(['generic_name' => 'Lorazepam Injection', 'status' => 'Current', 'availability' => $availability]);
        $counts = RecordedShortages::answering(static fn(): string => RecordedShortages::listed([$package]))->download('Lorazepam | Injection', 5);

        self::assertSame([1, $inSupply], [$counts['current'], $counts['in_supply']]);
    }

    /** Not on the list: the list is asked whether it still answers, and the directory whether there is such a medicine. */
    #[Test]
    public function aMedicineNotListedIsConfirmedBeforeItIsCalledWellSupplied(): void
    {
        $asked = [];
        $feed = RecordedShortages::answering(static function (string $where, string $question) use (&$asked): string|int {
            $asked[] = [$where, $question];
            return count($asked) === 1 ? 404 : RecordedShortages::listed([['generic_name' => 'Any']], 128);
        });

        self::assertSame(self::NONE, $feed->download('Dextrose Monohydrate 5% | Ophthalmic Solution', 5));
        self::assertSame([
            ['shortages', 'generic_name:"Dextrose Monohydrate 5%"'],
            ['shortages', '_exists_:generic_name AND _exists_:status'],
            ['ndc', 'generic_name:"Dextrose Monohydrate" AND (dosage_form:"Ophthalmic" OR route:"Ophthalmic") AND (dosage_form:"Solution" OR route:"Solution")'],
        ], $asked);
    }

    /** @return iterable<string, array{string, string}> what is asked, and the listed name it nearly is */
    public static function nearlyNamed(): iterable
    {
        yield 'its salt left out' => ['Ketorolac | Injection', 'Ketorolac Tromethamine Injection'];
        yield 'a longer form than the list\'s' => ['Ketorolac Tromethamine | Injection, Solution', 'Ketorolac Tromethamine Injection'];
        yield 'a route the list leaves out' => ['Furosemide | Oral Solution', 'Furosemide Solution'];
        yield 'a route the list adds' => ['Furosemide | Solution', 'FUROSEMIDE  ORAL SOLUTION'];
    }

    /** The list holds it under a nearby name, and the directory knows it: a failure that names the listed one, never no shortage. */
    #[Test]
    #[DataProvider('nearlyNamed')]
    public function aMedicineListedUnderANearbyNameIsAFailureThatNamesIt(string $asked, string $listed): void
    {
        $feed = RecordedShortages::answering(static fn(): string => RecordedShortages::listed([['generic_name' => $listed, 'status' => 'Current']]));

        self::assertSame("The FDA lists \"$listed\", which \"$asked\" may be: name it as the list does.", self::thrown(static fn() => $feed->download($asked, 5))?->getMessage());
    }

    /** @return iterable<string, array{string, string}> what is asked, and what alone is listed */
    public static function anotherMedicine(): iterable
    {
        yield 'a combination, after a comma' => ['Bupivacaine Hydrochloride | Injection', 'Bupivacaine Hydrochloride, Epinephrine Bitartrate Injection'];
        yield 'a combination, by "and"' => ['Insulin Lispro | Injection', 'Insulin Lispro Protamine and Insulin Lispro Injection'];
        yield 'another form' => ['Ketorolac Tromethamine | Injection', 'Ketorolac Tromethamine Tablet'];
        yield 'another form of a longer name' => ['Methylphenidate | Tablet', 'Methylphenidate Hydrochloride System'];
        yield 'a form that only holds the word' => ['Morphine Sulfate | Solution', 'Morphine Sulfate Injection, Solution'];
        yield 'a medicine whose name goes on' => ['Morphine | Injection', 'Morphinelike Injection'];
    }

    #[Test]
    #[DataProvider('anotherMedicine')]
    public function anotherMedicineListedIsNoShortageOfThisOne(string $asked, string $listed): void
    {
        $feed = RecordedShortages::answering(static fn(): string => RecordedShortages::listed([['generic_name' => $listed, 'status' => 'Current']]));

        self::assertSame(self::NONE, $feed->download($asked, 5));
    }

    /** @return iterable<string, array{array<string, string|int>}> what the list says of the medicine, of any name at all, and what the directory says */
    public static function untrusted(): iterable
    {
        $any = RecordedShortages::listed([['generic_name' => 'Any', 'status' => 'Current']]);
        $one = static fn(array $package): array => ['list' => RecordedShortages::listed([$package]), 'any' => $any, 'ndc' => $any];
        yield 'a medicine the directory does not know' => [['list' => 404, 'any' => $any, 'ndc' => 404]];
        yield 'another form alone, and this one unknown' => [['list' => RecordedShortages::listed([['generic_name' => 'Lorazepam Tablet', 'status' => 'Current']]), 'any' => $any, 'ndc' => 404]];
        yield 'a list no longer searched by name' => [['list' => 404, 'any' => 404, 'ndc' => $any]];
        yield 'not JSON' => [['list' => '<html>', 'any' => $any, 'ndc' => $any]];
        yield 'no list' => [['list' => '{"meta": {}}', 'any' => $any, 'ndc' => $any]];
        yield 'fewer than it says there are' => [['list' => RecordedShortages::listed([['generic_name' => 'Lorazepam Injection', 'status' => 'Current']], 2), 'any' => $any, 'ndc' => $any]];
        yield 'more than it answers at once' => [['list' => RecordedShortages::listed(array_fill(0, 1000, ['generic_name' => 'Lorazepam Injection', 'status' => 'Current']), 1001), 'any' => $any, 'ndc' => $any]];
        yield 'a status not known' => [$one(['generic_name' => 'Lorazepam Injection', 'status' => 'Paused'])];
        yield 'no status' => [$one(['generic_name' => 'Lorazepam Injection'])];
        yield 'no name' => [$one(['status' => 'Current'])];
        yield 'too many questions' => [['list' => 429, 'any' => $any, 'ndc' => $any]];
    }

    /** @param array<string, string|int> $says */
    #[Test]
    #[DataProvider('untrusted')]
    public function anAnswerThatCantBeTrustedWholeIsAFailureNeverNoShortage(array $says): void
    {
        $feed = RecordedShortages::answering(static fn(string $where, string $question): string|int => $says[$where === 'ndc' ? 'ndc' : (str_starts_with($question, '_exists_') ? 'any' : 'list')]);

        self::assertInstanceOf(RuntimeException::class, self::thrown(static fn() => $feed->download('Lorazepam | Injection', 5)));
    }

    /** openFDA says "nothing matches" with a 404 of its own; an address that is gone is another. */
    #[Test]
    #[TestWith(['<pre>Cannot GET /drug/shortages.json</pre>'])]
    #[TestWith(['{"error": {"code": "ENDPOINT_RETIRED", "message": "See the new address."}}'])]
    public function anAddressThatIsGoneIsNeverNoShortage(string $says): void
    {
        // The list alone is gone: the directory, at its own address, still knows the medicine.
        $gone = new DrugShortagesFeed(new class ($says) implements HttpGet {
            public function __construct(private readonly string $says)
            {
            }

            public function get(string $url, array $headers, int $timeout): string
            {
                return str_contains($url, '/ndc.json') || str_contains($url, '_exists_') ? RecordedShortages::listed([['generic_name' => 'Any', 'status' => 'Current']])
                    : throw new HttpStatusException(404, $this->says);
            }
        });

        self::assertInstanceOf(HttpStatusException::class, self::thrown(static fn() => $gone->download('Lorazepam | Injection', 5)));
    }

    /** @return iterable<string, array{string}> */
    public static function notMedicines(): iterable
    {
        yield 'no form' => ['Lorazepam'];
        yield 'a key as a rule names it' => ['Lorazepam_Injection'];
        yield 'a quote, and a question of its own' => ['Lorazepam" OR status:"Current | Injection'];
        yield 'another parameter' => ['Lorazepam&limit=1 | Injection'];
        yield 'two forms' => ['Lorazepam | Injection | Tablet'];
        yield 'a line end' => ["Lorazepam | Injection\n"];
    }

    #[Test]
    #[DataProvider('notMedicines')]
    public function onlyAMedicineAndItsFormIsAsked(string $medicine): void
    {
        $asked = 0;
        $feed = RecordedShortages::answering(static function () use (&$asked): int {
            $asked++;
            return 404;
        });

        self::assertInstanceOf(InvalidArgumentException::class, self::thrown(static fn() => $feed->download($medicine, 5)));
        self::assertSame(0, $asked);
    }

    /** The worked rules, on ketorolac as the FDA listed it; with no copy kept, every one drops out. */
    #[Test]
    public function theWorkedRulesDecideOnceTheListIsOnTheShelf(): void
    {
        $cache = new MemoryCache();
        $shelf = new Shelf($cache);
        $source = new RecordedShortages($shelf);
        $data = (new DataSourceService(new NullLogger()))->register($source);

        $before = self::decided($data, $source, 'LTC_FDA_SHORTAGES', 'ORDER');
        self::assertSame([true, 5, ['source_unavailable']], [$before['success'], count($before['engine_error']['dropped'] ?? []),
            array_values(array_unique(array_column($before['engine_error']['dropped'] ?? [], 'reason')))], 'nothing on the shelf: every rule drops out, named');

        (new Refresher($shelf, new Breaker($cache), new NullLogger()))->refresh($source, RecordedShortages::feed());
        self::assertSame([], $source->sample($data->load('shortages', ['foreign_key' => $source->sampleKey()])), 'nothing invented beside the answer');
        $after = self::decided($data, $source, 'LTC_FDA_SHORTAGES', 'ORDER');
        self::assertSame([true, [3]], [$after['success'], array_column($after['warnings'], 'sequence')], 'in shortage, and makers still have it: a warning');
    }

    /** The source's worked rules, as a store would hold them: each rule of the set switched on, with an id. */
    private static function worked(TapcraftSourceInterface $source, string $set): RuleSourceInterface
    {
        return new class (RuleCases::fromFolder($source->workedRules())->rules($set)) implements RuleSourceInterface {
            /** @param list<array<string, mixed>> $rules */
            public function __construct(private readonly array $rules)
            {
            }

            public function tapRules(string $type, string $area): array
            {
                return array_map(static fn(array $rule, int $i): array => ['id' => $i + 1] + $rule, $this->rules, array_keys($this->rules));
            }
        };
    }

    /**
     * What a tap decides on the source's sample: its answer for sampleKey(), and what sample() makes of it;
     * with nothing to read, the sample of nothing.
     *
     * @return array<string, mixed>
     */
    private static function decided(DataSourceService $data, TapcraftSourceInterface $source, string $type, string $area): array
    {
        $criteria = ['foreign_key' => $source->sampleKey()];
        try {
            $sample = $source->sample($data->load($source->getName(), $criteria));
        } catch (DataSourceException) {
            $sample = $source->sample([]);
        }
        return (new EvaluationController(self::worked($source, "$type · $area"), $data, new NullLogger()))
            ->evaluate($type, $area, $sample, [$source->getName() => $criteria]);
    }
}
