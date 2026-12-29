<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\Tests\CarRecalls;

use InvalidArgumentException;
use LogicTapcraft\Cases\RuleCases;
use LogicTapcraft\Controllers\EvaluationController;
use LogicTapcraft\DataSources\Common\{Breaker, Refresher, Shelf};
use LogicTapcraft\DataSources\MemoryCache;
use LogicTapcraft\DataSources\TapcraftSourceInterface;
use LogicTapcraft\Exceptions\DataSourceException;
use LogicTapcraft\Repositories\RuleSourceInterface;
use LogicTapcraft\Services\DataSourceService;
use LogicTapcraft\Sources\HttpStatusException;
use LogicTapcraft\Testing\DataSource\Support\TestHelpers;
use PHPUnit\Framework\Attributes\{DataProvider, Test, TestWith};
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/** The feed on answers NHTSA gave, and a tap that reads what it left. No test calls NHTSA. */
final class CarRecallsFeedTest extends TestCase
{
    use TestHelpers;

    private const array NONE = ['all' => 0, 'do_not_drive' => 0, 'park_outside' => 0];

    #[Test]
    public function aModelsRecallsAreCountedByWhatTheyTellItsOwners(): void
    {
        self::assertSame(['all' => 4, 'do_not_drive' => 1, 'park_outside' => 0], RecordedRecalls::feed()->download('Toyota | bZ4X | 2023', 5));
    }

    /** One campaign is one recall, however often it is answered; an older one that says null tells its owners neither. */
    #[Test]
    public function eachRecallIsCountedOnceAndOnlyForWhatItSays(): void
    {
        $recall = static fn(string $campaign, ?bool $parkIt, ?bool $outside): array => RecordedRecalls::recall('Kia', 'Soul', '2020', ['NHTSACampaignNumber' => $campaign, 'parkIt' => $parkIt, 'parkOutSide' => $outside]);
        $feed = RecordedRecalls::answering(static fn(): string => RecordedRecalls::listed([
            $recall('20V1', true, true), $recall('20V1', true, true), $recall('20V2', false, true), $recall('20V3', null, null),
        ]));

        self::assertSame(['all' => 3, 'do_not_drive' => 1, 'park_outside' => 2], $feed->download('Kia | Soul | 2020', 5));
    }

    /** NHTSA finds none: whether it can still be asked, whether it knows the model, and what it files under longer names. */
    #[Test]
    public function aModelWithNoRecallIsConfirmedBeforeItIsCalledClear(): void
    {
        $asked = [];
        $feed = RecordedRecalls::answering(static function (string $what, array $question) use (&$asked): string|int {
            $asked[] = [$what, ...array_values($question)];
            return match ($what) {
                'directory' => RecordedRecalls::listed([['Make_Name' => 'LAND ROVER', 'Model_Name' => 'Defender']]),
                'names' => RecordedRecalls::listed([['model' => 'DEFENDER'], ['model' => 'DEFENDER 110'], ['model' => 'DEFENDER 110'], ['model' => 'DEFENDERS'], ['model' => 'OLD DEFENDER']]),
                default => $question['model'] === 'F-150' ? RecordedRecalls::listed([RecordedRecalls::recall('Ford', 'F-150', '2021')]) : 400,
            };
        });

        self::assertSame(self::NONE, $feed->download('Land Rover | Defender | 2024', 5));
        self::assertSame([
            ['recalls', 'Land Rover', 'Defender', '2024'],
            ['recalls', 'Ford', 'F-150', '2021'],
            ['directory', 'Land Rover', '2024'],
            ['names', 'Land Rover', '2024', 'r', '1000'],
            ['recalls', 'Land Rover', 'DEFENDER 110', '2024'],
        ], $asked);
    }

    /** The 2025 Camry's recalls are all under "Camry Hybrid": the plain name finds none, and that is never good news. */
    #[Test]
    public function recallsFiledUnderALongerNameAreNamedNeverMissed(): void
    {
        $feed = RecordedRecalls::answering(static fn(string $what, array $question): string|int => match (true) {
            $what === 'directory' => RecordedRecalls::listed([['Make_Name' => 'TOYOTA', 'Model_Name' => 'Camry']]),
            $what === 'names' => RecordedRecalls::listed([['model' => 'CAMRY HYBRID']]),
            $question['model'] === 'Camry' => 400,
            default => RecordedRecalls::listed([RecordedRecalls::recall($question['make'], $question['model'], $question['modelYear'])]),
        });

        self::assertStringContainsString('under "CAMRY HYBRID"', (string) self::thrown(static fn() => $feed->download('Toyota | Camry | 2025', 5))?->getMessage());
    }

    /** @return iterable<string, array{array<string, string|int>}> what NHTSA says of the car, of the one known to have recalls, in its directory, and of names */
    public static function untrusted(): iterable
    {
        $one = static fn(array $changes): array => ['recalls' => RecordedRecalls::listed([RecordedRecalls::recall('Kia', 'Soul', '2020', $changes)])];
        yield 'a model the directory does not know' => [['directory' => RecordedRecalls::listed([['Make_Name' => 'KIA', 'Model_Name' => 'Sorento']])]];
        yield 'a model of another make' => [['directory' => RecordedRecalls::listed([['Make_Name' => 'KIAS TRAILERS', 'Model_Name' => 'Soul']])]];
        yield 'recalls no longer asked for this way' => [['known' => 400]];
        yield 'the directory down' => [['directory' => 503]];
        yield 'the names down' => [['names' => 503]];
        yield 'more names than it answers at once' => [['names' => RecordedRecalls::listed(array_fill(0, 1000, ['model' => 'SOUL']))]];
        yield 'too many questions' => [['recalls' => 429]];
        yield 'not JSON' => [['recalls' => '<html>']];
        yield 'no list' => [['recalls' => '{"Count": 0}']];
        yield 'fewer than it says there are' => [['recalls' => RecordedRecalls::listed([RecordedRecalls::recall('Kia', 'Soul', '2020')], 2)]];
        yield 'a row that is no recall' => [['recalls' => RecordedRecalls::listed(['21V1'])]];
        yield 'another make' => [$one(['Make' => 'HYUNDAI'])];
        yield 'another model' => [$one(['Model' => 'SOUL EV'])];
        yield 'another year' => [$one(['ModelYear' => '2019'])];
        yield 'no number' => [$one(['NHTSACampaignNumber' => null])];
        yield 'a flag in words' => [$one(['parkIt' => 'Yes'])];
        yield 'no flag' => [['recalls' => str_replace('parkOutSide', 'parkOutside', RecordedRecalls::listed([RecordedRecalls::recall('Kia', 'Soul', '2020')]))]];
    }

    /** @param array<string, string|int> $says */
    #[Test]
    #[DataProvider('untrusted')]
    public function anAnswerThatCantBeTrustedWholeIsAFailureNeverNoRecall(array $says): void
    {
        $says += [
            'recalls' => 400,
            'known' => RecordedRecalls::listed([RecordedRecalls::recall('Ford', 'F-150', '2021')]),
            'directory' => RecordedRecalls::listed([['Make_Name' => 'KIA', 'Model_Name' => 'Soul']]),
            'names' => RecordedRecalls::listed([['model' => 'SOUL']]),
        ];
        $feed = RecordedRecalls::answering(static fn(string $what, array $asked): string|int => $says[$what === 'recalls' && $asked['model'] === 'F-150' ? 'known' : $what]);

        self::assertInstanceOf(RuntimeException::class, self::thrown(static fn() => $feed->download('Kia | Soul | 2020', 5)));
    }

    /** NHTSA says "none" with a 400 and an empty list; a 400 that says anything else is a refusal. */
    #[Test]
    #[TestWith(['{"message": "Bad Request"}'])]
    #[TestWith(['<html>Bad Request</html>'])]
    public function aRefusalIsNeverNoRecall(string $says): void
    {
        $feed = RecordedRecalls::answering(static fn(string $what, array $asked): string|int => match (true) {
            $what === 'directory' => RecordedRecalls::listed([['Make_Name' => 'KIA', 'Model_Name' => 'Soul']]),
            $what === 'names' => RecordedRecalls::listed([]),
            $asked['model'] === 'F-150' => RecordedRecalls::listed([RecordedRecalls::recall('Ford', 'F-150', '2021')]),
            default => 400,
        }, $says);

        self::assertInstanceOf(HttpStatusException::class, self::thrown(static fn() => $feed->download('Kia | Soul | 2020', 5)));
    }

    /** @return iterable<string, array{string}> */
    public static function notCars(): iterable
    {
        yield 'no year' => ['Ford | F-150'];
        yield 'a key as a rule names it' => ['Ford_F_150_2021'];
        yield 'a year that is none' => ['Ford | F-150 | 21'];
        yield 'a path of its own' => ['../../ | F-150 | 2021'];
        yield 'another parameter' => ['Ford | F-150?max=1 | 2021'];
        yield 'a line end' => ["Ford | F-150 | 2021\n"];
    }

    #[Test]
    #[DataProvider('notCars')]
    public function onlyAMakeAModelAndAYearIsAsked(string $car): void
    {
        $asked = 0;
        $feed = RecordedRecalls::answering(static function () use (&$asked): int {
            $asked++;
            return 400;
        });

        self::assertInstanceOf(InvalidArgumentException::class, self::thrown(static fn() => $feed->download($car, 5)));
        self::assertSame(0, $asked);
    }

    /** The worked rules, on the Outback as NHTSA answered it; with no copy kept, every one drops out. */
    #[Test]
    public function theWorkedRulesDecideOnceTheRecallsAreOnTheShelf(): void
    {
        $cache = new MemoryCache();
        $shelf = new Shelf($cache);
        $source = new RecordedRecalls($shelf);
        $data = (new DataSourceService(new NullLogger()))->register($source);

        $before = self::decided($data, $source, 'LTC_NHTSA_RECALLS', 'CHECK_OUT');
        self::assertSame([true, 5, ['source_unavailable']], [$before['success'], count($before['engine_error']['dropped'] ?? []),
            array_values(array_unique(array_column($before['engine_error']['dropped'] ?? [], 'reason')))], 'nothing on the shelf: every rule drops out, named');

        (new Refresher($shelf, new Breaker($cache), new NullLogger()))->refresh($source, RecordedRecalls::feed());
        self::assertSame([], $source->sample($data->load('recalls', ['foreign_key' => $source->sampleKey()])), 'nothing invented beside the answer');
        $after = self::decided($data, $source, 'LTC_NHTSA_RECALLS', 'CHECK_OUT');
        self::assertSame([true, null], [$after['success'], $after['conclusion_by']], 'the Outback, as NHTSA answered it: no do-not-drive recall');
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
