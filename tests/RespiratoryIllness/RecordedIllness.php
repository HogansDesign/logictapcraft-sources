<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\Tests\RespiratoryIllness;

use LogicTapcraft\Sources\HttpGet;
use RuntimeException;

/** The CDC as it answered on 2026-12-21 for Texas, for Florida (which did not report) and for a place it does not know, or as a test says. */
final class RecordedIllness implements HttpGet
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
        return $this->answer ?? self::file(match (true) {
            str_contains($url, '%27Texas%27') => 'texas',
            str_contains($url, '%27Florida%27') => 'florida',
            default => 'nowhere',
        });
    }

    public static function file(string $name): string
    {
        return (string) file_get_contents(__DIR__ . "/recorded/$name.json");
    }
}
