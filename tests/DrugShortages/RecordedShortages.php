<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\Tests\DrugShortages;

use Closure;
use LogicTapcraft\Sources\DrugShortages\DrugShortagesFeed;
use LogicTapcraft\Sources\DrugShortages\DrugShortagesSource;
use LogicTapcraft\Sources\HttpGet;
use LogicTapcraft\Sources\HttpStatusException;

/** The source as an adopter writes it, for two medicines, and its feed on answers the FDA gave. */
final class RecordedShortages extends DrugShortagesSource
{
    public const array MEDICINES = ['Ketorolac Tromethamine | Injection', 'Amoxicillin | Capsule'];

    /** Ketorolac on 2026-12-18, in both its forms; amoxicillin not on the list, and known to the directory. */
    public static function feed(): DrugShortagesFeed
    {
        return self::answering(static fn(string $where, string $question): string|int => match (true) {
            $where === 'ndc', str_starts_with($question, '_exists_') => self::listed([['generic_name' => 'Any', 'status' => 'Current']]),
            $question === 'generic_name:"Ketorolac Tromethamine"' => (string) file_get_contents(__DIR__ . '/recorded/ketorolac.json'),
            default => 404,
        });
    }

    /**
     * A feed whose provider is $answer: given 'shortages' or 'ndc' and the question, a body, or 404 for openFDA's "nothing matches".
     *
     * @param Closure(string, string): (string|int) $answer
     */
    public static function answering(Closure $answer): DrugShortagesFeed
    {
        return new DrugShortagesFeed(new class ($answer) implements HttpGet {
            public function __construct(private readonly Closure $answer)
            {
            }

            public function get(string $url, array $headers, int $timeout): string
            {
                preg_match('#^https://api\.fda\.gov/drug/(\w+)\.json\?search=([^&]+)&limit=\d+$#D', $url, $m);
                $said = ($this->answer)($m[1], rawurldecode($m[2]));
                return is_string($said) ? $said : throw new HttpStatusException($said, '{"error": {"code": "NOT_FOUND", "message": "No matches found!"}}');
            }
        });
    }

    /** @param list<array<string, mixed>> $packages */
    public static function listed(array $packages, ?int $total = null): string
    {
        return (string) json_encode(['meta' => ['results' => ['total' => $total ?? count($packages)]], 'results' => $packages]);
    }
}
