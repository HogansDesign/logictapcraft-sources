<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\Tests;

use LogicTapcraft\Sources\Http;
use LogicTapcraft\Sources\HttpStatusException;
use LogicTapcraft\Sources\Tests\Support\CannedCurl;
use LogicTapcraft\Testing\DataSource\Support\TestHelpers;
use PHPUnit\Framework\Attributes\{DataProvider, RunTestsInSeparateProcesses, Test};
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * What LogicTapcraft\Sources\Http makes of an answer: its status and size rules, held to a curl that answers from here and
 * reaches nothing (Support/curl.php). Each test runs in a process of its own, so that curl stands in for no other test's.
 */
#[RunTestsInSeparateProcesses]
final class HttpAnswerTest extends TestCase
{
    use TestHelpers;

    protected function setUp(): void
    {
        require_once __DIR__ . '/Support/curl.php';
    }

    #[Test]
    public function aTwoHundredIsItsWholeBody(): void
    {
        CannedCurl::$answer = [200, ['{"a":', '1}']];

        self::assertSame('{"a":1}', (new Http(7))->get('https://example.invalid/x', ['Accept: application/json'], 3), 'as large as is taken, and whole');
        self::assertSame([false, 'https', ['Accept: application/json'], 3, 3], array_map(static fn(int $option): mixed => CannedCurl::$options[$option],
            [CURLOPT_FOLLOWLOCATION, CURLOPT_PROTOCOLS_STR, CURLOPT_HTTPHEADER, CURLOPT_CONNECTTIMEOUT, CURLOPT_TIMEOUT]), 'no redirect followed, HTTPS alone, its time limited');
    }

    /** A redirect is not followed, so it is a status like any other. */
    #[Test]
    #[DataProvider('notTwoHundred')]
    public function anyOtherStatusIsThrownWithItsBody(int $status): void
    {
        CannedCurl::$answer = [$status, ['why']];

        $refused = self::thrown(static fn() => (new Http())->get('https://example.invalid/x', [], 1), HttpStatusException::class);
        self::assertInstanceOf(HttpStatusException::class, $refused);
        self::assertSame([$status, 'why'], [$refused->getCode(), $refused->body]);
    }

    /** @return iterable<string, array{int}> */
    public static function notTwoHundred(): iterable
    {
        foreach ([204, 301, 404, 429, 503] as $status) {
            yield (string) $status => [$status];
        }
    }

    /** One byte past the size stops the download there: the rest is never asked for, and what came is never handed over, whatever the status. */
    #[Test]
    public function anAnswerPastTheSizeIsStoppedAndRefused(): void
    {
        foreach ([200, 500] as $status) {
            CannedCurl::$answer = [$status, ['1234', '5678', '9']];

            $refused = self::thrown(static fn() => (new Http(7))->get('https://example.invalid/x', [], 1), RuntimeException::class);
            self::assertSame('The answer is larger than 7 bytes.', $refused?->getMessage());
            self::assertSame(2, CannedCurl::$sent, 'the third part was never sent');
        }
    }
}
