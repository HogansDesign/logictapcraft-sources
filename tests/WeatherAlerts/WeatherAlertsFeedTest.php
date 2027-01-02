<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\Tests\WeatherAlerts;

use Closure;
use InvalidArgumentException;
use LogicTapcraft\Cases\RuleCases;
use LogicTapcraft\Controllers\EvaluationController;
use LogicTapcraft\DataSources\Common\{Breaker, Refresher, Shelf};
use LogicTapcraft\DataSources\MemoryCache;
use LogicTapcraft\DataSources\TapcraftSourceInterface;
use LogicTapcraft\Exceptions\DataSourceException;
use LogicTapcraft\Repositories\RuleSourceInterface;
use LogicTapcraft\Services\DataSourceService;
use LogicTapcraft\Sources\HttpGet;
use LogicTapcraft\Sources\WeatherAlerts\{WeatherAlertsFeed, WeatherAlertsSource};
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/** The feed on answers the National Weather Service gave, and a tap that reads what it left. No test calls the service. */
final class WeatherAlertsFeedTest extends TestCase
{
    private const string TWO_COUNTIES = '{"features": [{"properties": {"id": "TXC453", "name": "Travis"}}, {"properties": {"id": "TXC283", "name": "La Salle"}}]}';

    /** Two questions for a state, and nothing kept from one time to the next. */
    #[Test]
    public function eachDownloadAsksForTheStatesCountiesAndItsAlerts(): void
    {
        $asked = [];
        $feed = self::answering(self::TWO_COUNTIES, '{"features": []}', $asked);

        self::assertSame(['counties' => ['48283' => 'La_Salle', '48453' => 'Travis'], 'alerts' => []], $feed->download('TX', 5));
        self::assertSame([['https://api.weather.gov/zones?type=county&area=TX', 5], ['https://api.weather.gov/alerts/active?area=TX', 5]], $asked);
    }

    /** The service asks every caller to say who it is, and turns away one that doesn't. */
    #[Test]
    public function eachRequestSaysWhoIsAsking(): void
    {
        $http = new class (self::TWO_COUNTIES) implements HttpGet {
            /** @var list<list<string>> */
            public array $headers = [];

            public function __construct(private readonly string $answer)
            {
            }

            public function get(string $url, array $headers, int $timeout): string
            {
                $this->headers[] = $headers;
                return str_contains($url, '/zones?') ? $this->answer : '{"features": []}';
            }
        };
        (new WeatherAlertsFeed('AcmeDispatch (ops@example.com)', $http))->download('TX', 5);

        self::assertSame(array_fill(0, 2, ['User-Agent: AcmeDispatch (ops@example.com)', 'Accept: application/geo+json']), $http->headers);
    }

    /**
     * Each state's county codes start with the digits the federal list (FIPS 5-2) gives it: the states and the District in the order of
     * their names, counted from 01, with 03, 07, 14, 43 and 52 given to none of them. One digit wrong, and a state's every alert is for nowhere.
     */
    #[Test]
    public function everyStatesCodeIsTheOnePublished(): void
    {
        $states = ['AL', 'AK', 'AZ', 'AR', 'CA', 'CO', 'CT', 'DE', 'DC', 'FL', 'GA', 'HI', 'ID', 'IL', 'IN', 'IA', 'KS', 'KY', 'LA', 'ME', 'MD', 'MA', 'MI', 'MN', 'MS', 'MO',
            'MT', 'NE', 'NV', 'NH', 'NJ', 'NM', 'NY', 'NC', 'ND', 'OH', 'OK', 'OR', 'PA', 'RI', 'SC', 'SD', 'TN', 'TX', 'UT', 'VT', 'VA', 'WA', 'WV', 'WI', 'WY'];
        $published = array_combine($states, array_values(array_diff(range(1, 56), [3, 7, 14, 43, 52])));
        foreach ($published as $state => $number) {
            $counties = self::answering('{"features": [{"properties": {"id": "' . $state . 'C001", "name": "First"}}]}', '{"features": []}')->download($state, 5)['counties'];
            self::assertSame([sprintf('%02d001', $number)], array_map(static fn(int|string $code): string => sprintf('%05d', $code), array_keys($counties)), $state);
        }
    }

    /** A county named with an accent is keyed by its plain letters: Doña Ana is Dona_Ana, never Do_a_Ana. */
    #[Test]
    public function anAccentedCountyIsKeyedByItsPlainLetters(): void
    {
        $feed = self::answering('{"features": [{"properties": {"id": "NMC013", "name": "Do\u00f1a Ana"}}]}', '{"features": []}');

        self::assertSame(['35013' => 'Dona_Ana'], $feed->download('NM', 5)['counties']);
    }

    #[Test]
    public function whatIsATestCancelledReplacedOrInNoCountyOfTheStateIsLeftOut(): void
    {
        $alert = static fn(string $id, array $codes, array $with = []): array => ['properties' => $with + ['id' => $id, 'event' => $id, 'status' => 'Actual', 'messageType' => 'Alert',
            'severity' => 'Severe', 'geocode' => ['SAME' => $codes]]];
        $alerts = self::answering(self::TWO_COUNTIES, (string) json_encode(['features' => [
            $alert('a test', ['048453'], ['status' => 'Test']), $alert('cancelled', ['048453'], ['messageType' => 'Cancel']), $alert('at sea', ['077150']),
            $alert('old', ['048453']), $alert('new', ['048453'], ['references' => [['identifier' => 'old']]]), $alert('part of a county', ['148283', '148283', '040025']),
        ]]))->download('TX', 5)['alerts'];

        self::assertSame([['new', [48453]], ['part of a county', [48283]]], array_map(static fn(array $a): array => [$a['event'], $a['counties']], $alerts));
    }

    /** A code that ends 000 is the whole state, and all zeros the whole country: every county, none twice. Another state's is not ours. */
    #[Test]
    public function anAlertForTheWholeStateCoversEveryCounty(): void
    {
        $alert = static fn(string $id, array $codes): array => ['properties' => ['id' => $id, 'event' => $id, 'status' => 'Actual', 'severity' => 'Severe', 'geocode' => ['SAME' => $codes]]];
        $alerts = self::answering(self::TWO_COUNTIES, (string) json_encode(['features' => [
            $alert('the state', ['048000', '048453']), $alert('the country', ['000000']), $alert('another state', ['040000']),
        ]]))->download('TX', 5)['alerts'];

        self::assertSame([['the state', [48283, 48453]], ['the country', [48283, 48453]]], array_map(static fn(array $a): array => [$a['event'], $a['counties']], $alerts));
    }

    /** The weather's own times first, onset and ends; where it gives none, the message's: effective and expires. */
    #[Test]
    public function anAlertStartsAndEndsWhenItsWeatherDoesElseWhenItsMessageDoes(): void
    {
        $alert = static fn(string $id, array $times): array => ['properties' => $times + ['id' => $id, 'event' => $id, 'status' => 'Actual', 'severity' => 'Severe', 'geocode' => ['SAME' => ['048453']]]];
        $message = ['effective' => '2026-12-16T06:00:00-06:00', 'expires' => '2026-12-16T18:00:00-06:00'];
        $weather = ['onset' => '2026-12-16T09:00:00-06:00', 'ends' => '2026-12-17T03:00:00-06:00'];
        $alerts = self::answering(self::TWO_COUNTIES, (string) json_encode(['features' => [
            $alert('both', $message + $weather), $alert('the message alone', $message), $alert('the weather null', $message + ['onset' => null, 'ends' => null]), $alert('neither', []),
        ]]))->download('TX', 5)['alerts'];

        self::assertSame([
            ['both', $weather['onset'], $weather['ends']], ['the message alone', $message['effective'], $message['expires']],
            ['the weather null', $message['effective'], $message['expires']], ['neither', null, null],
        ], array_map(static fn(array $a): array => [$a['event'], $a['starts'], $a['ends']], $alerts));
    }

    /** @return iterable<string, array{string, string}> the counties' answer, and the alerts' */
    public static function untrusted(): iterable
    {
        $alert = static fn(string $more): string => '{"features": [{"properties": {"id": "a", "event": "Flood Warning", "status": "Actual", "severity": "Severe"' . $more . '}}]}';
        yield 'alerts that are not JSON' => [self::TWO_COUNTIES, '<html>'];
        yield 'no list of alerts' => [self::TWO_COUNTIES, '{"title": "x"}'];
        yield 'one page of several' => [self::TWO_COUNTIES, '{"features": [], "pagination": {"next": "https://api.weather.gov/x"}}'];
        yield 'an alert with no counties' => [self::TWO_COUNTIES, $alert('')];
        yield 'an alert whose list of counties is empty' => [self::TWO_COUNTIES, $alert(', "geocode": {"SAME": []}')];
        yield 'a county code of another form' => [self::TWO_COUNTIES, $alert(', "geocode": {"SAME": ["TXC453"]}')];
        yield 'a county of the state its list lacks: left out, it would read as quiet' => [self::TWO_COUNTIES, $alert(', "geocode": {"SAME": ["048453", "048999"]}')];
        $travis = ', "geocode": {"SAME": ["048453"]}';
        yield 'an end that is not a time: counted as over, the county would read 0' => [self::TWO_COUNTIES, $alert($travis . ', "ends": "until further notice"')];
        yield 'an onset that is not a time' => [self::TWO_COUNTIES, $alert($travis . ', "onset": "soon"')];
        yield 'a time in effect that is not a time' => [self::TWO_COUNTIES, $alert($travis . ', "effective": "soon"')];
        yield 'an expiry that is not text' => [self::TWO_COUNTIES, $alert($travis . ', "expires": 1734000000')];
        yield 'no severity: it would count as mild' => [self::TWO_COUNTIES, str_replace(', "severity": "Severe"', '', $alert($travis))];
        $quiet = '{"features": []}';
        yield 'no counties' => [$quiet, $quiet];
        yield 'a county of another state' => ['{"features": [{"properties": {"id": "OKC025", "name": "Cimarron"}}]}', $quiet];
        yield 'a forecast zone' => ['{"features": [{"properties": {"id": "TXZ192", "name": "Travis"}}]}', $quiet];
        yield 'a county with no name' => ['{"features": [{"properties": {"id": "TXC453"}}]}', $quiet];
        yield 'two counties of one name' => ['{"features": [{"properties": {"id": "TXC453", "name": "La Salle"}}, {"properties": {"id": "TXC283", "name": "La-Salle"}}]}', $quiet];
    }

    #[Test]
    #[DataProvider('untrusted')]
    public function anAnswerThatCantBeTrustedWholeIsAFailureNeverAQuietDay(string $counties, string $alerts): void
    {
        $feed = self::answering($counties, $alerts);
        $this->expectException(RuntimeException::class);
        $feed->download('TX', 5);
    }

    /** @return iterable<string, array{string}> */
    public static function notStates(): iterable
    {
        yield 'a name' => ['Texas'];
        yield 'small letters' => ['tx'];
        yield 'another country' => ['ON'];
        yield 'more than a state' => ['TX&limit=1'];
    }

    #[Test]
    #[DataProvider('notStates')]
    public function onlyAPostalCodeIsAsked(string $state): void
    {
        $asked = [];
        $feed = self::answering(self::TWO_COUNTIES, '{"features": []}', $asked);
        try {
            $feed->download($state, 5);
            $refused = null;
        } catch (InvalidArgumentException $e) {
            $refused = $e;
        }
        self::assertNotNull($refused);
        self::assertSame([], $asked);
    }

    #[Test]
    public function aUserAgentThatCouldCarryAnotherHeaderIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new WeatherAlertsFeed("App\r\nX-Other: 1");
    }

    /** The worked rules, on a windy week in Texas, read in the three counties they name; with no copy kept, every one drops out. */
    #[Test]
    public function theWorkedRulesDecideOnceTheWeatherIsOnTheShelf(): void
    {
        $now = (int) strtotime('2026-12-16T12:00:00-06:00');
        $clock = static function () use (&$now): int {
            return $now;
        };
        $cache = new MemoryCache($clock);
        $shelf = new Shelf($cache, $clock);
        $source = new RecordedWeather($shelf, $clock);
        $data = (new DataSourceService(new NullLogger()))->register($source);

        $unread = static fn(array $result): array => [$result['success'], count($result['engine_error']['dropped'] ?? []),
            array_values(array_unique(array_column($result['engine_error']['dropped'] ?? [], 'reason')))];
        self::assertSame([true, 11, ['source_unavailable']], $unread(self::decided($data, $source, 'LTC_NWS_ALERTS', 'APPROVAL')),
            'nothing on the shelf: every rule drops out, named; the host says the weather was not checked');

        (new Refresher($shelf, new Breaker($cache, $clock), new NullLogger()))->refresh($source, RecordedWeather::feed());
        self::assertSame([], $source->sample($data->load('weather', ['foreign_key' => $source->sampleKey()])), 'nothing invented beside the answer');
        $after = self::decided($data, $source, 'LTC_NWS_ALERTS', 'APPROVAL');
        self::assertSame([true, null, null], [$after['success'], $after['conclusion_by'], $after['engine_error'] ?? null], 'read in Travis, Hays and Williamson: no severe weather there');

        $now += WeatherAlertsSource::KEEP_FOR;
        self::assertSame([true, 11, ['source_unavailable']], $unread(self::decided($data, $source, 'LTC_NWS_ALERTS', 'APPROVAL')), 'past keepFor the copy is gone, and every rule drops out again');
    }

    /** A source with a feed reads its kept copy and calls no one; those asked once a day, named here, are their own integration. */
    #[Test]
    public function noSourceWithAFeedReachesForTheNetwork(): void
    {
        $files = glob(__DIR__ . '/../../src/*/*Source.php') ?: [];
        $itself = array_filter($files, static fn(string $file): bool => str_contains((string) file_get_contents($file), 'HttpGet $http'));
        self::assertSame(['ExchangeRatesSource.php', 'RespiratoryIllnessSource.php'], array_values(array_map(basename(...), $itself)));
        $files = array_diff($files, $itself);
        self::assertNotSame([], $files);
        foreach ($files as $file) {
            self::assertDoesNotMatchRegularExpression('/new \w*Feed\b|\\\\Http\b|new Refresher\b|\bcurl_|\bfopen\b|file_get_contents|fsockopen|stream_socket/', (string) file_get_contents($file), basename($file));
        }
    }

    /** @param list<array{string, int}> $asked each address asked, and its timeout */
    private static function answering(string $counties, string $alerts, array &$asked = []): WeatherAlertsFeed
    {
        $answer = static function (string $url, int $timeout) use ($counties, $alerts, &$asked): string {
            $asked[] = [$url, $timeout];
            return str_contains($url, '/zones?') ? $counties : $alerts;
        };
        return new WeatherAlertsFeed('Test', new class ($answer) implements HttpGet {
            public function __construct(private readonly Closure $answer)
            {
            }

            public function get(string $url, array $headers, int $timeout): string
            {
                return ($this->answer)($url, $timeout);
            }
        });
    }

    /** The source's worked rules, as a store would hold them: each rule of the set switched on, with an id. */
    private static function worked(TapcraftSourceInterface $source, string $set): RuleSourceInterface
    {
        return new class (RuleCases::fromFolder($source->workedRules())->rules($set)) implements RuleSourceInterface {
            /** @param list<array<string, mixed>> $rules */
            public function __construct(private readonly array $rules)
            {
            }

            public function tapRules(string $type, string $area): array
            {
                return array_map(static fn(array $rule, int $i): array => ['id' => $i + 1] + $rule, $this->rules, array_keys($this->rules));
            }
        };
    }

    /**
     * What a tap decides on the source's sample: its answer for sampleKey(), and what sample() makes of it;
     * with nothing to read, the sample of nothing.
     *
     * @return array<string, mixed>
     */
    private static function decided(DataSourceService $data, TapcraftSourceInterface $source, string $type, string $area): array
    {
        $criteria = ['foreign_key' => $source->sampleKey()];
        try {
            $sample = $source->sample($data->load($source->getName(), $criteria));
        } catch (DataSourceException) {
            $sample = $source->sample([]);
        }
        return (new EvaluationController(self::worked($source, "$type · $area"), $data, new NullLogger()))
            ->evaluate($type, $area, $sample, [$source->getName() => $criteria]);
    }
}
