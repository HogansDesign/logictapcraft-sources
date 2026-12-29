<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\Backend;

use Closure;
use InvalidArgumentException;
use LogicTapcraft\Backend\LogService;
use LogicTapcraft\Backend\Stores;
use LogicTapcraft\Config\LogicTapcraftConfig;
use LogicTapcraft\DataSources\Common\Breaker;
use LogicTapcraft\DataSources\Common\Feed;
use LogicTapcraft\DataSources\Common\Shelf;
use LogicTapcraft\DataSources\Common\ShelvedSource;
use LogicTapcraft\DataSources\DataSourceInterface;
use LogicTapcraft\Repositories\RuleRepositoryInterface;
use LogicTapcraft\Sources\CarRecalls\CarRecallsFeed;
use LogicTapcraft\Sources\CarRecalls\CarRecallsSource;
use LogicTapcraft\Sources\DrugShortages\DrugShortagesFeed;
use LogicTapcraft\Sources\DrugShortages\DrugShortagesSource;
use LogicTapcraft\Sources\ExchangeRates\ExchangeRatesSource;
use LogicTapcraft\Sources\KnownExploited\KnownExploitedFeed;
use LogicTapcraft\Sources\KnownExploited\KnownExploitedSource;
use LogicTapcraft\Sources\KnownExploited\StackReviewSource;
use LogicTapcraft\Sources\RespiratoryIllness\RespiratoryIllnessSource;
use LogicTapcraft\Sources\RestingHttp;
use LogicTapcraft\Sources\WeatherAlerts\WeatherAlertsFeed;
use LogicTapcraft\Sources\WeatherAlerts\WeatherAlertsSource;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Psr\SimpleCache\CacheInterface;
use Throwable;

/**
 * The Tapcraft Sources your logictapcraft.config.php names in its `sources`, built, each with its settings:
 *
 *     'sources' => [
 *         'weather' => ['contact' => 'YourApp (you@example.com)', 'counties' => ['TX' => ['Travis', 'Hays']]],
 *         'shortages' => ['medicines' => ['Lorazepam | Injection']],
 *         'recalls' => ['cars' => ['Ford | F-150 | 2021']],
 *         'exploited' => ['products' => ['php' => ['PHP Group | PHP', 'PHP | PHP']]],
 *         'rates' => [],
 *         'illness' => [],
 *     ],
 *
 * One you leave out is off. The cache, the log and the rule store are the config's own. Two settings more:
 *
 *     class    a class of yours that extends the source, for one that changes its constants (FRESH_FOR, KEEP_FOR, …). It may
 *              name the counties, medicines, cars or products itself, and then they may be left out here. For the first four
 *     list     of exploited: the path of your list of what you run; with it, `review` is there too (StackReviewSource)
 *
 * Nothing is defaulted and nothing is repaired: a source there is not, or a setting unknown, missing or of the wrong kind, is refused,
 * naming it. Given a log, that costs the one source alone: the log names it, and the rest are built. Starter code: use it as it is,
 * or copy it and make it yours.
 */
final class TapcraftSources
{
    /** Each source by the name a rule's path starts with, and the settings it takes. */
    public const array SETTINGS = [
        WeatherAlertsSource::NAME => ['contact', 'counties', 'class'],
        DrugShortagesSource::NAME => ['medicines', 'class'],
        CarRecallsSource::NAME => ['cars', 'class'],
        KnownExploitedSource::NAME => ['products', 'list', 'class'],
        ExchangeRatesSource::NAME => [],
        RespiratoryIllnessSource::NAME => [],
    ];

    /**
     * The sources the config names, for your app to register: what backend/index.php.dist hands the front door. In an app of your
     * own: foreach (TapcraftSources::of($stores) as $source) { $dataSources->register($source); }
     *
     * @param CacheInterface|null $yours your own PSR-16 cache, for a config that names none
     * @param LoggerInterface|null $logger told of each source that can't be set up, and the rest are answered; none, and the first is refused
     * @return list<DataSourceInterface> none when the config's sources is false
     * @throws InvalidArgumentException naming what is wrong, when there is no $logger to tell
     */
    public static function of(Stores $stores, ?CacheInterface $yours = null, ?LoggerInterface $logger = null): array
    {
        $sources = $stores->services->config()->sources;
        if ($sources === false || $sources === []) {
            return [];
        }
        [$entries, $wrong] = self::entries($sources, $stores->cache('sources', $yours));
        if ($logger === null && $wrong !== []) {
            throw reset($wrong);
        }
        self::tell($wrong, $logger);
        return array_column($entries, 'source');
    }

    /**
     * What `vendor/bin/logictapcraft-sources` works on, from what your logictapcraft.config.php returns. A source that can't be set up
     * is in `wrong`, by its name, and in the log; the rest are in `sources`.
     *
     * @return array{cache: CacheInterface, logger: LoggerInterface, rules: Closure(): RuleRepositoryInterface, sources: list<array{source: DataSourceInterface, feed?: Feed}>, wrong: array<string, Throwable>}
     * @throws \Throwable naming what is wrong with the config, or what it names that can't be opened
     */
    public static function open(mixed $config): array
    {
        $stores = new Stores(LogicTapcraftConfig::fromArray($config));
        $settings = $stores->services->config();
        $cache = $stores->cache('sources');
        $logger = $stores->services->logger($settings->log === null ? new NullLogger() : LogService::fromConfig($config));
        [$entries, $wrong] = $settings->sources === false ? [[], []] : self::entries($settings->sources, $cache);
        self::tell($wrong, $logger);
        return [
            'cache' => $cache,
            'logger' => $logger,
            'rules' => static function () use ($stores): RuleRepositoryInterface {
                $stores->makeFolders();
                return $stores->services->rules();
            },
            'sources' => $entries,
            'wrong' => $wrong,
        ];
    }

    /** @param array<string, Throwable> $wrong by the source's name */
    private static function tell(array $wrong, ?LoggerInterface $logger): void
    {
        foreach ($wrong as $name => $e) {
            $logger?->error('A Tapcraft Source could not be set up; the rest goes on without it.', ['source' => (string) $name, 'exception' => $e]);
        }
    }

    /**
     * Each source the config names, with the feed that refreshes it when it has one; and those that can't be set up, by name, each
     * with why. One never costs another.
     *
     * @param array<string, array<string, mixed>> $sources the config's sources
     * @return array{list<array{source: DataSourceInterface, feed?: Feed}>, array<string, Throwable>}
     */
    private static function entries(array $sources, CacheInterface $cache): array
    {
        $entries = [];
        $wrong = [];
        foreach ($sources as $name => $settings) {
            try {
                $built = self::checked((string) $name, $settings, $cache);
                foreach ($built as ['source' => $source]) {
                    $source instanceof ShelvedSource && $source->tuning();   // a class of yours whose constants don't fit is refused here, not as it refreshes
                }
                array_push($entries, ...$built);
            } catch (Throwable $e) {   // a class of yours may throw anything
                $wrong[$name] = $e;
            }
        }
        return [$entries, $wrong];
    }

    /**
     * One source the config names, its name and its settings held to SETTINGS first.
     *
     * @param array<string, mixed> $settings
     * @return list<array{source: DataSourceInterface, feed?: Feed}>
     * @throws InvalidArgumentException naming what is wrong
     */
    private static function checked(string $name, array $settings, CacheInterface $cache): array
    {
        $takes = self::SETTINGS[$name] ?? throw new InvalidArgumentException("There is no Tapcraft Source $name, which the config's sources names: there are " . implode(', ', array_keys(self::SETTINGS)));
        $unknown = array_diff(array_keys($settings), $takes);
        if ($unknown !== []) {
            throw new InvalidArgumentException("Unknown setting in the config's sources.$name: " . implode(', ', $unknown) . ($takes === [] ? ' (it takes none)' : ' (it takes ' . implode(', ', $takes) . ')'));
        }
        try {
            return self::one($name, $settings, $cache);
        } catch (InvalidArgumentException $e) {
            throw new InvalidArgumentException("The config's sources.$name: {$e->getMessage()}", previous: $e);
        }
    }

    /**
     * @param array<string, mixed> $settings
     * @return list<array{source: DataSourceInterface, feed?: Feed}>
     */
    private static function one(string $name, array $settings, CacheInterface $cache): array
    {
        $shelf = new Shelf($cache);
        // One with no feed asks its provider as someone waits: a provider that fails is left alone for a minute.
        $resting = static fn(): RestingHttp => new RestingHttp(new Breaker($cache));
        switch ($name) {
            case WeatherAlertsSource::NAME:
                $class = self::yours($settings, WeatherAlertsSource::class);
                return [['source' => new $class($shelf, counties: self::named($settings, 'counties')), 'feed' => new WeatherAlertsFeed(self::text($settings, 'contact'))]];
            case DrugShortagesSource::NAME:
                $class = self::yours($settings, DrugShortagesSource::class);
                return [['source' => new $class($shelf, medicines: self::named($settings, 'medicines')), 'feed' => new DrugShortagesFeed()]];
            case CarRecallsSource::NAME:
                $class = self::yours($settings, CarRecallsSource::class);
                return [['source' => new $class($shelf, cars: self::named($settings, 'cars')), 'feed' => new CarRecallsFeed()]];
            case KnownExploitedSource::NAME:
                $class = self::yours($settings, KnownExploitedSource::class);
                $exploited = new $class($shelf, products: self::named($settings, 'products'));
                $review = array_key_exists('list', $settings) ? [['source' => new StackReviewSource($exploited, self::text($settings, 'list'))]] : [];
                return [['source' => $exploited, 'feed' => new KnownExploitedFeed()], ...$review];
            case ExchangeRatesSource::NAME:
                return [['source' => new ExchangeRatesSource($resting())]];
            default:
                return [['source' => new RespiratoryIllnessSource($resting())]];
        }
    }

    /**
     * What a source asks about, or null when a class of yours names it.
     *
     * @param array<string, mixed> $settings
     * @return array<array-key, mixed>|null
     */
    private static function named(array $settings, string $what): ?array
    {
        if (!array_key_exists($what, $settings)) {
            return array_key_exists('class', $settings) ? null : throw new InvalidArgumentException("$what is missing");
        }
        return is_array($settings[$what]) ? $settings[$what] : throw new InvalidArgumentException("$what is " . get_debug_type($settings[$what]) . ', not an array');
    }

    /** @param array<string, mixed> $settings */
    private static function text(array $settings, string $what): string
    {
        $given = $settings[$what] ?? throw new InvalidArgumentException("$what is missing");
        return is_string($given) && trim($given) !== '' ? $given : throw new InvalidArgumentException("$what is not text");
    }

    /**
     * The class to build: the source's own, or yours that extends it.
     *
     * @template T of DataSourceInterface
     * @param array<string, mixed> $settings
     * @param class-string<T> $source
     * @return class-string<T>
     */
    private static function yours(array $settings, string $source): string
    {
        $class = $settings['class'] ?? $source;
        return is_string($class) && is_a($class, $source, true) ? $class
            : throw new InvalidArgumentException('class is ' . (is_string($class) ? $class : get_debug_type($class)) . ", which is not a class that extends $source");
    }
}
