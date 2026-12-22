<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

/*
 * A price in dollars, as your customer in Mexico sees it at today's rate: php live.php [price] [currency]
 * It asks the European Central Bank once. Nothing is kept: the cache here lasts one run.
 */

use LogicTapcraft\Exceptions\DataSourceException;
use LogicTapcraft\Services\DataSourceService;
use LogicTapcraft\Sources\ExchangeRates\ExchangeRatesSource;
use Psr\Log\NullLogger;

foreach ([__DIR__ . '/../../../../autoload.php', __DIR__ . '/../../vendor/autoload.php'] as $autoload) {
    if (is_file($autoload)) {
        require_once $autoload;
        break;
    }
}

$price = (float) ($argv[1] ?? 1250.00);
$currency = $argv[2] ?? 'MXN';
$dataSources = (new DataSourceService(new NullLogger()))->register(new ExchangeRatesSource());
try {
    $rates = $dataSources->load('rates', ['foreign_key' => 'USD']);
} catch (DataSourceException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
if (!isset($rates[$currency])) {
    fwrite(STDERR, "The European Central Bank lists no $currency.\n");
    exit(1);
}
$places = in_array($currency, ['JPY', 'KRW', 'ISK'], true) ? 0 : 2;   // these have no cents
echo 'USD ', number_format($price, 2), " is $currency ", number_format($price * $rates[$currency], $places), " (1 USD = {$rates[$currency]} $currency, European Central Bank, {$rates['date']})\n";
