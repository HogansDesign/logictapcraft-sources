<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

/*
 * How much flu, COVID-19 and RSV there is in a state, as your rules read it: php live.php [state]
 * It asks the CDC once. Nothing is kept: the cache here lasts one run.
 */

use LogicTapcraft\Exceptions\DataSourceException;
use LogicTapcraft\Services\DataSourceService;
use LogicTapcraft\Sources\RespiratoryIllness\RespiratoryIllnessSource;
use Psr\Log\NullLogger;

foreach ([__DIR__ . '/../../../../autoload.php', __DIR__ . '/../../vendor/autoload.php'] as $autoload) {
    if (is_file($autoload)) {
        require_once $autoload;
        break;
    }
}

$dataSources = (new DataSourceService(new NullLogger()))->register(new RespiratoryIllnessSource());
try {
    echo json_encode(['illness' => $dataSources->load('illness', ['foreign_key' => $argv[1] ?? 'Texas'])], JSON_PRETTY_PRINT), "\n";
} catch (DataSourceException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
