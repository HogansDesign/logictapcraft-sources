<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

/*
 * Two cars' recalls on record now, as your rules read them: php live.php
 * For others, change the constant below. Nothing is kept.
 */

use LogicTapcraft\DataSources\Common\{Breaker, Refresher, Shelf};
use LogicTapcraft\DataSources\MemoryCache;
use LogicTapcraft\Sources\CarRecalls\{CarRecallsFeed, CarRecallsSource};
use Psr\Log\NullLogger;

foreach ([__DIR__ . '/../../../../autoload.php', __DIR__ . '/../../vendor/autoload.php'] as $autoload) {
    if (is_file($autoload)) {
        require_once $autoload;
        break;
    }
}

final class OurRecalls extends CarRecallsSource
{
    public const array CARS = ['Ford | F-150 | 2021', 'Honda | Civic | 2024'];
}

$cache = new MemoryCache();
$shelf = new Shelf($cache);
$source = new OurRecalls($shelf);
$outcome = (new Refresher($shelf, new Breaker($cache), new NullLogger()))->refresh($source, new CarRecallsFeed());
if (in_array(Refresher::FAILED, $outcome, true)) {
    fwrite(STDERR, "NHTSA's recalls could not be read.\n");
    exit(1);
}
echo json_encode(['recalls' => $source->fetch(['foreign_key' => implode(',', array_map(OurRecalls::keyOf(...), OurRecalls::CARS))])], JSON_PRETTY_PRINT), "\n";
