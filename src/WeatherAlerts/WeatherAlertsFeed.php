<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\WeatherAlerts;

use LogicTapcraft\Sources\PathKey;
use InvalidArgumentException;
use LogicTapcraft\DataSources\Common\Feed;
use LogicTapcraft\Sources\Http;
use LogicTapcraft\Sources\HttpGet;
use RuntimeException;

/**
 * Where weather alerts come from: the US National Weather Service (https://www.weather.gov/documentation/services-web-api),
 * open data, free for any purpose. It asks each caller to name its application in the User-Agent.
 *
 * Two questions for a state, each time: its active alerts, and its counties. An alert names its counties reliably by code
 * alone (its own words are often a forecast area, "Upper Jefferson"), so the second puts names to the codes. Test,
 * exercise and draft messages are left out, and what was cancelled or replaced.
 */
final class WeatherAlertsFeed implements Feed
{
    private const string ALERTS = 'https://api.weather.gov/alerts/active?area=';
    private const string COUNTIES = 'https://api.weather.gov/zones?type=county&area=';

    /** Each state by its postal code, and the two digits an alert's county codes start with there. */
    private const array STATES = [
        'AL' => '01', 'AK' => '02', 'AZ' => '04', 'AR' => '05', 'CA' => '06', 'CO' => '08', 'CT' => '09', 'DE' => '10', 'DC' => '11',
        'FL' => '12', 'GA' => '13', 'HI' => '15', 'ID' => '16', 'IL' => '17', 'IN' => '18', 'IA' => '19', 'KS' => '20', 'KY' => '21',
        'LA' => '22', 'ME' => '23', 'MD' => '24', 'MA' => '25', 'MI' => '26', 'MN' => '27', 'MS' => '28', 'MO' => '29', 'MT' => '30',
        'NE' => '31', 'NV' => '32', 'NH' => '33', 'NJ' => '34', 'NM' => '35', 'NY' => '36', 'NC' => '37', 'ND' => '38', 'OH' => '39',
        'OK' => '40', 'OR' => '41', 'PA' => '42', 'RI' => '44', 'SC' => '45', 'SD' => '46', 'TN' => '47', 'TX' => '48', 'UT' => '49',
        'VT' => '50', 'VA' => '51', 'WA' => '53', 'WV' => '54', 'WI' => '55', 'WY' => '56',
    ];

    /** @param string $userAgent your application's name, and a way to reach you if you choose: "AcmeDispatch (ops@example.com)" */
    public function __construct(private readonly string $userAgent, private readonly HttpGet $http = new Http())
    {
        if (preg_match('/^[\x21-\x7E](?:[\x20-\x7E]*[\x21-\x7E])?$/D', $userAgent) !== 1) {
            throw new InvalidArgumentException('The National Weather Service needs a User-Agent that names your application, in plain characters on one line.');
        }
    }

    /** Refuses what is not a state's postal code, so only one ever makes an address. */
    public static function checkState(mixed $state): void
    {
        if (!is_string($state) || !isset(self::STATES[$state])) {
            throw new InvalidArgumentException('Name a US state by its postal code, such as "TX": ' . json_encode($state, JSON_INVALID_UTF8_SUBSTITUTE) . ' is not one.');
        }
    }

    /**
     * @return array{counties: array<array-key, string>, alerts: list<array{event: string, severity: string, starts: ?string, ends: ?string, counties: list<array-key>}>}
     *         the counties as a rule's path names them, by code; each alert with the codes of the state's counties it covers
     */
    public function download(string $key, int $timeout): array
    {
        self::checkState($key);
        $counties = $this->counties($key, $this->ask(self::COUNTIES . $key, $timeout));
        return ['counties' => $counties, 'alerts' => self::alerts(self::STATES[$key], $counties, $this->ask(self::ALERTS . $key, $timeout))];
    }

    /**
     * @return list<mixed> the properties of each thing the service lists
     * @throws RuntimeException for an answer that can't be trusted whole
     */
    private function ask(string $url, int $timeout): array
    {
        $answer = json_decode($this->http->get($url, ["User-Agent: $this->userAgent", 'Accept: application/geo+json'], $timeout), true);
        if (!is_array($answer) || !is_array($answer['features'] ?? null)) {
            throw new RuntimeException('The National Weather Service answered no list.');
        }
        // One page of several would read as the whole list, and a county on the next as safe.
        if (isset($answer['pagination']['next'])) {
            throw new RuntimeException('The National Weather Service answered only part of its list.');
        }
        return array_map(static fn(mixed $feature): mixed => $feature['properties'] ?? null, array_values($answer['features']));
    }

    /**
     * @param list<mixed> $zones
     * @return array<array-key, string>
     */
    private function counties(string $state, array $zones): array
    {
        $counties = [];
        foreach ($zones as $zone) {
            $id = $zone['id'] ?? null;
            $name = PathKey::of(is_string($zone['name'] ?? null) ? $zone['name'] : '');
            if (!is_string($id) || preg_match("/^{$state}C\\d{3}$/D", $id) !== 1 || $name === '' || in_array($name, $counties, true)) {
                throw new RuntimeException('The National Weather Service answered a county with no code, or no name of its own.');
            }
            $counties[self::STATES[$state] . substr($id, 3)] = $name;
        }
        if ($counties === []) {
            throw new RuntimeException("The National Weather Service answered no counties for $state.");
        }
        asort($counties, SORT_STRING);
        return $counties;
    }

    /**
     * @param string $digits the two digits the state's county codes start with
     * @param array<array-key, string> $counties
     * @param list<mixed> $messages
     * @return list<array<string, mixed>>
     */
    private static function alerts(string $digits, array $counties, array $messages): array
    {
        $replaced = [];
        foreach ($messages as $message) {
            foreach ($message['references'] ?? [] as $earlier) {
                $replaced[$earlier['identifier'] ?? ''] = true;
            }
        }
        $alerts = [];
        foreach ($messages as $alert) {
            $codes = $alert['geocode']['SAME'] ?? null;
            if (!is_string($alert['status'] ?? null) || !is_string($alert['severity'] ?? null) || !is_string($alert['event'] ?? null) || !is_string($alert['id'] ?? null) || !is_array($codes)) {
                throw new RuntimeException('The National Weather Service answered an alert with no id, event, status, severity or counties.');
            }
            // A time it can't read would count the alert as over, or as never begun, and a county reads 0: never a quiet day.
            foreach (['onset', 'effective', 'ends', 'expires'] as $when) {
                $at = $alert[$when] ?? null;
                if ($at !== null && (!is_string($at) || strtotime($at) === false)) {
                    throw new RuntimeException("The National Weather Service answered an alert whose $when is not a time.");
                }
            }
            if ($alert['status'] !== 'Actual' || ($alert['messageType'] ?? null) === 'Cancel' || isset($replaced[$alert['id']])) {
                continue;
            }
            if ($codes === []) {
                // Which counties it is for can't be told: left out, each would read as a quiet day.
                throw new RuntimeException('The National Weather Service answered an alert that names no county.');
            }
            $here = [];
            foreach ($codes as $code) {
                // Six digits: a part of the county, 0 for all of it, then the county's own five.
                if (!is_string($code) || preg_match('/^\d{6}$/D', $code) !== 1) {
                    throw new RuntimeException('The National Weather Service answered a county code that is not six digits.');
                }
                $county = substr($code, 1);
                if ($county === '00000' || $county === "{$digits}000") {
                    $here += $counties; // the whole country, or the whole state: every county of it
                } elseif (isset($counties[$county])) {
                    $here[$county] = true;
                } elseif (str_starts_with($county, $digits)) {
                    // A county of this state its own list lacks: left out, the alert would read as a quiet day there.
                    throw new RuntimeException("The National Weather Service answered an alert for county code $code, which its list of the state's counties does not hold.");
                }
            }
            $here = array_keys($here);
            if ($here !== []) {
                $alerts[] = ['event' => $alert['event'], 'severity' => $alert['severity'], 'starts' => $alert['onset'] ?? $alert['effective'] ?? null,
                    'ends' => $alert['ends'] ?? $alert['expires'] ?? null, 'counties' => $here];
            }
        }
        return $alerts;
    }
}
