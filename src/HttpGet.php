<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources;

use RuntimeException;

/**
 * An HTTPS GET, as every feed here asks for one: Http is the one that reaches the network. Give a feed your own (your HTTP
 * client behind it, a proxy, a recorded answer in a test) by implementing this.
 */
interface HttpGet
{
    /**
     * @param list<string> $headers
     * @return string the body of a 200
     * @throws HttpStatusException for an answer that is not a 200
     * @throws RuntimeException for anything else
     */
    public function get(string $url, array $headers, int $timeout): string;
}
