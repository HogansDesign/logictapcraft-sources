<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\Tests\RespiratoryIllness;

use LogicTapcraft\DataSources\TapcraftSourceInterface;
use LogicTapcraft\Sources\RespiratoryIllness\RespiratoryIllnessSource;
use LogicTapcraft\Sources\Tests\Contracts\TapcraftSourceContractTestCase;

/** The respiratory illness as a Tapcraft Source, on its recorded answer: worked rules, sample key and sample, held to its contract. */
final class RespiratoryIllnessTapcraftSourceTest extends TapcraftSourceContractTestCase
{
    protected function tapcraftSource(): TapcraftSourceInterface
    {
        return new RespiratoryIllnessSource(new RecordedIllness());
    }
}
