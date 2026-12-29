<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\Tests\ExchangeRates;

use LogicTapcraft\Sources\HttpGet;
use RuntimeException;

/** The European Central Bank as it answered on 2026-12-21, or as a test says, counting each time it is asked. */
final class RecordedRates implements HttpGet
{
    /** @var list<array{string, int}> each address asked, and how long it was given */
    public array $asked = [];

    public function __construct(public string|RuntimeException|null $answer = null)
    {
    }

    public function get(string $url, array $headers, int $timeout): string
    {
        $this->asked[] = [$url, $timeout];
        if ($this->answer instanceof RuntimeException) {
            throw $this->answer;
        }
        return $this->answer ?? self::file();
    }

    public static function file(): string
    {
        return (string) file_get_contents(__DIR__ . '/recorded/2026-12-21.xml');
    }
}
