<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\RespiratoryIllness;

use Closure;
use LogicTapcraft\DataSources\TapcraftSourceInterface;
use LogicTapcraft\Exceptions\DataSourceException;
use LogicTapcraft\Sources\Http;
use LogicTapcraft\Sources\HttpGet;
use RuntimeException;

/**
 * How much flu, COVID-19 and RSV there is in a US state, from the Centers for Disease Control and Prevention (CDC), for
 * your rules to read:
 *
 *     illness.<virus>.<what>         illness.flu.percent      the share of emergency room visits that are flu
 *
 * Ask for a state by its name, and the same paths answer for it, so one rule works in every state:
 *
 *     $illness = $dataSources->load('illness', ['foreign_key' => 'Texas']);
 *     // ['week_ending' => '2026-12-12', 'state' => 'Texas', 'is_reported' => true,
 *     //  'flu' => ['percent' => 5.0, 'last_week' => 5.2, 'us' => 3.4], 'covid' => […], 'rsv' => […]]
 *
 * A number a state did not report is null, never 0: a rule that reads it drops out, named, and is_reported is false.
 *
 * This one class is the whole integration: the request, what the CDC answered made into JSON, and how long that is kept.
 * No timer and no feed. The first to ask for a state each day waits for the CDC; your DataSourceService keeps the answer in
 * the cache you gave it, and everyone after reads that until the day (UTC) is over. A failure is never kept: the
 * next to ask tries again, unless you give it a RestingHttp.
 */
class RespiratoryIllnessSource implements TapcraftSourceInterface
{
    public const string NAME = 'illness';

    /** The CDC's weekly figures by state, new each Friday, in the public domain. No key. */
    private const string WEEKLY = 'https://data.cdc.gov/resource/vutn-jzwm.json';

    /** Each virus as a rule's path names it, and as the CDC does. */
    private const array VIRUSES = ['flu' => 'Influenza', 'covid' => 'COVID-19', 'rsv' => 'RSV'];

    /** The whole country, as the CDC names it. */
    private const string COUNTRY = 'United States';

    /** Yours to change: the seconds the day's first caller may wait for the CDC. */
    public const int TIMEOUT = 5;

    /** @param (Closure(): int)|null $now seconds since the epoch (for tests) */
    public function __construct(private readonly HttpGet $http = new Http(), private readonly ?Closure $now = null)
    {
    }

    public function getName(): string
    {
        return self::NAME;
    }

    /** A state by its name, as foreign_key. Letters and single spaces only, so nothing else ever reaches the question asked. */
    public function validate(array $criteria): array
    {
        $state = $criteria['foreign_key'] ?? null;
        return is_string($state) && strlen($state) <= 40 && preg_match('/^[A-Z][a-z]+(?: [A-Za-z][a-z]+)*$/D', $state) === 1 ? []
            : ['Ask for a state by its name, "Texas" or "New York", as foreign_key.'];
    }

    public function fetch(array $criteria = []): array
    {
        if ($this->validate($criteria) !== []) {
            throw DataSourceException::noRecord(self::NAME, 'the CDC reports no such state.');
        }
        $state = $criteria['foreign_key'];
        // Three viruses, two places, and a few weeks of each: the newest first.
        $question = http_build_query([
            '$where' => "geography in('$state','" . self::COUNTRY . "')", '$order' => 'week_end DESC', '$limit' => 24,
        ], '', '&', PHP_QUERY_RFC3986);
        try {
            $body = $this->http->get(self::WEEKLY . "?$question", ['Accept: application/json'], static::TIMEOUT);
        } catch (RuntimeException $e) {
            throw DataSourceException::fetchFailed(self::NAME, $e);
        }
        $figures = self::read($body);
        if (!isset($figures[$state])) {
            throw DataSourceException::noRecord(self::NAME, 'the CDC reports no such state.');
        }
        $week = max(array_keys($figures[self::COUNTRY]));
        $before = gmdate('Y-m-d', (int) strtotime("$week 00:00:00 UTC") - 7 * 86400);
        $viruses = [];
        foreach (self::VIRUSES as $virus => $name) {
            $viruses[$virus] = [
                'percent' => $figures[$state][$week][$name] ?? null,
                'last_week' => $figures[$state][$before][$name] ?? null,
                'us' => $figures[self::COUNTRY][$week][$name] ?? null,
            ];
        }
        return ['week_ending' => $week, 'state' => $state, 'is_reported' => !in_array(null, array_column($viruses, 'percent'), true)] + $viruses;
    }

    /** The state asked for: one answer a day for everyone who asks about it. */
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
     * The CDC's rows as place, week and virus. A row that is not one refuses the whole answer; a row with no number is a week
     * that was not reported, and stays null.
     *
     * @return array<string, array<string, array<string, float|null>>>
     */
    private static function read(string $body): array
    {
        $rows = json_decode($body, true);
        $figures = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            [$place, $week, $virus, $percent] = is_array($row)
                ? [$row['geography'] ?? null, $row['week_end'] ?? null, $row['pathogen'] ?? null, $row['percent_visits'] ?? null] : [null, null, null, null];
            if (!is_string($place) || !in_array($virus, self::VIRUSES, true) || !is_string($week) || preg_match('/^\d{4}-\d{2}-\d{2}(?=T|$)/D', $week, $day) !== 1
                || ($percent !== null && (!is_string($percent) || preg_match('/^\d{1,3}(?:\.\d+)?$/D', $percent) !== 1 || (float) $percent > 100.0))) {
                throw self::changed();
            }
            $figures[$place][$day[0]][$virus] = $percent === null ? null : (float) $percent;
        }
        return isset($figures[self::COUNTRY]) ? $figures : throw self::changed();
    }

    private static function changed(): DataSourceException
    {
        return DataSourceException::invalidDataFormat(self::NAME, 'the CDC\'s answer is not the list of weekly figures it was.');
    }

    /** Who publishes it, as an author picks one. */
    public function provider(): string
    {
        return 'CDC';
    }

    /** Its worked rules and their cases: examples/respiratory-illness/rules/. */
    public function workedRules(): string
    {
        return __DIR__ . '/../../examples/respiratory-illness/rules';
    }

    public function sampleKey(): string
    {
        return 'Texas';
    }

    /** Nothing beside the answer: its worked rules read the figures themselves. */
    public function sample(array $answer): array
    {
        return [];
    }
}
