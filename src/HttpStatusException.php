<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources;

use RuntimeException;

/** A provider that answered, and not with a 200: its status is the code, and what it said is kept for a feed that knows how to read it. */
final class HttpStatusException extends RuntimeException
{
    public function __construct(int $status, public readonly string $body)
    {
        parent::__construct("The provider answered HTTP $status.", $status);
    }
}
