<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\Tests\Support;

/** What the next request is answered with, and what it asked. */
final class CannedCurl
{
    /** @var array{int, list<string>} the status, and the body in the parts it arrives in */
    public static array $answer = [0, []];

    /** @var array<int, mixed> the options the request set */
    public static array $options = [];

    /** How many parts were sent before the download ended. */
    public static int $sent = 0;
}
