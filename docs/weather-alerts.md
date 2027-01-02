<!-- audience: adopter, author · depth: guide -->
<!-- summary: Severe weather and other alerts by US county: what a rule reads, worked rules, wiring it in, its limits -->
# Weather alerts

_Last updated: 2026-12-30 20:52:45 CST_

One of the [Tapcraft Sources](../README.md), which says how to install them.

The active alerts from the US National Weather Service in the counties you name, at least one county in at least one state. A rule
names the state, or one of your counties in it:

```text
weather.<state>.<what>              weather.TX.alerts           every alert in Texas
weather.<state>.<county>.<what>     weather.TX.Travis.severe    the severe ones in Travis County
```

| `<what>` | Counts the alerts in effect now that are (`upcoming` apart) |
|---|---|
| `alerts` | any at all |
| `severe`, `mild` | severe or extreme; anything less |
| `upcoming` | issued, and not begun yet: a storm on its way. It is in none of the other counts until it starts |
| `winter`, `wind`, `thunderstorm`, `tornado`, `flood`, `tropical`, `fog`, `heat`, `fire` | of that type, whatever their severity |

`0` is none. Every county you name is there, quiet or not, so its rules always decide; a county you don't name is not, and a
rule on it drops out. A state's own counts are the whole state's, the counties you don't name included. The source knows nothing of which counties border which, or lie
between two places: a rule reads the counties it names, and a route is yours to name, county by county. `weather.is_stale` says the copy is
old, and `weather.updated_at` from when it is (UTC).

| To say | Target | Operator | Criteria | On fail |
|---|---|---|---|---|
| Stop on severe weather in Travis | `weather.TX.Travis.severe` | `num_=` | `[0]` | `RESTRICT` |
| Or in Hays: one more rule | `weather.TX.Hays.severe` | `num_=` | `[0]` | `RESTRICT` |
| Warn on any alert in Texas | `weather.TX.alerts` | `num_=` | `[0]` | `WARN` |
| Warn that a storm is on its way to Travis | `weather.TX.Travis.upcoming` | `num_=` | `[0]` | `WARN` |
| Compare with a value of yours | `trip.alerts_allowed` | `num_>=` | `["{{ weather.TX.Travis.alerts }}"]` | `WARN` |

A sub-rule reads it the same way, in its `depends` or its criteria.

**Its worked rules,** `LTC_NWS_ALERTS · APPROVAL`, eleven of them with their cases in
[`fixtures/weather-alerts/`](../fixtures/weather-alerts/), send a crew out in Travis, Hays and Williamson counties only
when none has severe weather, and warn on any alert in effect or on its way there. They read the answer itself, by its paths
(`weather.TX.Travis.severe`), and nothing beside it. The first checks a key every answer holds, `weather.updated_at` (`exists`,
`RESTRICT`): an answer without it stops the set. When the weather cannot be had at all, every rule drops out instead, named in
`engine_error`: say "weather not checked" on your screen. A rule's path is fixed text: a county of yours is a rule of its own. To see Texas now, from a project with this package installed:

```bash
php vendor/hogansdesign/logictapcraft-sources/examples/weather-alerts/live.php "YourApp (you@example.com)"
```

<!-- audience: adopter -->
## Wire it in

1. In your `logictapcraft.config.php`, name it in `sources`, with your counties by state, and who you are (the service asks callers to say so):

   ```php
   'sources' => [
       'weather' => ['contact' => 'YourApp (you@example.com)', 'counties' => ['TX' => ['Travis', 'Hays', 'Williamson']]],
   ],
   ```

2. Run the refresh from a timer, every five minutes: `vendor/bin/logictapcraft-sources refresh logictapcraft.config.php weather`. Name the
   source, as here: without a name the command asks every provider in the file, each time. A timer starts in a folder of its own, so give it whole paths. In a crontab:

   ```text
   */5 * * * * /usr/bin/php /srv/your-app/vendor/bin/logictapcraft-sources refresh /srv/your-app/logictapcraft.config.php weather
   ```

3. If you run Tapcraft's [front file](https://github.com/HogansDesign/logictapcraft/blob/main/docs/reference/php-config.md#switch-it-on), it is there now. In an app of your own, register every
   source the config names, once, where you build your `DataSourceService`:

   ```php
   $stores = new Stores(LogicTapcraftConfig::fromArray(require 'logictapcraft.config.php'));
   foreach (TapcraftSources::of($stores) as $source) {   // LogicTapcraft\Sources\Backend\TapcraftSources
       $dataSources->register($source);
   }
   ```

   A tap loads this one as `weather`, with the state as its key: `TX`, or `TX,OK`.
   In the browser, load it with `logicTapcraft.load('weather', 'TX', { cache: false })`: without that, the page keeps the first answer for as
   long as it is open, its `is_stale` as it was then.

| | |
|---|---|
| Needs | PHP 8.4, its curl extension, a folder your app and the timer can both write to, and a host allowed to reach `https://api.weather.gov` |
| The folder | `sources/`, in the folder your config's `cache` names. Keep it where your web server never serves it: whoever can write there can change what your rules read. With several servers, use a disk they share, or name Redis in `cache` |
| Kept in that cache, and nowhere else | Each state whole: fresh for 10 minutes, then `is_stale`, then gone at 2 hours. Change it with a constant of your class: `FRESH_FOR`, `KEEP_FOR` |
| Delete it | `$source->shelf()->forget('weather', 'TX')`, `$source` being the one registered above; the next refresh puts it back |
| The service is down | The last good copy stands until it is 2 hours old. Then the rules that read it drop out, and a `RESTRICT` so dropped blocks nothing: say "weather not checked" on your screen |

### A class of your own

To change how long a copy is kept, or anything else its class says, extend it, and name your class in the config:
`'weather' => ['class' => OurWeather::class, 'contact' => 'YourApp (you@example.com)']`. It may name your counties itself, and then the config need not:

```php
namespace App\Tapcraft;

use LogicTapcraft\Sources\WeatherAlerts\WeatherAlertsSource;

final class OurWeather extends WeatherAlertsSource
{
    public const array COUNTIES = ['TX' => ['Travis', 'Hays', 'Williamson']];
    public const int KEEP_FOR = 3600;
}
```

Its namespace is yours. Composer must be able to load it, and the config names it whole: `\App\Tapcraft\OurWeather::class`.

<!-- /audience -->
## What to know before you rely on it

- **A county is named as the service names it,** an accented letter as its plain one and `_` for a space or a mark: `Travis`,
  `La_Salle`, `Dona_Ana`. A rule that misspells one
  drops out, named in `engine_error`.
- **An alert counts while it is in effect,** from the moment it starts until it ends, as your tap reads it. One issued
  today for tomorrow's storm is in `upcoming` until the storm starts, then in the others: read both when you decide about later.
- **When the weather can't be refreshed, an alert with no stated end stops counting once its message expires.** The service gives some alerts
  no end, only the time their message runs out, and usually sends a new message before then. An old copy can't know whether it did, so it never
  reports an alert it can't confirm, and the county may read `0` while `weather.is_stale` is `true`. Where that matters, make a
  rule on `weather.is_stale` a `RESTRICT`.
- **An alert may cover only part of a county,** and counts for the whole of it.
- **An alert for a whole state, or the whole country, counts in every county.** One for a county of your state that the service's own
  list lacks fails the refresh, the code named in your log when `debug` is on: the last good copy stands, never a county read as quiet by mistake.
- **US only.** The alerts are the National Weather Service's, open data, and their use is yours to judge: this is not a
  safety system.
