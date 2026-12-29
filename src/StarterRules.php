<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources;

use LogicTapcraft\Cases\RuleCases;
use LogicTapcraft\DataSources\TapcraftSourceInterface;
use LogicTapcraft\Repositories\RuleRepositoryInterface;
use RuntimeException;
use Throwable;

/**
 * Adds a source's starter rules to your rule store, from the package's fixtures (fixtures/<source>/, one folder per rule).
 *
 * They arrive as yours: each type without our LTC_ prefix (LTC_NHTSA_RECALLS becomes NHTSA_RECALLS), so the Rule Editor lets you
 * change them, and switched off, so nothing decides until you say so. It only ever adds: a set that already holds a rule is left
 * exactly as it is, so running it twice changes nothing, and no rule of yours is ever changed or deleted.
 */
final class StarterRules
{
    /** What our own sets start with, and yours do not. */
    private const string OURS = 'LTC_';

    public function __construct(private readonly RuleRepositoryInterface $store)
    {
    }

    /**
     * Seeds the source's sets, each whole or not at all.
     *
     * @return array<string, int> each set ("NHTSA_RECALLS · CHECK_OUT") and how many rules were added: 0 when it already had some
     * @throws RuntimeException when the source's folder is not a whole rules folder; whatever the store throws, its rules added so far taken out again
     */
    public function seed(TapcraftSourceInterface $source, string $updatedBy): array
    {
        $rules = RuleCases::fromFolder($source->workedRules());
        if ($rules->problems() !== []) {
            throw new RuntimeException("{$source->getName()}'s starter rules can't be read: " . implode('; ', $rules->problems()));
        }
        $added = [];
        foreach ($rules->sets() as $set) {
            $mine = array_map(self::yours(...), $rules->rules($set));
            [$type, $area] = [$mine[0]['type'], $mine[0]['area']];
            $added["$type · $area"] = $this->store->highestSequence($type, $area) > 0 ? 0 : $this->add($mine, $updatedBy);
        }
        return $added;
    }

    /** @param list<array<string, mixed>> $rules */
    private function add(array $rules, string $updatedBy): int
    {
        $ids = [];
        try {
            foreach ($rules as $rule) {
                $ids[] = (int) $this->store->save($rule, $updatedBy)['id'];
            }
        } catch (Throwable $e) {
            foreach (array_reverse($ids) as $id) {
                $this->store->delete($id, $updatedBy);
            }
            throw $e;
        }
        return count($ids);
    }

    /**
     * @param array<string, mixed> $rule
     * @return array<string, mixed>
     */
    private static function yours(array $rule): array
    {
        $type = (string) $rule['type'];
        return ['type' => str_starts_with($type, self::OURS) ? substr($type, strlen(self::OURS)) : $type, 'active' => 0] + $rule;
    }
}
