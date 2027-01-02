<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\Tests\Backend;

use InvalidArgumentException;
use LogicTapcraft\Backend\Stores;
use LogicTapcraft\Config\LogicTapcraftConfig;
use LogicTapcraft\DataSources\Common\Breaker;
use LogicTapcraft\DataSources\Common\Feed;
use LogicTapcraft\DataSources\Common\ShelvedSource;
use LogicTapcraft\DataSources\DataSourceInterface;
use LogicTapcraft\DataSources\MemoryCache;
use LogicTapcraft\Sources\Backend\SettingRefused;
use LogicTapcraft\Sources\Backend\TapcraftSources;
use LogicTapcraft\Sources\CarRecalls\CarRecallsFeed;
use LogicTapcraft\Sources\CarRecalls\CarRecallsSource;
use LogicTapcraft\Sources\DrugShortages\DrugShortagesFeed;
use LogicTapcraft\Sources\HttpGet;
use LogicTapcraft\Sources\KnownExploited\KnownExploitedFeed;
use LogicTapcraft\Sources\RestingHttp;
use LogicTapcraft\Sources\Tests\CarRecalls\RecordedRecalls;
use LogicTapcraft\Sources\WeatherAlerts\WeatherAlertsFeed;
use LogicTapcraft\Sources\WeatherAlerts\WeatherAlertsSource;
use LogicTapcraft\Testing\DataSource\Support\RecordingLogger;
use LogicTapcraft\Testing\DataSource\Support\TestHelpers;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionProperty;
use RuntimeException;
use Throwable;

/** The sources a logictapcraft.config.php names, built from it with its own cache, log and rule store. No provider is asked. */
final class TapcraftSourcesTest extends TestCase
{
    use TestHelpers;

    private const array EVERY = [
        'weather' => ['contact' => 'Test (test@example.com)', 'counties' => ['TX' => ['Travis', 'Hays'], 'OK' => ['Tulsa']]],
        'shortages' => ['medicines' => ['Lorazepam | Injection']],
        'recalls' => ['cars' => ['Ford | F-150 | 2021', 'Honda | Civic | 2024']],
        'exploited' => ['products' => ['php' => ['PHP Group | PHP', 'PHP | PHP']]],
        'rates' => [],
        'illness' => [],
    ];

    protected function tearDown(): void
    {
        $this->removeScratch();
    }

    /** @return array<string, mixed> a config all in files, in the test's own folder */
    private function config(mixed $sources, array $more = []): array
    {
        return $more + [
            'rules' => ['store' => 'files', 'file' => $this->scratch() . '/rules/rules.json'],
            'cache' => ['store' => 'files', 'folder' => $this->scratch() . '/cache'],
            'log' => ['folder' => $this->scratch() . '/log'],
            'debug' => false,
            'dataSources' => ['folder' => $this->scratch() . '/data'],
            'sources' => $sources,
        ];
    }

    private function stores(mixed $sources, array $more = []): Stores
    {
        return new Stores(LogicTapcraftConfig::fromArray($this->config($sources, $more)));
    }

    /** @param list<DataSourceInterface> $sources */
    private static function names(array $sources): array
    {
        return array_map(static fn(DataSourceInterface $source): string => $source->getName(), $sources);
    }

    #[Test]
    public function eachSourceTheConfigNamesIsBuiltWithItsSettings(): void
    {
        $sources = TapcraftSources::of($this->stores(self::EVERY));
        $keys = array_map(static fn(DataSourceInterface $s): ?array => $s instanceof ShelvedSource ? $s->keys() : null, $sources);

        self::assertSame(['weather', 'shortages', 'recalls', 'exploited', 'rates', 'illness'], self::names($sources));
        self::assertSame([['TX', 'OK'], ['Lorazepam | Injection'], ['Ford | F-150 | 2021', 'Honda | Civic | 2024'], ['PHP Group | PHP', 'PHP | PHP'], null, null], $keys);
        self::assertSame(['rates'], self::names(TapcraftSources::of($this->stores(['rates' => []]))), 'one left out is off');
    }

    /** Off, nothing is opened: not even the cache's folder is made. */
    #[Test]
    public function offThereAreNoneAndNothingIsOpened(): void
    {
        self::assertSame([[], []], [TapcraftSources::of($this->stores(false)), TapcraftSources::of($this->stores([]))]);
        self::assertDirectoryDoesNotExist($this->scratch() . '/cache');
    }

    /** Every source the package holds can be switched on in the config: a new one without its settings here fails. */
    #[Test]
    public function everySourceOfThePackageHasItsSettings(): void
    {
        $names = [];
        foreach (glob(__DIR__ . '/../../src/*/*Source.php') ?: [] as $file) {
            $names[] = constant('LogicTapcraft\\Sources\\' . basename(dirname($file)) . '\\' . basename($file, '.php') . '::NAME');
        }
        $settled = [...array_keys(TapcraftSources::SETTINGS), 'review'];   // the last by exploited's list
        sort($names);
        sort($settled);
        self::assertSame($settled, $names);
        self::assertSame(array_keys(TapcraftSources::SETTINGS), array_keys(self::EVERY));
    }

    /** What the command refreshes is what your app then reads: both are given the config's one cache. */
    #[Test]
    public function theCommandAndTheAppShareTheConfigsCache(): void
    {
        $opened = TapcraftSources::open($this->config(self::EVERY));
        self::assertSame([true, true, true, true, false, false], array_map(static fn(array $entry): bool => ($entry['feed'] ?? null) instanceof Feed, $opened['sources']));
        $recalls = $opened['sources'][2]['source'];
        self::assertInstanceOf(CarRecallsSource::class, $recalls);
        self::assertTrue($recalls->shelf()->put('recalls', 'Ford | F-150 | 2021', ['all' => 3], $recalls->tuning()));

        $app = TapcraftSources::of($this->stores(self::EVERY))[2];
        self::assertSame(['all' => 3], $app->fetch(['foreign_key' => 'Ford_F_150_2021'])['Ford_F_150_2021']);
        self::assertDirectoryExists($this->scratch() . '/cache/sources', 'a folder apart from the other caches');
    }

    /** Each is refreshed by its own provider's feed, and the weather's names the contact the config gives: the National Weather Service asks who is calling. */
    #[Test]
    public function eachSourceIsRefreshedByItsOwnFeed(): void
    {
        $feeds = [];
        foreach (TapcraftSources::open($this->config(self::EVERY))['sources'] as $entry) {
            $feeds[$entry['source']->getName()] = $entry['feed'] ?? null;
        }
        self::assertSame(
            ['weather' => WeatherAlertsFeed::class, 'shortages' => DrugShortagesFeed::class, 'recalls' => CarRecallsFeed::class, 'exploited' => KnownExploitedFeed::class, 'rates' => null, 'illness' => null],
            array_map(static fn(?Feed $feed): ?string => $feed === null ? null : $feed::class, $feeds),
        );
        self::assertSame('Test (test@example.com)', new ReflectionProperty(WeatherAlertsFeed::class, 'userAgent')->getValue($feeds['weather']));
    }

    /** @return iterable<string, array{string, string, string}> */
    public static function asked(): iterable
    {
        yield 'rates' => ['rates', 'https://www.ecb.europa.eu/', 'USD'];
        yield 'illness' => ['illness', 'https://data.cdc.gov/', 'Texas'];
    }

    /** One with no feed asks as someone waits: a provider that failed for one request is left alone by the next, which builds its sources anew. */
    #[Test]
    #[DataProvider('asked')]
    public function aProviderThatFailedIsLeftAloneByTheNextBuild(string $name, string $provider, string $key): void
    {
        $down = new class implements HttpGet {
            public function get(string $url, array $headers, int $timeout): string
            {
                throw new RuntimeException('no answer');
            }
        };
        $http = new RestingHttp(new Breaker($this->stores([])->cache('sources')), $down);
        self::thrown(static fn() => $http->get($provider, [], 1), RuntimeException::class);

        $refused = self::thrown(fn() => TapcraftSources::of($this->stores([$name => []]))[0]->fetch(['foreign_key' => $key]), Throwable::class);
        $said = '';
        for ($e = $refused; $e !== null; $e = $e->getPrevious()) {
            $said .= $e->getMessage() . "\n";
        }
        self::assertStringContainsString('is left alone for now: it was not asked.', $said);
    }

    #[Test]
    public function theCommandOpensTheConfigsRulesAndLog(): void
    {
        $opened = TapcraftSources::open($this->config(['rates' => []]));
        self::assertDirectoryDoesNotExist($this->scratch() . '/rules', 'a refresh opens no rule store');
        self::assertSame([], $opened['rules']()->all());
        self::assertDirectoryExists($this->scratch() . '/rules');
        $opened['logger']->error('A refresh failed.');
        self::assertStringContainsString('A refresh failed.', (string) file_get_contents($this->scratch() . '/log/app_error.log'));

        $config = $this->config(false);
        unset($config['log']);
        self::assertSame([], TapcraftSources::open($config)['sources'], 'off, there is nothing to refresh; and a config with no log is read');
    }

    #[Test]
    public function aConfigThatIsNotTapcraftsIsRefused(): void
    {
        $config = ['cache' => new MemoryCache(), 'logger' => new NullLogger(), 'sources' => []];
        self::assertStringStartsWith('Unknown LogicTapcraft config key: "logger"', (string) self::thrown(static fn() => TapcraftSources::open($config), InvalidArgumentException::class)?->getMessage());
    }

    #[Test]
    public function aConfigWithNoCacheTakesYours(): void
    {
        $mysql = ['rules' => ['store' => 'mysql', 'dsn' => 'mysql:host=db;dbname=app', 'user' => 'me', 'password' => '']];
        $config = $this->config(self::EVERY, $mysql);
        unset($config['cache']);
        $stores = new Stores(LogicTapcraftConfig::fromArray($config, static fn(): bool => true));

        self::assertCount(6, TapcraftSources::of($stores, new MemoryCache()));
        self::assertStringContainsString('names no cache', (string) self::thrown(static fn() => TapcraftSources::of($stores), RuntimeException::class)?->getMessage());
    }

    #[Test]
    public function aClassOfYoursIsBuiltInTheSourcesPlace(): void
    {
        [$its, $given] = [TapcraftSources::of($this->stores(['recalls' => ['class' => RecordedRecalls::class]]))[0],
            TapcraftSources::of($this->stores(['recalls' => ['class' => RecordedRecalls::class, 'cars' => ['Ford | F-150 | 2021']]]))[0]];

        self::assertInstanceOf(RecordedRecalls::class, $its);
        self::assertInstanceOf(RecordedRecalls::class, $given);
        self::assertSame([RecordedRecalls::CARS, ['Ford | F-150 | 2021']], [$its->keys(), $given->keys()], 'the cars given here go before its own');
    }

    #[Test]
    public function aListOfWhatYouRunAddsTheReview(): void
    {
        $list = $this->scratch('stack.json', '{"php": {"name": "PHP", "version": "8.5.14"}}');
        $sources = TapcraftSources::of($this->stores(['exploited' => self::EVERY['exploited'] + ['list' => $list]]));

        self::assertSame(['exploited', 'review'], self::names($sources));
        self::assertFalse($sources[1]->fetch(['foreign_key' => 'php'])['is_read'], 'nothing refreshed yet: it says so');
    }

    /** @return iterable<string, array{mixed, ?string, string}> what is wrong, the refusal (null: the source's own words, its own tests hold them), and the setting it names */
    public static function wrong(): iterable
    {
        yield 'no such source' => [['whether' => []], "There is no Tapcraft Source whether, which the config's sources names: there are weather, shortages, recalls, exploited, rates, illness", 'sources.whether'];
        yield 'an unknown setting' => [['recalls' => ['car' => []]], "Unknown setting in the config's sources.recalls: car (it takes cars, class)", 'sources.recalls.car'];
        yield 'a setting for one that takes none' => [['rates' => ['base' => 'USD']], "Unknown setting in the config's sources.rates: base (it takes none)", 'sources.rates.base'];
        yield 'no cars' => [['recalls' => []], "The config's sources.recalls: cars is missing", 'sources.recalls.cars'];
        yield 'one car, as text' => [['recalls' => ['cars' => 'Ford | F-150 | 2021']], "The config's sources.recalls: cars is string, not an array", 'sources.recalls.cars'];
        yield 'a car with no year' => [['recalls' => ['cars' => ['Ford | F-150']]], 'The config\'s sources.recalls: Name a car by its make, model and year, such as "Ford | F-150 | 2021": "Ford | F-150" is not one.', 'sources.recalls.cars'];
        yield 'no contact' => [['weather' => ['counties' => ['TX' => ['Travis']]]], "The config's sources.weather: contact is missing", 'sources.weather.contact'];
        yield 'a blank contact' => [['weather' => ['contact' => ' ', 'counties' => ['TX' => ['Travis']]]], "The config's sources.weather: contact is not text", 'sources.weather.contact'];
        yield 'a class of something else' => [['shortages' => ['class' => RecordedRecalls::class]],
            "The config's sources.shortages: class is " . RecordedRecalls::class . ', which is not a class that extends LogicTapcraft\Sources\DrugShortages\DrugShortagesSource', 'sources.shortages.class'];
        yield 'a class of null, never read as none given' => [['recalls' => ['cars' => ['Ford | F-150 | 2021'], 'class' => null]],
            "The config's sources.recalls: class is null, which is not a class that extends LogicTapcraft\Sources\CarRecalls\CarRecallsSource", 'sources.recalls.class'];
        yield 'a class there is not' => [['recalls' => ['class' => 'App\Nope']], "The config's sources.recalls: class is App\Nope, which can't be found: Composer must be able to load it", 'sources.recalls.class'];
        yield 'a class kept for less than it is fresh' => [['recalls' => ['cars' => ['Ford | F-150 | 2021'], 'class' => KeptTooShort::class]], 'Invalid tuning: keepFor (1) is less than freshFor (86400).', 'sources.recalls.class'];
        yield 'a county the weather service would not know' => [['weather' => ['contact' => 'Test (test@example.com)', 'counties' => ['TX' => []]]], null, 'sources.weather.counties'];
        yield 'a class that names no county, and none here' => [['weather' => ['contact' => 'Test (test@example.com)', 'class' => WeatherAlertsSource::class]], null, 'sources.weather.class'];
        yield 'a contact on two lines' => [['weather' => ['contact' => "Test\nTwo", 'counties' => ['TX' => ['Travis']]]], null, 'sources.weather.contact'];
        yield 'no medicines named' => [['shortages' => ['medicines' => []]], null, 'sources.shortages.medicines'];
        yield 'a product with no name' => [['exploited' => ['products' => ['php' => []]]], null, 'sources.exploited.products'];
        yield 'a list that is not a path' => [['exploited' => self::EVERY['exploited'] + ['list' => 7]], "The config's sources.exploited: list is not text", 'sources.exploited.list'];
    }

    #[Test]
    #[DataProvider('wrong')]
    public function aConfigThatIsWrongIsRefusedNamingWhat(mixed $sources, ?string $message, string $setting): void
    {
        $e = self::thrown(fn() => TapcraftSources::of($this->stores($sources)), InvalidArgumentException::class);

        self::assertInstanceOf(SettingRefused::class, $e);
        self::assertSame([$message ?? $e->getMessage(), $setting], [$e->getMessage(), $e->setting]);
    }

    /** With debug off the log names the source and its setting, never what the setting holds. */
    #[Test]
    #[DataProvider('wrong')]
    public function withDebugOffTheLogNamesTheSettingAndNeverItsValue(mixed $sources, ?string $message, string $setting): void
    {
        TapcraftSources::open($this->config($sources));
        $log = (string) file_get_contents($this->scratch() . '/log/app_error.log');

        self::assertStringEndsWith((string) json_encode(['source' => array_key_first($sources), 'exception' => SettingRefused::class, 'setting' => $setting]) . "\n", $log);
    }

    /** Given a log, one set up wrong costs itself alone: the log names it and says why, and every other is built. */
    #[Test]
    #[DataProvider('wrong')]
    public function oneThatIsWrongCostsOnlyItself(mixed $sources, ?string $message, string $setting): void
    {
        $name = array_key_first($sources);
        $sources += self::EVERY;
        $rest = array_values(array_diff(array_keys($sources), [$name]));
        $logger = new RecordingLogger();

        self::assertSame($rest, self::names(TapcraftSources::of($this->stores($sources), logger: $logger)));
        $message ??= $logger->records[0]['context']['exception']->getMessage();
        self::assertSame([['error', 'A Tapcraft Source could not be set up; the rest goes on without it.', $name, $message, $setting]],
            array_map(static fn(array $r): array => [$r['level'], $r['message'], $r['context']['source'], $r['context']['exception']->getMessage(), $r['context']['setting']], $logger->records));

        $opened = TapcraftSources::open($this->config($sources, ['debug' => true]));
        self::assertSame($rest, self::names(array_column($opened['sources'], 'source')));
        self::assertSame([$name => $message], array_map(static fn(Throwable $e): string => $e->getMessage(), $opened['wrong']));
        self::assertStringContainsString('A Tapcraft Source could not be set up', (string) file_get_contents($this->scratch() . '/log/app_error.log'));
    }
}
