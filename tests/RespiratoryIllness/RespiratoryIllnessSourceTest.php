<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\Tests\RespiratoryIllness;

use LogicTapcraft\DataSources\DataSourceInterface;
use LogicTapcraft\DataSources\MemoryCache;
use LogicTapcraft\Exceptions\DataSourceException;
use LogicTapcraft\Services\DataSourceService;
use LogicTapcraft\Sources\RespiratoryIllness\RespiratoryIllnessSource;
use LogicTapcraft\Testing\DataSource\DataSourceContractTestCase;
use LogicTapcraft\Testing\DataSource\Support\TestHelpers;
use PHPUnit\Framework\Attributes\{DataProvider, Test, TestWith};
use Psr\Log\NullLogger;
use RuntimeException;

/** A state's figures as rules read them, asked for once a day; and the data source contract. No test calls the CDC. */
final class RespiratoryIllnessSourceTest extends DataSourceContractTestCase
{
    use TestHelpers;

    /** 2026-12-21 14:00:00 UTC: ten hours of the day are left. */
    private const int NOW = 1_797_861_600;

    #[Test]
    public function aStateIsReadBesideLastWeekAndTheNation(): void
    {
        self::assertSame([
            'week_ending' => '2026-12-12', 'state' => 'Texas', 'is_reported' => true,
            'flu' => ['percent' => 5.0, 'last_week' => 5.2, 'us' => 3.4],
            'covid' => ['percent' => 0.7, 'last_week' => 0.7, 'us' => 1.0],
            'rsv' => ['percent' => 0.5, 'last_week' => 0.5, 'us' => 0.3],
        ], new RespiratoryIllnessSource(new RecordedIllness())->fetch(['foreign_key' => 'Texas']));
    }

    /** Florida's rows are there with no number: blank, never 0, which would read as no flu at all. */
    #[Test]
    public function aStateThatDidNotReportIsNeverReadAsNone(): void
    {
        $florida = new RespiratoryIllnessSource(new RecordedIllness())->fetch(['foreign_key' => 'Florida']);

        self::assertFalse($florida['is_reported']);
        self::assertSame([null, null, null], array_column([$florida['flu'], $florida['covid'], $florida['rsv']], 'percent'));
        self::assertSame(3.4, $florida['flu']['us'], 'the nation is still there');
    }

    /** One virus with no number is enough: is_reported says all three are there, whichever is missing. */
    #[Test]
    #[TestWith(['flu', 'Influenza'])]
    #[TestWith(['covid', 'COVID-19'])]
    #[TestWith(['rsv', 'RSV'])]
    public function aStateMissingOneVirusIsNotReported(string $virus, string $name): void
    {
        $rows = array_map(static fn(array $r): array => $r['geography'] === 'Texas' && $r['pathogen'] === $name && str_starts_with($r['week_end'], '2026-12-12')
            ? array_diff_key($r, ['percent_visits' => 1]) : $r, json_decode(RecordedIllness::file('texas'), true));
        $texas = new RespiratoryIllnessSource(new RecordedIllness((string) json_encode($rows)))->fetch(['foreign_key' => 'Texas']);

        self::assertFalse($texas['is_reported']);
        self::assertSame([$virus => null], array_filter(['flu' => $texas['flu']['percent'], 'covid' => $texas['covid']['percent'], 'rsv' => $texas['rsv']['percent']], is_null(...)),
            'the other two keep their numbers');
    }

    /** A state whose newest week is missing altogether is not read from an older one. */
    #[Test]
    public function anOlderWeekNeverStandsInForTheNewest(): void
    {
        $rows = array_values(array_filter(json_decode(RecordedIllness::file('texas'), true),
            static fn(array $r): bool => $r['geography'] !== 'Texas' || !str_starts_with($r['week_end'], '2026-12-12')));
        $texas = new RespiratoryIllnessSource(new RecordedIllness((string) json_encode($rows)))->fetch(['foreign_key' => 'Texas']);

        self::assertSame(['2026-12-12', false, null, 5.2], [$texas['week_ending'], $texas['is_reported'], $texas['flu']['percent'], $texas['flu']['last_week']]);
    }

    #[Test]
    public function theQuestionNamesTheStateAndTheNationNewestFirst(): void
    {
        $cdc = new RecordedIllness();
        self::thrown(static fn() => new RespiratoryIllnessSource($cdc)->fetch(['foreign_key' => 'New York']), DataSourceException::class);

        [$url, $timeout] = $cdc->asked[0];
        self::assertSame("https://data.cdc.gov/resource/vutn-jzwm.json?\$where=geography in('New York','United States')&\$order=week_end DESC&\$limit=24", rawurldecode($url));
        self::assertSame(RespiratoryIllnessSource::TIMEOUT, $timeout);
    }

    /** @return iterable<string, array{mixed}> */
    public static function notAState(): iterable
    {
        yield 'none' => [null];
        yield 'a list' => [['Texas']];
        yield 'a quote' => ["Texas') or ('1'='1"];
        yield 'two at once' => ['Texas,Ohio'];
        yield 'a line after' => ["Texas\n"];
        yield 'two spaces' => ['New  York'];
        yield 'very long' => ['T' . str_repeat('e', 60)];
    }

    /** The state goes into the question, so nothing but a name ever does, however fetch() is reached. */
    #[Test]
    #[DataProvider('notAState')]
    public function whatIsNotAStatesNameNeverReachesTheCdc(mixed $asked): void
    {
        $cdc = new RecordedIllness();
        $source = new RespiratoryIllnessSource($cdc);

        self::assertCount(1, $source->validate(['foreign_key' => $asked]));
        self::assertInstanceOf(DataSourceException::class, self::thrown(static fn() => $source->fetch(['foreign_key' => $asked]), DataSourceException::class));
        self::assertSame([], $cdc->asked);
    }

    /** The first to ask waits for the CDC; everyone after reads the cache, until the day (UTC) is over. */
    #[Test]
    public function theCdcIsAskedOnceADayForAState(): void
    {
        $now = self::NOW;
        $clock = static function () use (&$now): int {
            return $now;
        };
        $cdc = new RecordedIllness();
        $cache = new MemoryCache($clock);
        $user = static fn(string $state): array => (new DataSourceService(new NullLogger(), $cache))->register(new RespiratoryIllnessSource($cdc, $clock))->load('illness', ['foreign_key' => $state]);

        $first = $user('Texas');
        $now += 10 * 3600 - 1;
        self::assertSame($first, $user('Texas'));
        self::assertCount(1, $cdc->asked, 'the last second of the day still reads the cache');
        $user('Florida');
        self::assertCount(2, $cdc->asked, 'another state is another question');
        $now++;
        $user('Texas');
        self::assertCount(3, $cdc->asked, 'the next day\'s first asks again');
    }

    #[Test]
    public function aCdcThatIsDownIsSaidWithItsCause(): void
    {
        $down = new RuntimeException('The request failed: timed out');
        $refused = self::thrown(static fn() => new RespiratoryIllnessSource(new RecordedIllness($down))->fetch(['foreign_key' => 'Texas']), DataSourceException::class);

        self::assertSame('fetch_failed', $refused instanceof DataSourceException ? $refused->reason : null);
        self::assertSame($down, $refused?->getPrevious());
    }

    /** @return iterable<string, array{string}> */
    public static function notTheFigures(): iterable
    {
        yield 'nothing' => [''];
        yield 'an empty list' => ['[]'];
        yield 'an error in its place' => ['{"code": "query.soql.no-such-column", "error": true}'];
        yield 'the nation missing' => [(string) json_encode([['week_end' => '2026-12-12T00:00:00.000', 'pathogen' => 'RSV', 'geography' => 'Texas', 'percent_visits' => '0.5']])];
        foreach (['a share that is not a number' => ['"5.0"', '"high"'], 'a share over 100' => ['"5.0"', '"500"'], 'a share below 0' => ['"5.0"', '"-5.0"'],
            'a virus not known here' => ['"RSV"', '"Other"'], 'a week that is not a day' => ['2026-12-12T', 'week 50 T'], 'a column renamed' => ['"geography"', '"place"']] as $what => [$from, $to]) {
            yield $what => [str_replace($from, $to, RecordedIllness::file('texas'))];
        }
    }

    #[Test]
    #[DataProvider('notTheFigures')]
    public function anAnswerThatIsNotTheFiguresIsRefusedWhole(string $body): void
    {
        $refused = self::thrown(static fn() => new RespiratoryIllnessSource(new RecordedIllness($body))->fetch(['foreign_key' => 'Texas']), DataSourceException::class);

        self::assertSame('invalid_data_format', $refused instanceof DataSourceException ? $refused->reason : null);
    }

    protected function source(): DataSourceInterface
    {
        return new RespiratoryIllnessSource(new RecordedIllness());
    }

    protected function answeredCriteria(): array
    {
        return ['foreign_key' => 'Texas'];
    }

    protected function otherAnsweredCriteria(): array
    {
        return ['foreign_key' => 'Florida'];
    }

    protected function noRecordCriteria(): array
    {
        return ['foreign_key' => 'Panama'];
    }

    protected function refusedCriteria(): array
    {
        return ['foreign_key' => 'TX'];
    }
}
