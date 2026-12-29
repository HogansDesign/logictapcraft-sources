<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\Tests\WeatherAlerts;

use LogicTapcraft\Sources\HttpGet;
use LogicTapcraft\Sources\WeatherAlerts\WeatherAlertsFeed;
use LogicTapcraft\Sources\WeatherAlerts\WeatherAlertsSource;

/** The source as an adopter writes it, for counties in two states, and its feed on answers the weather service gave. */
final class RecordedWeather extends WeatherAlertsSource
{
    public const array COUNTIES = [
        'TX' => ['Childress', 'Harris', 'Hays', 'La_Salle', 'Travis', 'Williamson'],
        'OK' => ['Cimarron', 'Oklahoma'],
    ];

    /** Texas through a week of December 2026; Oklahoma quiet, two of its counties. */
    public static function feed(): WeatherAlertsFeed
    {
        return new WeatherAlertsFeed('Test', new class implements HttpGet {
            public function get(string $url, array $headers, int $timeout): string
            {
                return match (substr($url, strlen('https://api.weather.gov/'))) {
                    'zones?type=county&area=TX' => (string) file_get_contents(__DIR__ . '/recorded/texas-counties.json'),
                    'alerts/active?area=TX' => (string) file_get_contents(__DIR__ . '/recorded/texas-week.json'),
                    'zones?type=county&area=OK' => '{"features": [{"properties": {"id": "OKC025", "name": "Cimarron"}}, {"properties": {"id": "OKC109", "name": "Oklahoma"}}]}',
                    'alerts/active?area=OK' => (string) file_get_contents(__DIR__ . '/recorded/quiet-day.json'),
                };
            }
        });
    }
}
