<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

/*
 * Two medicines on the FDA's list of shortages now, as your rules read them: php live.php
 * For others, change the constant below. Nothing is kept.
 */

use LogicTapcraft\DataSources\Common\{Breaker, Refresher, Shelf};
use LogicTapcraft\DataSources\MemoryCache;
use LogicTapcraft\Sources\DrugShortages\{DrugShortagesFeed, DrugShortagesSource};
use Psr\Log\NullLogger;

foreach ([__DIR__ . '/../../../../autoload.php', __DIR__ . '/../../vendor/autoload.php'] as $autoload) {
    if (is_file($autoload)) {
        require_once $autoload;
        break;
    }
}

final class OurShortages extends DrugShortagesSource
{
    public const array MEDICINES = ['Lorazepam | Injection', 'Amoxicillin | Capsule'];
}

$cache = new MemoryCache();
$shelf = new Shelf($cache);
$source = new OurShortages($shelf);
$outcome = (new Refresher($shelf, new Breaker($cache), new NullLogger()))->refresh($source, new DrugShortagesFeed());
if (in_array(Refresher::FAILED, $outcome, true)) {
    fwrite(STDERR, "The FDA's list could not be read.\n");
    exit(1);
}
echo json_encode(['shortages' => $source->fetch(['foreign_key' => implode(',', array_map(OurShortages::keyOf(...), OurShortages::MEDICINES))])], JSON_PRETTY_PRINT), "\n";
