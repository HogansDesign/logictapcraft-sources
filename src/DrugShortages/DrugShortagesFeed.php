<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\DrugShortages;

use InvalidArgumentException;
use LogicTapcraft\DataSources\Common\Feed;
use LogicTapcraft\Sources\Http;
use LogicTapcraft\Sources\HttpGet;
use LogicTapcraft\Sources\HttpStatusException;
use RuntimeException;

/**
 * Where drug shortages come from: the US Food and Drug Administration's list, through openFDA
 * (https://open.fda.gov/apis/drug/drugshortages/), in the public domain (CC0), updated daily, no key needed.
 *
 * The list holds only medicines with something to say, so one that is not there is either well supplied or misspelled,
 * and those must never read the same. When the list holds none of a medicine, two more questions are asked: that the
 * list can still be searched by name, and that the FDA's product directory knows the medicine in that form.
 */
final class DrugShortagesFeed implements Feed
{
    private const string LIST = 'https://api.fda.gov/drug/shortages.json?search=';
    private const string DIRECTORY = 'https://api.fda.gov/drug/ndc.json?search=';

    /** The most openFDA answers at once. */
    private const int LIMIT = 1000;

    /** What each status the list uses is counted as. */
    private const array STATUSES = ['Current' => 'current', 'Resolved' => 'resolved', 'To Be Discontinued' => 'discontinued'];

    public function __construct(private readonly HttpGet $http = new Http())
    {
    }

    /** Refuses what is not a medicine and its form, so nothing else ever makes a question. */
    public static function checkMedicine(mixed $medicine): void
    {
        if (!is_string($medicine) || preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9 ,;%.\/()-]*[A-Za-z0-9%)])? \| [A-Za-z](?:[A-Za-z ,-]*[A-Za-z])?$/D', $medicine) !== 1) {
            throw new InvalidArgumentException('Name a medicine and its form as the FDA does, such as "Lorazepam | Injection": '
                . json_encode($medicine, JSON_INVALID_UTF8_SUBSTITUTE) . ' is not one.');
        }
    }

    /**
     * @return array{current: int, in_supply: int, resolved: int, discontinued: int} how many of the medicine's packages
     *         the list holds in each state; in_supply is of the current ones
     */
    public function download(string $key, int $timeout): array
    {
        self::checkMedicine($key);
        [$name, $form] = explode(' | ', $key);
        $counts = ['current' => 0, 'in_supply' => 0, 'resolved' => 0, 'discontinued' => 0];
        $found = 0;
        $listed = $this->ask(self::LIST, "generic_name:\"$name\"", self::LIMIT, $timeout);
        foreach ($listed as $package) {
            [$words, $status, $availability] = [$package['generic_name'] ?? null, $package['status'] ?? null, $package['availability'] ?? ''];
            if (!is_string($words) || !is_string($status) || !isset(self::STATUSES[$status]) || !is_string($availability)) {
                throw new RuntimeException('The FDA answered a package with no name, or a status not known here.');
            }
            if (!self::isOf($words, "$name $form")) {
                continue;   // another form of it, or a medicine it is only a part of
            }
            $found++;
            $counts[self::STATUSES[$status]]++;
            if ($status === 'Current' && preg_match('/^(Available|Limited Availability)\b/i', $availability) === 1) {
                $counts['in_supply']++;
            }
        }
        if ($found === 0) {
            self::refuseNearlyNamed(array_column($listed, 'generic_name'), $name, $form);
            $this->confirm($listed === [], $name, $form, $timeout);
        }
        return $counts;
    }

    /** Whether the list's words name this medicine in this form: "Rifampin Injection", or "Rifampin Injection, Solution". */
    private static function isOf(string $words, string $medicine): bool
    {
        $plain = static fn(string $text): string => strtolower(trim((string) preg_replace('/\s+/', ' ', $text)));
        return preg_match('/^' . preg_quote($plain($medicine), '/') . '(?![a-z0-9])/D', $plain($words)) === 1;
    }

    /**
     * None of its own is no good news when the list holds it under a nearby name: its salt left out ("Ketorolac" for "Ketorolac
     * Tromethamine"), or its form written another way ("Injection, Solution" for "Injection"). The name, then words that make no
     * combination of it (a comma, "and"), then the kind of form asked for.
     *
     * @param list<string> $listed
     */
    private static function refuseNearlyNamed(array $listed, string $name, string $form): void
    {
        $plain = static fn(string $text): string => trim((string) preg_replace('/\s+/', ' ', $text));
        $kind = (string) preg_replace('/^.* /', '', explode(',', $form)[0]);   // "Solution" of "Oral Solution"
        foreach ($listed as $words) {
            if (preg_match('/^' . preg_quote($plain($name), '/') . '(?: (?!and )[^ ,;\/]+)*? ' . preg_quote($kind, '/') . '(?![a-z0-9])/i', $plain($words)) === 1) {
                throw new RuntimeException("The FDA lists \"$words\", which \"$name | $form\" may be: name it as the list does.");
            }
        }
    }

    /** None listed is good news only when the list still answers by name and the medicine is one the FDA knows. */
    private function confirm(bool $nothing, string $name, string $form, int $timeout): void
    {
        if ($nothing && $this->ask(self::LIST, '_exists_:generic_name AND _exists_:status', 1, $timeout) === []) {
            throw new RuntimeException('The FDA\'s list of shortages can no longer be searched by name.');
        }
        // The directory keeps a strength ("Dextrose Monohydrate 5%") apart from the name, and "ophthalmic" as a route.
        $question = 'generic_name:"' . trim((string) preg_replace('/\s*\b[\d.]+%/', '', $name)) . '"';
        foreach (preg_split('/[ ,]+/', $form) as $word) {
            $question .= " AND (dosage_form:\"$word\" OR route:\"$word\")";
        }
        if ($this->ask(self::DIRECTORY, $question, 1, $timeout) === []) {
            throw new RuntimeException("The FDA's directory knows no \"$name\" as \"$form\": check both words for word.");
        }
    }

    /**
     * @return list<array<string, mixed>> what matches, [] when the FDA says nothing does
     * @throws RuntimeException for an answer that can't be trusted whole
     */
    private function ask(string $where, string $question, int $limit, int $timeout): array
    {
        try {
            $answer = json_decode($this->http->get($where . rawurlencode($question) . "&limit=$limit", ['Accept: application/json'], $timeout), true);
        } catch (HttpStatusException $e) {
            // "Nothing matches" comes as a 404 in openFDA's own words; any other 404 is an address that is gone.
            $said = json_decode($e->body, true);
            if ($e->getCode() === 404 && is_array($said) && ($said['error']['code'] ?? null) === 'NOT_FOUND') {
                return [];
            }
            throw $e;
        }
        $results = $answer['results'] ?? null;
        $total = $answer['meta']['results']['total'] ?? null;
        if (!is_array($results) || $results === [] || !is_int($total)) {
            throw new RuntimeException('The FDA answered no list.');
        }
        if (count($results) < min($total, $limit) || ($limit === self::LIMIT && $total > $limit)) {
            throw new RuntimeException('The FDA answered only part of its list.');
        }
        return array_values($results);
    }
}
