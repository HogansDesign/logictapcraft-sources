<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\Tests;

use LogicTapcraft\Cases\RuleCases;
use LogicTapcraft\DataSources\TapcraftSourceInterface;
use LogicTapcraft\Repositories\JsonFileRuleRepository;
use LogicTapcraft\Repositories\RuleRepositoryInterface;
use LogicTapcraft\Sources\ExchangeRates\ExchangeRatesSource;
use LogicTapcraft\Sources\StarterRules;
use LogicTapcraft\Testing\DataSource\Support\TestHelpers;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** The starter rules, seeded from the fixtures into a rule store of the adopter's: theirs, switched off, added and never changed. */
final class StarterRulesTest extends TestCase
{
    use TestHelpers;

    protected function tearDown(): void
    {
        $this->removeScratch();
    }

    private function store(): JsonFileRuleRepository
    {
        return new JsonFileRuleRepository($this->scratch() . '/rules.json');
    }

    /** @return iterable<string, array{string}> every source's folder of fixtures, so a new source is held to this with no line here */
    public static function folders(): iterable
    {
        foreach (glob(__DIR__ . '/../fixtures/*', GLOB_ONLYDIR) ?: [] as $folder) {
            yield basename($folder) => [$folder];
        }
    }

    private function source(string $folder): TapcraftSourceInterface
    {
        $source = $this->createStub(TapcraftSourceInterface::class);
        $source->method('getName')->willReturn(basename($folder));
        $source->method('workedRules')->willReturn($folder);
        return $source;
    }

    #[Test]
    #[DataProvider('folders')]
    public function everyRuleOfTheFixturesIsAddedAsTheAdoptersOwnAndSwitchedOff(string $folder): void
    {
        $store = $this->store();
        $fixtures = RuleCases::fromFolder($folder);
        self::assertCount(1, $fixtures->sets());
        self::assertStringStartsWith('LTC_', $fixtures->sets()[0]);
        $set = substr($fixtures->sets()[0], strlen('LTC_'));
        $ours = $fixtures->rules($fixtures->sets()[0]);
        self::assertNotSame([], $ours);

        self::assertSame([$set => count($ours)], (new StarterRules($store))->seed($this->source($folder), 'me'));

        $held = $store->all();
        self::assertCount(count($ours), $held);
        foreach ($held as $i => $rule) {
            self::assertSame($set, "{$rule['type']} · {$rule['area']}");
            self::assertSame(0, (int) $rule['active'], 'nothing decides until its adopter says so');
            foreach (['sequence', 'target', 'operator_name', 'criteria', 'on_fail', 'pass', 'fail'] as $field) {
                // The store lists its criteria and paths as the JSON text it keeps.
                $kept = is_array($ours[$i][$field]) && is_string($rule[$field]) ? json_decode($rule[$field], true, 512, JSON_THROW_ON_ERROR) : $rule[$field];
                self::assertSame($ours[$i][$field], $kept, "rule {$rule['sequence']}: $field, as the fixture says it");
            }
        }
    }

    #[Test]
    public function aSetThatHoldsARuleIsLeftExactlyAsItIs(): void
    {
        $store = $this->store();
        $seeder = new StarterRules($store);
        $source = new ExchangeRatesSource();
        $seeder->seed($source, 'me');
        $changed = $store->all()[0];
        $store->save(['fail' => 'In my words.'] + $changed, 'me');
        $before = $store->all();

        self::assertSame(['ECB_RATES · INVOICE' => 0], $seeder->seed($source, 'me'));
        self::assertIdentical($before, $store->all());
    }

    #[Test]
    public function aStoreThatFailsPartWayIsLeftWithNoneOfTheSet(): void
    {
        $store = $this->store();
        $failing = $this->createStub(RuleRepositoryInterface::class);
        $saves = 0;
        $failing->method('highestSequence')->willReturn(0);
        $failing->method('save')->willReturnCallback(static function (array $rule, string $by) use ($store, &$saves): array {
            return ++$saves === 3 ? throw new RuntimeException('the disk is full') : $store->save($rule, $by);
        });
        $failing->method('delete')->willReturnCallback(static fn(int $id, string $by): ?array => $store->delete($id, $by));

        self::assertSame('the disk is full', self::refusal(static fn() => (new StarterRules($failing))->seed(new ExchangeRatesSource(), 'me')));
        self::assertSame(3, $saves);
        self::assertSame([], $store->all());
    }

    #[Test]
    public function aFolderThatIsNotWholeAddsNothing(): void
    {
        $source = $this->source($this->scratch() . '/gone');
        $store = $this->store();

        self::assertStringStartsWith("gone's starter rules can't be read: ", (string) self::refusal(static fn() => (new StarterRules($store))->seed($source, 'me')));
        self::assertSame([], $store->all());
    }
}
