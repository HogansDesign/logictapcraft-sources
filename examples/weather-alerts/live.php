<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

/*
 * The weather alerts now in three Texas counties, as your rules read them: php live.php "YourApp (you@example.com)"
 * For other counties, change the constant below. Nothing is kept.
 */

use LogicTapcraft\DataSources\Common\{Breaker, Refresher, Shelf};
use LogicTapcraft\DataSources\MemoryCache;
use LogicTapcraft\Sources\WeatherAlerts\{WeatherAlertsFeed, WeatherAlertsSource};
use Psr\Log\NullLogger;

foreach ([__DIR__ . '/../../../../autoload.php', __DIR__ . '/../../vendor/autoload.php'] as $autoload) {
    if (is_file($autoload)) {
        require_once $autoload;
        break;
    }
}

final class OurWeather extends WeatherAlertsSource
{
    public const array COUNTIES = ['TX' => ['Travis', 'Hays', 'Williamson']];
}

$application = $argv[1] ?? null;
if ($application === null) {
    fwrite(STDERR, "usage: php live.php \"<your application> (<how to reach you>)\"\n");
    exit(2);
}
$cache = new MemoryCache();
$shelf = new Shelf($cache);
$source = new OurWeather($shelf);
$outcome = (new Refresher($shelf, new Breaker($cache), new NullLogger()))->refresh($source, new WeatherAlertsFeed($application));
if (in_array(Refresher::FAILED, $outcome, true)) {
    fwrite(STDERR, "The weather service could not be read.\n");
    exit(1);
}
echo json_encode(['weather' => $source->fetch(['foreign_key' => array_key_first(OurWeather::COUNTIES)])], JSON_PRETTY_PRINT), "\n";
