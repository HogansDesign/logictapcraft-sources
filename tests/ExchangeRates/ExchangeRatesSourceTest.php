<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\Tests\ExchangeRates;

use LogicTapcraft\DataSources\DataSourceInterface;
use LogicTapcraft\DataSources\MemoryCache;
use LogicTapcraft\Exceptions\DataSourceException;
use LogicTapcraft\Services\DataSourceService;
use LogicTapcraft\Sources\ExchangeRates\ExchangeRatesSource;
use LogicTapcraft\Testing\DataSource\DataSourceContractTestCase;
use LogicTapcraft\Testing\DataSource\Support\TestHelpers;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use Psr\Log\NullLogger;
use RuntimeException;

/** The day's rates as rules read them, asked for once a day; and the data source contract. No test calls the ECB. */
final class ExchangeRatesSourceTest extends DataSourceContractTestCase
{
    use TestHelpers;

    /** 2026-12-21 14:00:00 UTC: ten hours of the day are left. */
    private const int NOW = 1_797_861_600;

    #[Test]
    public function aPriceInDollarsIsReadInEveryOtherCurrency(): void
    {
        $rates = new ExchangeRatesSource(new RecordedRates())->fetch(['foreign_key' => 'USD']);

        self::assertSame(['date', 'base', 'EUR', 'JPY'], array_slice(array_keys($rates), 0, 4));
        self::assertSame(['2026-12-21', 'USD'], [$rates['date'], $rates['base']]);
        self::assertCount(2 + 29, $rates, 'the euro and the 28 others, never the dollar in itself');
        self::assertSame([19.977491, 0.93396843, 161.62324], [$rates['MXN'], $rates['EUR'], $rates['JPY']], '21.3899, 1 and 173.05 a euro, each over 1.0707');
        self::assertSame(24971.86, round(1250.00 * $rates['MXN'], 2), 'what the customer in Mexico is shown for 1,250.00 dollars');
    }

    #[Test]
    public function aPriceInEurosIsReadAsTheBankGivesIt(): void
    {
        $rates = new ExchangeRatesSource(new RecordedRates())->fetch(['foreign_key' => 'EUR']);

        self::assertSame([1.0707, 21.3899, 173.05], [$rates['USD'], $rates['MXN'], $rates['JPY']]);
        self::assertArrayNotHasKey('EUR', $rates);
    }

    /** A yen or a rupiah is worth very little: its rates keep as many digits as any. */
    #[Test]
    public function aSmallRateKeepsItsDigits(): void
    {
        self::assertSame(0.000050813705, new ExchangeRatesSource(new RecordedRates())->fetch(['foreign_key' => 'IDR'])['EUR']);
    }

    /** The first to ask waits for the bank; everyone after reads the cache, until the day (UTC) is over. */
    #[Test]
    public function theBankIsAskedOnceADayWhoeverAsks(): void
    {
        $now = self::NOW;
        $clock = static function () use (&$now): int {
            return $now;
        };
        $bank = new RecordedRates();
        $cache = new MemoryCache($clock);
        $user = static fn(): array => (new DataSourceService(new NullLogger(), $cache))->register(new ExchangeRatesSource($bank, $clock))->load('rates', ['foreign_key' => 'USD']);

        $first = $user();
        self::assertSame([['https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml', ExchangeRatesSource::TIMEOUT]], $bank->asked);
        $now += 10 * 3600 - 1;
        self::assertSame($first, $user());
        self::assertCount(1, $bank->asked, 'the last second of the day still reads the cache');
        $now++;
        $user();
        self::assertCount(2, $bank->asked, 'the next day\'s first asks again');
    }

    /** A failure is said, with its cause for the log, and never kept: the next to ask tries again. */
    #[Test]
    public function aBankThatIsDownIsAskedAgainByTheNext(): void
    {
        $down = new RuntimeException('The request failed: timed out');
        $bank = new RecordedRates($down);
        $service = (new DataSourceService(new NullLogger(), new MemoryCache()))->register(new ExchangeRatesSource($bank));

        $refused = self::thrown(static fn() => $service->load('rates', ['foreign_key' => 'USD']), DataSourceException::class);
        self::assertSame('fetch_failed', $refused instanceof DataSourceException ? $refused->reason : null);
        self::assertSame($down, $refused?->getPrevious());

        $bank->answer = null;
        self::assertSame('2026-12-21', $service->load('rates', ['foreign_key' => 'USD'])['date']);
    }

    /** @return iterable<string, array{string}> */
    public static function notTheList(): iterable
    {
        yield 'nothing' => [''];
        yield 'a page in its place' => ['<html><body>Maintenance</body></html>'];
        yield 'no day' => [str_replace("time='2026-12-21'", '', RecordedRates::file())];
        yield 'no rates' => ["<Cube time='2026-12-21'></Cube>"];
        yield 'one rate that is not a number' => [str_replace("rate='21.3899'", "rate='N/A'", RecordedRates::file())];
        yield 'one rate of zero' => [str_replace("rate='21.3899'", "rate='0'", RecordedRates::file())];
        yield 'cut off between two rates' => [substr(RecordedRates::file(), 0, (int) strpos(RecordedRates::file(), "<Cube currency='MXN'"))];
        yield 'cut off after the last' => [substr(RecordedRates::file(), 0, (int) strpos(RecordedRates::file(), '</gesmes:Envelope>'))];
        yield 'a currency twice' => [str_replace("currency='MXN'", "currency='CAD'", RecordedRates::file())];
    }

    #[Test]
    #[DataProvider('notTheList')]
    public function aFileThatIsNotTheWholeListIsRefused(string $xml): void
    {
        $refused = self::thrown(static fn() => new ExchangeRatesSource(new RecordedRates($xml))->fetch(['foreign_key' => 'USD']), DataSourceException::class);

        self::assertSame('invalid_data_format', $refused instanceof DataSourceException ? $refused->reason : null);
    }

    #[Test]
    public function howLongToWaitIsTheAdoptersToSet(): void
    {
        $bank = new RecordedRates();
        $patient = new class ($bank) extends ExchangeRatesSource {
            public const int TIMEOUT = 20;
        };
        $patient->fetch(['foreign_key' => 'USD']);

        self::assertSame(20, $bank->asked[0][1]);
    }

    protected function source(): DataSourceInterface
    {
        return new ExchangeRatesSource(new RecordedRates());
    }

    protected function answeredCriteria(): array
    {
        return ['foreign_key' => 'USD'];
    }

    protected function otherAnsweredCriteria(): array
    {
        return ['foreign_key' => 'EUR'];
    }

    /** Panama's balboa: fixed to the dollar, and not on the bank's list. */
    protected function noRecordCriteria(): array
    {
        return ['foreign_key' => 'PAB'];
    }

    protected function refusedCriteria(): array
    {
        return ['foreign_key' => 'usd'];
    }
}
