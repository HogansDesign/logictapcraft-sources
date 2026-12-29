<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\Tests;

use Closure;
use LogicTapcraft\DataSources\Common\Breaker;
use LogicTapcraft\DataSources\MemoryCache;
use LogicTapcraft\Exceptions\DataSourceException;
use LogicTapcraft\Sources\ExchangeRates\ExchangeRatesSource;
use LogicTapcraft\Sources\HttpStatusException;
use LogicTapcraft\Sources\RespiratoryIllness\RespiratoryIllnessSource;
use LogicTapcraft\Sources\RestingHttp;
use LogicTapcraft\Sources\Tests\ExchangeRates\RecordedRates;
use LogicTapcraft\Sources\Tests\RespiratoryIllness\RecordedIllness;
use LogicTapcraft\Testing\DataSource\Support\TestHelpers;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;
use Psr\SimpleCache\CacheInterface;
use RuntimeException;

/** A provider that fails is left alone for a while, so the next to ask fails at once; opt-in, for the sources with no feed. */
final class RestingHttpTest extends TestCase
{
    use TestHelpers;

    private int $now = 1_797_861_600;

    private function breaker(): Breaker
    {
        $clock = fn(): int => $this->now;
        return new Breaker(new MemoryCache($clock), $clock);
    }

    private static function refused(Closure $ask): ?DataSourceException
    {
        $thrown = self::thrown($ask, DataSourceException::class);
        return $thrown instanceof DataSourceException ? $thrown : null;
    }

    #[Test]
    public function aBankThatIsDownIsAskedOnceAMinute(): void
    {
        $bank = new RecordedRates(new RuntimeException('The request failed: timed out'));
        $source = new ExchangeRatesSource(new RestingHttp($this->breaker(), $bank));
        $ask = static fn(string $base): ?DataSourceException => self::refused(static fn() => $source->fetch(['foreign_key' => $base]));

        self::assertSame('The request failed: timed out', $ask('USD')?->getPrevious()?->getMessage());
        $this->now += 59;
        $resting = $ask('EUR');
        self::assertSame('fetch_failed', $resting?->reason, 'whatever is asked of it');
        self::assertSame('www.ecb.europa.eu failed a moment ago, and is left alone for now: it was not asked.', $resting->getPrevious()?->getMessage(), 'the log says why');
        self::assertCount(1, $bank->asked);

        $this->now++;
        $ask('USD');
        self::assertCount(2, $bank->asked, 'the minute over, one more try');
        $ask('USD');
        self::assertCount(2, $bank->asked, 'which failed: another minute');

        $this->now += 60;
        $bank->answer = null;
        self::assertSame('USD', $source->fetch(['foreign_key' => 'USD'])['base']);
        $source->fetch(['foreign_key' => 'EUR']);
        self::assertCount(4, $bank->asked, 'back: nothing rests');
    }

    /** One provider's failure is its own, though two share the Breaker; and how long is the adopter's to set. */
    #[Test]
    public function eachProviderRestsAlone(): void
    {
        $breaker = $this->breaker();
        $bank = new RecordedRates(new RuntimeException('down'));
        $rates = new ExchangeRatesSource(new RestingHttp($breaker, $bank, 10));
        $illness = new RespiratoryIllnessSource(new RestingHttp($breaker, new RecordedIllness()));

        self::refused(static fn() => $rates->fetch(['foreign_key' => 'USD']));
        self::assertSame('Texas', $illness->fetch(['foreign_key' => 'Texas'])['state']);
        $this->now += 10;
        self::refused(static fn() => $rates->fetch(['foreign_key' => 'USD']));
        self::assertCount(2, $bank->asked);
    }

    /** @return iterable<string, array{int, int}> the status, and how often it is asked of two requests */
    public static function statuses(): iterable
    {
        yield 'too many requests' => [429, 1];
        yield 'an error of its own' => [500, 1];
        yield 'unavailable' => [503, 1];
        yield 'a question it refuses' => [400, 2];
        yield 'nothing there' => [404, 2];
    }

    #[Test]
    #[DataProvider('statuses')]
    public function onlyAProviderInTroubleRests(int $status, int $asked): void
    {
        $bank = new RecordedRates(new HttpStatusException($status, ''));
        $http = new RestingHttp($this->breaker(), $bank);
        self::thrown(static fn() => $http->get('https://example.invalid/a', [], 5));
        self::thrown(static fn() => $http->get('https://example.invalid/b', [], 5));

        self::assertCount($asked, $bank->asked);
    }

    #[Test]
    public function aCacheThatFailsNeverTakesTheProviderOut(): void
    {
        $cache = self::createStub(CacheInterface::class);
        foreach (['get', 'set', 'delete'] as $method) {
            $cache->method($method)->willThrowException(new RuntimeException('Connection refused'));
        }
        $bank = new RecordedRates();
        $source = new ExchangeRatesSource(new RestingHttp(new Breaker($cache), $bank));

        self::assertSame('USD', $source->fetch(['foreign_key' => 'USD'])['base']);
        $bank->answer = new RuntimeException('timed out');
        self::assertSame('timed out', self::refused(static fn() => $source->fetch(['foreign_key' => 'USD']))?->getPrevious()?->getMessage(), 'the provider\'s failure is the one said');
    }
}
