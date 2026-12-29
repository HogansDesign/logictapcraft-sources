<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\Tests\Backend;

use LogicTapcraft\Sources\CarRecalls\CarRecallsSource;

/** A class of yours that extends a source, its constants wrong: a copy gone before it is stale. */
class KeptTooShort extends CarRecallsSource
{
    public const int KEEP_FOR = 1;
}
