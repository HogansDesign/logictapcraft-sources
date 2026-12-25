<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources;

use LogicTapcraft\DataSources\Common\Breaker;
use LogicTapcraft\DataSources\Common\Tuning;
use RuntimeException;
use Throwable;

/**
 * An HttpGet that leaves a provider alone for a while once it fails, for a source with no feed, which asks as someone waits:
 *
 *     new ExchangeRatesSource(new RestingHttp(new Breaker($cache)))
 *
 * While the provider is down, it is tried once in each $seconds: whoever asks as that try is out waits too, and everyone after
 * fails at once. The rest is kept in the cache the Breaker was given, by the provider's host, so every server that shares the
 * cache shares it. A provider is down when no answer comes, or it answers 429 or 5xx; any other status is an answer to that
 * question alone, and rests nothing. A cache that fails rests nothing either: the provider is asked.
 */
final class RestingHttp implements HttpGet
{
    /** What the Breaker counts under, beside the host. */
    private const string NAME = 'http';

    private readonly Tuning $tuning;

    /** @param int $seconds how long a provider is left alone after one failure, 1 or more */
    public function __construct(private readonly Breaker $breaker, private readonly HttpGet $http = new Http(), int $seconds = 60)
    {
        // Of these the Breaker reads the last two alone: open after one failure, for so long.
        $this->tuning = new Tuning(freshFor: 1, keepFor: 1, timeout: 1, breakAfter: 1, breakFor: $seconds);
    }

    public function get(string $url, array $headers, int $timeout): string
    {
        $host = (string) parse_url($url, PHP_URL_HOST);
        if ($this->tried(fn(): bool => $this->breaker->isOpen(self::NAME, $host)) === true) {
            throw new RuntimeException("$host failed a moment ago, and is left alone for now: it was not asked.");
        }
        try {
            $body = $this->http->get($url, $headers, $timeout);
        } catch (RuntimeException $e) {
            if (!$e instanceof HttpStatusException || $e->getCode() === 429 || $e->getCode() >= 500) {
                $this->tried(fn() => $this->breaker->failed(self::NAME, $host, $this->tuning));
            }
            throw $e;
        }
        $this->tried(fn() => $this->breaker->succeeded(self::NAME, $host));
        return $body;
    }

    /** What the Breaker says, or null when its cache fails: a cache that is down never takes a provider out. */
    private function tried(callable $ask): mixed
    {
        try {
            return $ask();
        } catch (Throwable) {
            return null;
        }
    }
}
