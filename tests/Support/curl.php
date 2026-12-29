<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

/**
 * curl as LogicTapcraft\Sources\Http calls it, by its short names, which PHP looks for in Http's own namespace first: answered from
 * CannedCurl, never the network. Once loaded it stands for the whole process: HttpAnswerTest alone loads it, in processes of its own.
 */

namespace LogicTapcraft\Sources;

use CurlHandle;
use LogicTapcraft\Sources\Tests\Support\CannedCurl;

/** @param array<int, mixed> $options */
function curl_setopt_array(CurlHandle $curl, array $options): bool
{
    CannedCurl::$options = $options;
    return true;
}

function curl_exec(CurlHandle $curl): bool
{
    CannedCurl::$sent = 0;
    foreach (CannedCurl::$answer[1] as $part) {
        CannedCurl::$sent++;
        if (CannedCurl::$options[CURLOPT_WRITEFUNCTION]($curl, $part) !== strlen($part)) {
            return false;   // as curl ends a download whose writer took less than it was given
        }
    }
    return true;
}

/** Http asks it for the status alone. */
function curl_getinfo(CurlHandle $curl, int $option): int
{
    return CannedCurl::$answer[0];
}
