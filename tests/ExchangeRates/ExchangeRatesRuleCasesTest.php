<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\Tests\ExchangeRates;

use LogicTapcraft\Sources\Tests\Contracts\RuleCasesTestCase;

/** The worked rules in fixtures/exchange-rates/ reach their cases in the PHP engine; tests/js/ runs the same in the JS engine. */
final class ExchangeRatesRuleCasesTest extends RuleCasesTestCase
{
    protected function rulesFolder(): string
    {
        return __DIR__ . '/../../fixtures/exchange-rates';
    }
}
