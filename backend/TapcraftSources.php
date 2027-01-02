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
 *         'weather' => ['contact' => 'YourApp (you@example.com)', 'counties' => ['TX' => ['Travis', 'Hays', 'Williamson']]],
 *         'shortages' => ['medicines' => ['Lorazepam | Injection', 'Ketorolac Tromethamine | Injection']],
 *         'recalls' => ['cars' => ['Ford | F-150 | 2021', 'Subaru | Outback | 2024']],
 *         'exploited' => ['products' => ['php' => ['PHP Group | PHP', 'PHP | PHP']], 'list' => '/var/lib/your-app/tech-stack.json'],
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
 * naming it (SettingRefused). Given a log, that costs the one source alone: the log names it and the setting, and with debug off never its value, and
 * the rest are built. Starter code: use it as it is, or copy it and make it yours.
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
     * @throws SettingRefused naming what is wrong, when there is no $logger to tell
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
            $logger?->error('A Tapcraft Source could not be set up; the rest goes on without it.', ['source' => (string) $name, 'exception' => $e] + ($e instanceof SettingRefused ? ['setting' => $e->setting] : []));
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
                    if ($source instanceof ShelvedSource) {
                        self::setting("sources.$name.class", $source->tuning(...));   // a class of yours whose constants don't fit is refused here, not as it refreshes
                    }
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
     * @throws SettingRefused naming what is wrong
     */
    private static function checked(string $name, array $settings, CacheInterface $cache): array
    {
        $takes = self::SETTINGS[$name] ?? throw new SettingRefused("sources.$name", "There is no Tapcraft Source $name, which the config's sources names: there are " . implode(', ', array_keys(self::SETTINGS)));
        $unknown = array_diff(array_keys($settings), $takes);
        if ($unknown !== []) {
            throw new SettingRefused("sources.$name." . implode(", sources.$name.", $unknown), "Unknown setting in the config's sources.$name: " . implode(', ', $unknown) . ($takes === [] ? ' (it takes none)' : ' (it takes ' . implode(', ', $takes) . ')'));
        }
        try {
            return self::one($name, $settings, $cache);
        } catch (SettingRefused $e) {
            throw new SettingRefused("sources.$name.{$e->setting}", "The config's sources.$name: {$e->getMessage()}", $e);
        }
    }

    /**
     * What $built builds from one setting, its own refusal given the setting's name.
     *
     * @template T
     * @param callable(): T $built
     * @return T
     * @throws SettingRefused
     */
    private static function setting(string $setting, callable $built): mixed
    {
        try {
            return $built();
        } catch (InvalidArgumentException $e) {
            throw $e instanceof SettingRefused ? $e : new SettingRefused($setting, $e->getMessage(), $e);
        }
    }

    /**
     * One source, each setting refused by its name within the source's (counties).
     *
     * @param array<string, mixed> $settings
     * @return list<array{source: DataSourceInterface, feed?: Feed}>
     * @throws SettingRefused
     */
    private static function one(string $name, array $settings, CacheInterface $cache): array
    {
        $shelf = new Shelf($cache);
        // One with no feed asks its provider as someone waits: a provider that fails is left alone for a minute.
        $resting = static fn(): RestingHttp => new RestingHttp(new Breaker($cache));
        switch ($name) {
            case WeatherAlertsSource::NAME:
                $class = self::yours($settings, WeatherAlertsSource::class);
                return [['source' => self::over($settings, 'counties', static fn(?array $counties): DataSourceInterface => new $class($shelf, counties: $counties)),
                    'feed' => self::setting('contact', static fn(): Feed => new WeatherAlertsFeed(self::text($settings, 'contact')))]];
            case DrugShortagesSource::NAME:
                $class = self::yours($settings, DrugShortagesSource::class);
                return [['source' => self::over($settings, 'medicines', static fn(?array $medicines): DataSourceInterface => new $class($shelf, medicines: $medicines)), 'feed' => new DrugShortagesFeed()]];
            case CarRecallsSource::NAME:
                $class = self::yours($settings, CarRecallsSource::class);
                return [['source' => self::over($settings, 'cars', static fn(?array $cars): DataSourceInterface => new $class($shelf, cars: $cars)), 'feed' => new CarRecallsFeed()]];
            case KnownExploitedSource::NAME:
                $class = self::yours($settings, KnownExploitedSource::class);
                $exploited = self::over($settings, 'products', static fn(?array $products): DataSourceInterface => new $class($shelf, products: $products));
                $review = array_key_exists('list', $settings) ? [['source' => new StackReviewSource($exploited, self::text($settings, 'list'))]] : [];
                return [['source' => $exploited, 'feed' => new KnownExploitedFeed()], ...$review];
            case ExchangeRatesSource::NAME:
                return [['source' => new ExchangeRatesSource($resting())]];
            default:
                return [['source' => new RespiratoryIllnessSource($resting())]];
        }
    }

    /**
     * A source built over what it asks about ($what, a setting), refused by that setting's name, or by `class` when a class of yours names it.
     *
     * @param array<string, mixed> $settings
     * @param callable(array<array-key, mixed>|null): DataSourceInterface $built
     */
    private static function over(array $settings, string $what, callable $built): DataSourceInterface
    {
        $named = self::named($settings, $what);
        return self::setting($named === null ? 'class' : $what, static fn(): DataSourceInterface => $built($named));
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
            return array_key_exists('class', $settings) ? null : throw new SettingRefused($what, "$what is missing");
        }
        return is_array($settings[$what]) ? $settings[$what] : throw new SettingRefused($what, "$what is " . get_debug_type($settings[$what]) . ', not an array');
    }

    /** @param array<string, mixed> $settings */
    private static function text(array $settings, string $what): string
    {
        $given = $settings[$what] ?? throw new SettingRefused($what, "$what is missing");
        return is_string($given) && trim($given) !== '' ? $given : throw new SettingRefused($what, "$what is not text");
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
        $class = array_key_exists('class', $settings) ? $settings['class'] : $source;
        if (is_string($class) && !class_exists($class)) {
            throw new SettingRefused('class', "class is $class, which can't be found: Composer must be able to load it");
        }
        return is_string($class) && is_a($class, $source, true) ? $class
            : throw new SettingRefused('class', 'class is ' . (is_string($class) ? $class : get_debug_type($class)) . ", which is not a class that extends $source");
    }
}
