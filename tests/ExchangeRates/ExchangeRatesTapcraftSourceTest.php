<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\Tests\ExchangeRates;

use LogicTapcraft\DataSources\TapcraftSourceInterface;
use LogicTapcraft\Sources\ExchangeRates\ExchangeRatesSource;
use LogicTapcraft\Sources\Tests\Contracts\TapcraftSourceContractTestCase;

/** The exchange rates as a Tapcraft Source, on their recorded answer: worked rules, sample key and sample, held to its contract. */
final class ExchangeRatesTapcraftSourceTest extends TapcraftSourceContractTestCase
{
    protected function tapcraftSource(): TapcraftSourceInterface
    {
        return new ExchangeRatesSource(new RecordedRates());
    }
}
