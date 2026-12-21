<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\CarRecalls;

use InvalidArgumentException;
use LogicTapcraft\DataSources\Common\Feed;
use LogicTapcraft\Sources\Http;
use LogicTapcraft\Sources\HttpGet;
use LogicTapcraft\Sources\HttpStatusException;
use RuntimeException;

/**
 * Where car recalls come from: the US National Highway Traffic Safety Administration
 * (https://www.nhtsa.gov/nhtsa-datasets-and-apis), by make, model and year, no key needed.
 *
 * NHTSA gives a car with no recall and one it has never heard of the same answer, and those must never read the
 * same. So when it finds none, three more questions are asked: that recalls can still be asked for this way, that its
 * directory of cars knows the model, and that no recall is filed under a longer name of it (those of the 2025 Camry
 * are all under "Camry Hybrid").
 */
final class CarRecallsFeed implements Feed
{
    private const string RECALLS = 'https://api.nhtsa.gov/recalls/recallsByVehicle?';
    private const string NAMES = 'https://api.nhtsa.gov/products/vehicle/models?';
    private const string DIRECTORY = 'https://vpic.nhtsa.dot.gov/api/vehicles/GetModelsForMakeYear/make/';

    /** A car whose recalls are on record: none found for it means the question no longer works. */
    private const array KNOWN = ['Ford', 'F-150', '2021'];

    /** The most names asked for at once: more than any make has in a year. */
    private const int LIMIT = 1000;

    public function __construct(private readonly HttpGet $http = new Http())
    {
    }

    /** Refuses what is not a make, a model and a year, so nothing else ever makes a question. */
    public static function checkCar(mixed $car): void
    {
        if (!is_string($car) || preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9 .&-]*[A-Za-z0-9.])? \| [A-Za-z0-9](?:[A-Za-z0-9 .,&()\/+-]*[A-Za-z0-9.)+])? \| (?:19|20)\d\d$/D', $car) !== 1) {
            throw new InvalidArgumentException('Name a car by its make, model and year, such as "Ford | F-150 | 2021": '
                . json_encode($car, JSON_INVALID_UTF8_SUBSTITUTE) . ' is not one.');
        }
    }

    /** @return array{all: int, do_not_drive: int, park_outside: int} how many recalls the model has, and how many of those say each */
    public function download(string $key, int $timeout): array
    {
        self::checkCar($key);
        [$make, $model, $year] = explode(' | ', $key);
        $recalls = $this->recalls($make, $model, $year, $timeout);
        if ($recalls === []) {
            $this->confirm($make, $model, $year, $timeout);
        }
        $saying = static fn(string $flag): int => count(array_filter($recalls, static fn(array $recall): bool => $recall[$flag] === true));
        return ['all' => count($recalls), 'do_not_drive' => $saying('parkIt'), 'park_outside' => $saying('parkOutSide')];
    }

    /** None is good news only when recalls can still be asked for, the model is a real one, and none hides under a longer name. */
    private function confirm(string $make, string $model, string $year, int $timeout): void
    {
        if ($this->recalls(...self::KNOWN, timeout: $timeout) === []) {
            throw new RuntimeException('NHTSA\'s recalls can no longer be asked for by make, model and year.');
        }
        $known = array_filter(
            $this->rows(self::DIRECTORY . rawurlencode($make) . "/modelyear/$year?format=json", $timeout),
            static fn(array $row): bool => self::same($row['Make_Name'] ?? null, $make) && self::same($row['Model_Name'] ?? null, $model)
        );
        if ($known === []) {
            throw new RuntimeException("NHTSA's directory knows no $year \"$make\" \"$model\": check each word for word.");
        }
        $names = $this->rows(self::NAMES . self::query(['make' => $make, 'modelYear' => $year, 'issueType' => 'r', 'max' => (string) self::LIMIT]), $timeout);
        if (count($names) >= self::LIMIT) {
            throw new RuntimeException('NHTSA answered only part of its list of names.');
        }
        $longer = [];
        foreach ($names as $row) {
            $name = $row['model'] ?? null;
            if (is_string($name) && str_starts_with(strtolower($name), strtolower("$model "))) {
                $longer[strtolower($name)] = $name;
            }
        }
        foreach ($longer as $name) {
            if ($this->recalls($make, $name, $year, $timeout) !== []) {
                throw new RuntimeException("NHTSA files recalls of the $year $make $model under \"$name\": name that one.");
            }
        }
    }

    /**
     * @return list<array<string, mixed>> the model's recalls, each once, [] when NHTSA finds none
     * @throws RuntimeException for an answer that can't be trusted whole
     */
    private function recalls(string $make, string $model, string $year, int $timeout): array
    {
        $recalls = [];
        foreach ($this->rows(self::RECALLS . self::query(['make' => $make, 'model' => $model, 'modelYear' => $year]), $timeout, none: 400) as $recall) {
            $campaign = $recall['NHTSACampaignNumber'] ?? null;
            if (!is_string($campaign) || !self::same($recall['Make'] ?? null, $make) || !self::same($recall['Model'] ?? null, $model) || ($recall['ModelYear'] ?? null) !== $year) {
                throw new RuntimeException('NHTSA answered a recall with no number, or of another car.');
            }
            foreach (['parkIt', 'parkOutSide'] as $flag) {
                // null on some older recalls, from before NHTSA marked them.
                if (!array_key_exists($flag, $recall) || !(is_bool($recall[$flag]) || $recall[$flag] === null)) {
                    throw new RuntimeException("NHTSA answered a recall that doesn't say \"$flag\".");
                }
            }
            $recalls[$campaign] = $recall;
        }
        return array_values($recalls);
    }

    /**
     * @param int|null $none the status NHTSA gives an empty list, where it isn't 200
     * @return list<array<string, mixed>>
     */
    private function rows(string $url, int $timeout, ?int $none = null): array
    {
        try {
            $body = $this->http->get($url, ['Accept: application/json'], $timeout);
        } catch (HttpStatusException $e) {
            if ($e->getCode() !== $none || self::read($e->body) !== []) {
                throw $e;
            }
            return [];
        }
        return self::read($body) ?? throw new RuntimeException('NHTSA answered no list, or only part of one.');
    }

    /** @return list<array<string, mixed>>|null the rows of an answer, null when it is not a whole list */
    private static function read(string $body): ?array
    {
        $answer = json_decode($body, true);
        $answer = is_array($answer) ? array_change_key_case($answer) : [];   // "Count" and "Results" in one service, "count" and "results" in another
        $rows = $answer['results'] ?? null;
        return is_array($rows) && array_is_list($rows) && ($answer['count'] ?? null) === count($rows) && array_all($rows, static fn(mixed $row): bool => is_array($row)) ? $rows : null;
    }

    private static function same(mixed $said, string $asked): bool
    {
        return is_string($said) && strcasecmp(trim($said), $asked) === 0;
    }

    /** @param array<string, string> $asked */
    private static function query(array $asked): string
    {
        return http_build_query($asked, encoding_type: PHP_QUERY_RFC3986);
    }
}
