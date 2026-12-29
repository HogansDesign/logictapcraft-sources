<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\Tests\CarRecalls;

use Closure;
use LogicTapcraft\Sources\HttpGet;
use LogicTapcraft\Sources\HttpStatusException;
use LogicTapcraft\Sources\CarRecalls\CarRecallsFeed;
use LogicTapcraft\Sources\CarRecalls\CarRecallsSource;

/** The source as an adopter writes it, for two cars, and its feed on answers NHTSA gave. */
final class RecordedRecalls extends CarRecallsSource
{
    public const array CARS = ['Toyota | bZ4X | 2023', 'Subaru | Outback | 2024'];

    /** What NHTSA says when it finds none, with a 400: of a car it knows, and of one it doesn't. */
    public const string NONE = '{"Count":0,"Message":"Results returned successfully","results":[]}';

    /** The bZ4X on 2026-12-19; the Outback with no recall, known to the directory, and none under its longer name. */
    public static function feed(): CarRecallsFeed
    {
        return self::answering(static fn(string $what, array $asked): string|int => match (true) {
            $what === 'directory' => self::listed([['Make_Name' => 'SUBARU', 'Model_Name' => 'Outback']]),
            $what === 'names' => self::listed([['model' => 'OUTBACK'], ['model' => 'OUTBACK WILDERNESS']]),
            $asked['model'] === 'bZ4X' => (string) file_get_contents(__DIR__ . '/recorded/bz4x.json'),
            $asked['model'] === 'F-150' => self::listed([self::recall('Ford', 'F-150', '2021')]),
            default => 400,
        });
    }

    /**
     * A feed whose provider is $answer: given 'recalls', 'names' or 'directory' and what was asked, a body, or a status
     * that comes with NHTSA's empty list.
     *
     * @param Closure(string, array<string, string>): (string|int) $answer
     */
    public static function answering(Closure $answer, string $none = self::NONE): CarRecallsFeed
    {
        return new CarRecallsFeed(new class ($answer, $none) implements HttpGet {
            public function __construct(private readonly Closure $answer, private readonly string $none)
            {
            }

            public function get(string $url, array $headers, int $timeout): string
            {
                if (preg_match('#^https://vpic\.nhtsa\.dot\.gov/api/vehicles/GetModelsForMakeYear/make/([^/]+)/modelyear/(\d{4})\?format=json$#D', $url, $m) === 1) {
                    $said = ($this->answer)('directory', ['make' => rawurldecode($m[1]), 'modelYear' => $m[2]]);
                } else {
                    preg_match('#^https://api\.nhtsa\.gov/(recalls/recallsByVehicle|products/vehicle/models)\?(.+)$#D', $url, $m);
                    parse_str($m[2], $asked);
                    $said = ($this->answer)($m[1] === 'recalls/recallsByVehicle' ? 'recalls' : 'names', $asked);
                }
                return is_string($said) ? $said : throw new HttpStatusException($said, $this->none);
            }
        });
    }

    /**
     * @param array<string, mixed> $changes
     * @return array<string, mixed>
     */
    public static function recall(string $make, string $model, string $year, array $changes = []): array
    {
        return $changes + ['NHTSACampaignNumber' => '21V000000', 'parkIt' => false, 'parkOutSide' => false, 'Make' => strtoupper($make), 'Model' => strtoupper($model), 'ModelYear' => $year];
    }

    /** @param list<mixed> $rows */
    public static function listed(array $rows, ?int $count = null): string
    {
        return (string) json_encode(['Count' => $count ?? count($rows), 'results' => $rows]);
    }
}
