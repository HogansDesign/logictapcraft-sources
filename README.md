# Tapcraft Sources

_Last updated: 2026-12-20 12:50:34 CST_

**A source brings in facts from outside, so your rules can use them.** It only reads; your rules decide what the facts
mean. Tapcraft Sources are data sources ready to use with Logic Tapcraft, each optional, and an example to copy for one of your own.

## Install

```bash
composer require "hogansdesign/logictapcraft:^0.1@beta" "hogansdesign/logictapcraft-sources:^0.1@beta"
```

**The first two numbers match:** Tapcraft 0.1 goes with Sources 0.1, and 0.2 will go with 0.2. Upgrade the two together, with the
same command. The last number is free: either may be ahead. Composer refuses a pair that doesn't go together, so you can't
install one by mistake. Every source here moves forward with Tapcraft; a new version never leaves one behind.

## Weather alerts

A whole state's active alerts, from the US National Weather Service, keyed by county. A rule names the state, or a county in it:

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

`0` is none. Every county of the state is there, quiet or not, so its rules always decide. `weather.is_stale` says the copy is
old, and `weather.updated_at` from when it is (UTC).

| To say | Target | Operator | Criteria | On fail |
|---|---|---|---|---|
| Stop on severe weather in Travis | `weather.TX.Travis.severe` | `num_=` | `[0]` | `RESTRICT` |
| Or in Harris: one more rule | `weather.TX.Harris.severe` | `num_=` | `[0]` | `RESTRICT` |
| Warn on any alert in Texas | `weather.TX.alerts` | `num_=` | `[0]` | `WARN` |
| Warn that a storm is on its way to Travis | `weather.TX.Travis.upcoming` | `num_=` | `[0]` | `WARN` |
| Compare with a value of yours | `trip.alerts_allowed` | `num_>=` | `["{{ weather.TX.Travis.alerts }}"]` | `WARN` |

A sub-rule reads it the same way, in its `depends` or its criteria. Seven worked rules and their cases are in
[`examples/weather-alerts/rules/`](examples/weather-alerts/rules/). To see Texas now, from a project with this package installed:

```bash
php vendor/hogansdesign/logictapcraft-sources/examples/weather-alerts/live.php "YourApp (you@example.com)"
```

### Wire it in

1. Copy [`templates/OurWeather.php.dist`](templates/OurWeather.php.dist) into your app, and name your states:

   ```php
   final class OurWeather extends WeatherAlertsSource
   {
       public const array STATES = ['TX'];
   }
   ```

2. Copy [`templates/sources.config.php.dist`](templates/sources.config.php.dist): name a folder for its cache, your logger and your
   application (the service asks callers to say who they are). Run the refresh from a timer, every five minutes:
   `vendor/bin/logictapcraft-sources refresh sources.config.php`.
3. Register the source with your `DataSourceService`. A tap loads it as `weather`, with the state as its key: `TX`, or `TX,OK`.

| | |
|---|---|
| Needs | PHP 8.4, its curl extension, a folder your app and the timer can both write to, and a host allowed to reach `https://api.weather.gov` |
| The folder | Yours to make, wherever you like, but never where your web server serves it: whoever can write there can change what your rules read. With several servers, use a disk they share, or any PSR-16 cache of yours (Redis, say) in place of `FileCache` |
| Kept in that cache, and nowhere else | Each state whole: fresh for 10 minutes, then `is_stale`, then gone at 2 hours. Change it with a constant of your class: `FRESH_FOR`, `KEEP_FOR` |
| Delete it | `$shelf->forget('weather', 'TX')`; the next refresh puts it back |
| The service is down | The last good copy stands until it is 2 hours old. Then the rules that read it drop out, and a `RESTRICT` so dropped blocks nothing: say "weather not checked" on your screen |

### What to know before you rely on it

- **A county is named as the service names it,** with `_` for a space or a mark: `Travis`, `La_Salle`. A rule that misspells one
  drops out, named in `engine_error`.
- **An alert counts while it is in effect,** from the moment it starts until it ends, as your tap reads it. One issued
  today for tomorrow's storm is in `upcoming` until the storm starts, then in the others: read both when you decide about later.
- **An alert may cover only part of a county,** and counts for the whole of it.
- **US only.** The alerts are the National Weather Service's, open data, and their use is yours to judge: this is not a
  safety system.

## Drug shortages

The US Food and Drug Administration's list of drug shortages, for the medicines you name. A rule names one of them:

```text
shortages.<medicine>.<what>     shortages.Lorazepam_Injection.current     its packages in a shortage now
```

| `<what>` | Counts the packages (one maker's, one size) the FDA lists |
|---|---|
| `current` | in a shortage now |
| `in_supply` | of those, the ones their maker still has, in full or limited supply. `0` while `current` is not: no maker has it |
| `resolved` | of a shortage that has ended |
| `discontinued` | that their maker is giving up |

`0` is none. Every medicine you name is there, listed or not, so its rules always decide. `shortages.is_stale` says a copy is
old, and `shortages.updated_at` from when the oldest is (UTC).

| To say | Target | Operator | Criteria | On fail |
|---|---|---|---|---|
| Warn while it is in shortage | `shortages.Lorazepam_Injection.current` | `num_=` | `[0]` | `WARN` |
| Warn when a maker gives it up | `shortages.Lorazepam_Injection.discontinued` | `num_=` | `[0]` | `WARN` |
| Stop when no maker has it | a gate, `current` `num_>` `[0]` (`LOG`), and its sub-rule on `in_supply` | `num_>` | `[0]` | `RESTRICT` |

Four worked rules and their cases are in [`examples/drug-shortages/rules/`](examples/drug-shortages/rules/). To see two medicines now, from
a project with this package installed:

```bash
php vendor/hogansdesign/logictapcraft-sources/examples/drug-shortages/live.php
```

### Wire it in

1. Copy [`templates/OurShortages.php.dist`](templates/OurShortages.php.dist) into your app, and name your medicines, each with its form:

   ```php
   final class OurShortages extends DrugShortagesSource
   {
       public const array MEDICINES = ['Lorazepam | Injection', 'Amoxicillin | Capsule'];
   }
   ```

2. Add it to your copy of [`templates/sources.config.php.dist`](templates/sources.config.php.dist), as for the weather, and run the
   refresh from a timer, every six hours: the FDA's list changes once a day.
3. Register the source with your `DataSourceService`. A tap loads it as `shortages`, with the medicine as its key:
   `Lorazepam_Injection`, or several with commas between.

| | |
|---|---|
| Needs | What the weather needs, and a host allowed to reach `https://api.fda.gov`. No key |
| How many medicines | The FDA answers 1,000 questions a day to one address, and a medicine takes up to three: refreshed every six hours, about 80 |
| Kept in your cache, and nowhere else | Each medicine: fresh for a day, then `is_stale`, then gone at 3 days. Change it with a constant of your class: `FRESH_FOR`, `KEEP_FOR` |
| The FDA is down | The last good copy stands until it is 3 days old. Then the rules that read it drop out, and a `RESTRICT` so dropped blocks nothing: say "shortages not checked" on your screen |

### What to know before you rely on it

- **A medicine is named as the FDA's list names it,** its salt and all: `Ketorolac Tromethamine | Injection`. One the FDA doesn't
  know is never read as well supplied: its refresh fails, and your log says which.
- **A form takes in the longer ones that start with it:** `Tablet` counts `Tablet, Extended Release` too.
- **A shortage is rarely every package.** Read `in_supply` beside `current` before you stop an order.
- **US only, and not medical advice.** The list is the FDA's, in the public domain, and the FDA asks that it not be relied on to
  make decisions about medical care. What your rules do with it is yours to judge.

## Car recalls

The safety recalls the US National Highway Traffic Safety Administration (NHTSA) has on record, for the cars you name, each by its
make, model and year. A rule names one of them:

```text
recalls.<car>.<what>     recalls.Ford_F_150_2021.do_not_drive     its recalls that say not to drive it
```

| `<what>` | Counts the model's recalls |
|---|---|
| `all` | every one on record |
| `do_not_drive` | that tell owners not to drive it until it is repaired |
| `park_outside` | that tell owners to park it outside, away from buildings: it may catch fire |

`0` is none. Every car you name is there, recalled or not, so its rules always decide. `recalls.is_stale` says a copy is
old, and `recalls.updated_at` from when the oldest is (UTC).

| To say | Target | Operator | Criteria | On fail |
|---|---|---|---|---|
| Stop on a do-not-drive recall | `recalls.Ford_F_150_2021.do_not_drive` | `num_=` | `[0]` | `RESTRICT` |
| Warn of one that may catch fire | `recalls.Ford_F_150_2021.park_outside` | `num_=` | `[0]` | `WARN` |
| Warn of more than you accept | `recalls.Ford_F_150_2021.all` | `num_<=` | `["{{ policy.recalls_limit }}"]` | `WARN` |

Four worked rules and their cases are in [`examples/car-recalls/rules/`](examples/car-recalls/rules/). To see two cars now, from
a project with this package installed:

```bash
php vendor/hogansdesign/logictapcraft-sources/examples/car-recalls/live.php
```

### Wire it in

1. Copy [`templates/OurRecalls.php.dist`](templates/OurRecalls.php.dist) into your app, and name your cars:

   ```php
   final class OurRecalls extends CarRecallsSource
   {
       public const array CARS = ['Ford | F-150 | 2021', 'Honda | Civic | 2024'];
   }
   ```

2. Add it to your copy of [`templates/sources.config.php.dist`](templates/sources.config.php.dist), as for the weather, and run the
   refresh from a timer, a few times a day.
3. Register the source with your `DataSourceService`. A tap loads it as `recalls`, with the car as its key:
   `Ford_F_150_2021`, or several with commas between.

| | |
|---|---|
| Needs | What the weather needs, and a host allowed to reach `https://api.nhtsa.gov` and `https://vpic.nhtsa.dot.gov`. No key |
| Kept in your cache, and nowhere else | Each car: fresh for a day, then `is_stale`, then gone at 3 days. Change it with a constant of your class: `FRESH_FOR`, `KEEP_FOR` |
| NHTSA is down | The last good copy stands until it is 3 days old. Then the rules that read it drop out, and a `RESTRICT` so dropped blocks nothing: say "recalls not checked" on your screen |

### What to know before you rely on it

- **A recall is of a model and year, never of your very car.** It may cover only some of them, and it stays on record after a car is
  repaired. To look up one car, enter its VIN at [nhtsa.gov/recalls](https://www.nhtsa.gov/recalls).
- **A car is named as NHTSA names it.** One it doesn't know is never read as having no recall: its refresh fails, and your log says which.
- **A hybrid may be filed apart,** as `Toyota | Camry Hybrid | 2025` is. When a name finds no recall and a longer one does, its refresh
  fails and your log gives the longer name. When both have some, each counts its own: name both.
- **US only.** The recalls are NHTSA's, and their use is yours to judge: this is not a safety system.

## Questions, and a source you'd like

Open an issue in the Tapcraft Sources repository on GitHub, or write to support@hogansdesign.net. A security issue goes privately, to
security@hogansdesign.net ([`SECURITY.md`](SECURITY.md)). A contribution, as `CONTRIBUTING.md` in that repository says.

## License

Copyright 2026 James F. Hogan, Jr. Licensed under the [Apache License, Version 2.0](LICENSE); see also [`NOTICE`](NOTICE).
