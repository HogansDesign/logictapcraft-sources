<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources;

use RuntimeException;

/** The one file that reaches the network: an HTTPS GET, its time and size limited, no redirect followed. */
class Http implements HttpGet
{
    /** @param int $maxBytes the largest answer taken */
    public function __construct(private readonly int $maxBytes = 20_000_000)
    {
    }

    /**
     * @param list<string> $headers
     * @return string the body of a 200
     * @throws HttpStatusException for an answer that is not a 200
     * @throws RuntimeException for anything else
     */
    public function get(string $url, array $headers, int $timeout): string
    {
        $body = '';
        $tooLarge = false;
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_PROTOCOLS_STR => 'https',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_ENCODING => '',
            CURLOPT_CONNECTTIMEOUT => $timeout,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_WRITEFUNCTION => function ($curl, string $chunk) use (&$body, &$tooLarge): int {
                if (strlen($body) + strlen($chunk) > $this->maxBytes) {
                    $tooLarge = true;
                    return 0;   // anything but the chunk's length stops the download
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        $done = curl_exec($curl);
        if ($tooLarge) {
            throw new RuntimeException("The answer is larger than $this->maxBytes bytes.");
        }
        if ($done === false) {
            throw new RuntimeException('The request failed: ' . curl_error($curl));
        }
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($status !== 200) {
            throw new HttpStatusException($status, $body);
        }
        return $body;
    }
}
