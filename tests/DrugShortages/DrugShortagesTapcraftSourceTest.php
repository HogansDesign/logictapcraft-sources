<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\Tests\DrugShortages;

use LogicTapcraft\DataSources\Common\{Breaker, Refresher, Shelf};
use LogicTapcraft\DataSources\MemoryCache;
use LogicTapcraft\DataSources\TapcraftSourceInterface;
use LogicTapcraft\Sources\Tests\Contracts\TapcraftSourceContractTestCase;
use Psr\Log\NullLogger;

/** The drug shortages source as a Tapcraft Source, on its recorded answer: its worked rules, its sample key and its sample, held to its contract. */
final class DrugShortagesTapcraftSourceTest extends TapcraftSourceContractTestCase
{
    protected function tapcraftSource(): TapcraftSourceInterface
    {
        $cache = new MemoryCache();
        $shelf = new Shelf($cache);
        $source = new RecordedShortages($shelf);
        (new Refresher($shelf, new Breaker($cache), new NullLogger()))->refresh($source, RecordedShortages::feed());
        return $source;
    }
}
