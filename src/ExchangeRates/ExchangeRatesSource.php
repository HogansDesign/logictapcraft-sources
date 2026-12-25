<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\ExchangeRates;

use Closure;
use LogicTapcraft\DataSources\TapcraftSourceInterface;
use LogicTapcraft\Exceptions\DataSourceException;
use LogicTapcraft\Sources\Http;
use LogicTapcraft\Sources\HttpGet;
use RuntimeException;

/**
 * The day's exchange rates from the European Central Bank, for your rules and your screens to read:
 *
 *     rates.<currency>        rates.MXN      what one of your currency is worth in Mexican pesos
 *
 * Ask for the currency you price in, and the answer is its worth in every other the ECB lists:
 *
 *     $rates = $dataSources->load('rates', ['foreign_key' => 'USD']);
 *     // ['date' => '2026-12-21', 'base' => 'USD', 'EUR' => 0.93396843, …, 'MXN' => 19.977491, …]
 *
 * This one class is the whole integration: the request, what the ECB answered made into JSON, and how long that is kept.
 * No timer and no feed. The first to ask each day waits for the ECB; your DataSourceService keeps the answer in the cache
 * you gave it, and everyone after reads that until the day (UTC) is over. A failure is never kept: the next to ask tries again,
 * unless you give it a RestingHttp.
 */
class ExchangeRatesSource implements TapcraftSourceInterface
{
    public const string NAME = 'rates';

    /** What one euro is worth in each currency, one small XML file, replaced about 16:00 CET each working day. No key. */
    private const string DAILY = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml';

    /** Yours to change: the seconds the day's first caller may wait for the ECB. */
    public const int TIMEOUT = 5;

    /** @param (Closure(): int)|null $now seconds since the epoch (for tests) */
    public function __construct(private readonly HttpGet $http = new Http(), private readonly ?Closure $now = null)
    {
    }

    public function getName(): string
    {
        return self::NAME;
    }

    /** The currency you price in, by its three letters, as foreign_key. */
    public function validate(array $criteria): array
    {
        $base = $criteria['foreign_key'] ?? null;
        return is_string($base) && preg_match('/^[A-Z]{3}$/D', $base) === 1 ? []
            : ['Ask for the currency you price in by its three letters, "USD", as foreign_key.'];
    }

    public function fetch(array $criteria = []): array
    {
        try {
            $xml = $this->http->get(self::DAILY, ['Accept: text/xml'], static::TIMEOUT);
        } catch (RuntimeException $e) {
            throw DataSourceException::fetchFailed(self::NAME, $e);
        }
        [$date, $perEuro] = self::read($xml);
        $base = $criteria['foreign_key'] ?? null;
        if (!is_string($base) || !isset($perEuro[$base])) {
            throw DataSourceException::noRecord(self::NAME, 'the European Central Bank lists no such currency.');
        }
        $worth = [];
        foreach (array_diff_key($perEuro, [$base => true]) as $currency => $rate) {
            $worth[$currency] = self::rounded($rate / $perEuro[$base]);
        }
        return ['date' => $date, 'base' => $base] + $worth;
    }

    /** The currency asked for: one answer a day for everyone who prices in it. */
    public function getCacheKey(array $criteria): string
    {
        return (string) json_encode($criteria['foreign_key'] ?? null);
    }

    /** Until the day (UTC) is over. */
    public function getCacheTTL(): int
    {
        return 86400 - ($this->now !== null ? ($this->now)() : time()) % 86400;
    }

    /**
     * The rates' own day, and what one euro is worth in each currency, the euro among them. All of the file or none: a rate
     * that can't be read, or a file cut off before its end, refuses it, so a currency is never quietly left out.
     *
     * @return array{0: string, 1: array<string, float>}
     */
    private static function read(string $xml): array
    {
        $whole = preg_match('~</(?:\w+:)?Envelope>\s*$~D', $xml);
        $dated = preg_match('/<Cube\s+time=[\'"](\d{4}-\d{2}-\d{2})[\'"]/', $xml, $day);
        $read = preg_match_all('/<Cube\s+currency=[\'"]([A-Z]{3})[\'"]\s+rate=[\'"](\d+(?:\.\d+)?)[\'"]/', $xml, $found);
        $perEuro = ['EUR' => 1.0] + array_map(floatval(...), array_combine($found[1], $found[2]));
        if ($whole !== 1 || $dated !== 1 || $read === 0 || $read !== substr_count($xml, 'currency=') || count($perEuro) !== $read + 1 || min($perEuro) <= 0.0) {
            throw DataSourceException::invalidDataFormat(self::NAME, 'the European Central Bank\'s file is not the list of rates it was.');
        }
        return [$day[1], $perEuro];
    }

    /** Eight significant digits: more than the ECB gives, and a small rate keeps as many as a large one. */
    private static function rounded(float $rate): float
    {
        return round($rate, 7 - (int) floor(log10($rate)));
    }

    /** Who publishes it, as an author picks one. */
    public function provider(): string
    {
        return 'ECB';
    }

    /** Its worked rules and their cases: examples/exchange-rates/rules/. */
    public function workedRules(): string
    {
        return __DIR__ . '/../../examples/exchange-rates/rules';
    }

    /** A price in US dollars. */
    public function sampleKey(): string
    {
        return 'USD';
    }

    /** Nothing beside the answer: its worked rules read the rates themselves. */
    public function sample(array $answer): array
    {
        return [];
    }
}
