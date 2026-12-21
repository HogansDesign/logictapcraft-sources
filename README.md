# Tapcraft Sources

_Last updated: 2026-12-21 15:00:54 CST_

**A source brings in facts from outside, so your rules can use them.** It only reads; your rules decide what the facts
mean. Tapcraft Sources are data sources ready to use with Logic Tapcraft, each optional, and an example to copy for one of your own.

## Install

```bash
composer require "hogansdesign/logictapcraft:^0.2@beta" "hogansdesign/logictapcraft-sources:^0.2@beta"
```

**The first two numbers match:** Tapcraft 0.1 goes with Sources 0.1, and 0.2 will go with 0.2. Upgrade the two together, with the
same command. The last number is free: either may be ahead. Composer refuses a pair that doesn't go together, so you can't
install one by mistake. Every source here moves forward with Tapcraft; a new version never leaves one behind.

## Ready to tap

Each source here is a **Tapcraft Source** (`LogicTapcraft\DataSources\TapcraftSourceInterface`): an official, public data
source that works now, with a worked set of Tap Rules, its cases proved in both engines. No integration to wait for, and nothing
critical of yours to change: register it, and tap it.

- **Opt-in.** Nothing changes until you register one. A source you don't register is never read, never offered and never fetched.
  Registering one is your yes to calling its provider and keeping its answers in your own cache: that is what makes it ready
  the moment a rule asks.
- **In the Practice Lane,** every Tapcraft Source you register is offered by its provider (NWS, FDA, NHTSA, CISA). A pick asks
  the source for its sample key, as a tap would, and opens its worked rules in a sandbox, read only, on what it answered: the
  rules read the answer itself. Run them, change the data, then *Transfer a copy*
  into your own rules to change them for your need. (With no cache given to the lane, a pick imports them as copies instead.)
- **Every part is yours to change,** each in one place:

| To change | Where |
|---|---|
| What it asks for: the counties, medicines, cars or software | One constant of your class: `COUNTIES`, `MEDICINES`, `CARS`, `PRODUCTS` |
| How fresh it stays, and how long a copy is kept | `FRESH_FOR`, `KEEP_FOR` in your class |
| How long it waits, and when it leaves a failing provider alone | `TIMEOUT`, `BREAK_AFTER`, `BREAK_FOR` in your class |
| Where its copies are kept | The cache in your copy of `templates/sources.config.php.dist`: `FileCache` in a folder of yours, or any PSR-16 cache (Redis, say) |
| How often it is refreshed | Your timer, running `vendor/bin/logictapcraft-sources refresh sources.config.php` |
| What its rules decide | Your copies of the worked rules, in your rule store: thresholds, messages, what stops and what warns |
| The example the Practice Lane opens on | Its answer to `sampleKey()`, and `sample()` in your class, which adds nothing but data a set's own form would hand it (the known exploited flaws' is `StackReviewSource`'s, fixed: the first flaw waiting on you, with an example reason) |

Each worked set keeps its type under `LTC_` (`LTC_NWS_ALERTS`, `LTC_FDA_SHORTAGES`, `LTC_NHTSA_RECALLS`, `LTC_CISA_EXPLOITED`):
what you import is a copy, named `_COPY`, and yours to change.

## Weather alerts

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
rule on it drops out. A state's own counts are the whole state's. The source knows nothing of which counties border which, or lie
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
[`examples/weather-alerts/rules/`](examples/weather-alerts/rules/), send a crew out in Travis, Hays and Williamson counties only
when none has severe weather, and warn on any alert in effect or on its way there. They read the answer itself, by its paths
(`weather.TX.Travis.severe`), and nothing beside it. The first checks a key every answer holds, `weather.updated_at` (`exists`,
`RESTRICT`): an answer without it stops the set. When the weather cannot be had at all, every rule drops out instead, named in
`engine_error`: say "weather not checked" on your screen. A rule's path is fixed text: a county of yours is a rule of its own. To see Texas now, from a project with this package installed:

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

- **A county is named as the service names it,** an accented letter as its plain one and `_` for a space or a mark: `Travis`,
  `La_Salle`, `Dona_Ana`. A rule that misspells one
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

**Its worked rules,** `LTC_FDA_SHORTAGES · ORDER`, five of them with their cases in
[`examples/drug-shortages/rules/`](examples/drug-shortages/rules/), check an order of ketorolac injection by its own paths
(`shortages.Ketorolac_Tromethamine_Injection.current`), and nothing beside the answer. The first checks a key every answer holds,
`shortages.updated_at` (`exists`, `RESTRICT`). An order of it while no maker has it stops; in shortage, it warns. When the list
cannot be had at all, every rule drops out instead, named in `engine_error`. A medicine of yours is a rule of its own. To see two medicines now, from a project with this package installed:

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

**Its worked rules,** `LTC_NHTSA_RECALLS · CHECK_OUT`, five of them with their cases in
[`examples/car-recalls/rules/`](examples/car-recalls/rules/), check a 2024 Subaru Outback on its way out by its own paths
(`recalls.Subaru_Outback_2024.do_not_drive`), and nothing beside the answer. The first checks a key every answer holds,
`recalls.updated_at` (`exists`, `RESTRICT`). A do-not-drive recall keeps it in the lot; a park-outside one warns. When the recalls
cannot be had at all, every rule drops out instead, named in `engine_error`. A car of yours is a rule of its own. To see two cars now, from a project with this package installed:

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

## Known exploited

The software flaws that attackers are known to be using, from the Known Exploited Vulnerabilities catalog of the US Cybersecurity and
Infrastructure Security Agency (CISA), held to the versions you run. The catalog names products and never versions, so those are read
from each flaw's own CVE record. See it on your own software, from a project with this package installed:

```bash
php vendor/hogansdesign/logictapcraft-sources/examples/known-exploited/live.php my-tech-stack.json
```

The first run makes `my-tech-stack.json`, a sample list. Put your own software and versions in it, keep it with your code, and run it again.

### What a rule reads

```text
exploited.<software>.<what>     exploited.php.affecting     the flaws that affect the version asked about
```

| `<what>` | Is |
|---|---|
| `affecting` | how many flaws affect this version |
| `unclear` | how many more are listed whose record doesn't say for certain: a person must look |
| `ransomware` | of those affecting it, how many are known to be used for ransomware |
| `listed` | how many the catalog holds for this software, whatever the version |
| `affecting_ids`, `unclear_ids` | their CVE ids |
| `flaws` | each of those by its CVE id, for a person: CISA's `name` for it, the day CISA listed it (`added`), and `ransomware` |

A tap loads it as `exploited`, with the software and its version as the key: `php@8.5.14`, or several with commas between.

### Your own software, held to it

`StackReviewSource` puts the catalog beside a file of yours, a list of what you run, and your rules read the two as `review`:

```json
{"php": {"name": "PHP", "version": "8.5.14"}, "apache": {"name": "Apache HTTP Server", "version": "2.4.72"}}
```

| To say | Target | Operator | Criteria | On fail |
|---|---|---|---|---|
| Stop when the catalog could not be read | `review.is_read` | `is_true` | | `RESTRICT` |
| Stop on a flaw that affects us | `review.affecting` | `num_=` | `[0]` | `RESTRICT` |
| Warn when a record is in doubt | `review.unclear` | `num_=` | `[0]` | `WARN` |
| Warn when the catalog is old | `review.is_stale` | `is_false` | | `WARN` |

Ask for `php` and it answers for the version in your file, with the same counts, ids and `flaws` as `exploited`. Ask for
`php,apache` and it answers each, under its name: a report on everything you run. It only reads: what you do about a flaw is
yours to decide.

**Its worked rules,** `LTC_CISA_EXPLOITED · REVIEW`, four of them with their cases in
[`examples/known-exploited/rules/`](examples/known-exploited/rules/), stop a release that runs a flaw attackers are using. The first
starts with a key every review holds (`review.is_read`; `exists`, `RESTRICT`), its old check beneath it as sub-rule 1.1.
`StackReviewSource` is the Tapcraft Source here: the Practice Lane offers it as CISA, on the first software of your file.

### Wire it in

1. Copy [`templates/OurExploited.php.dist`](templates/OurExploited.php.dist) into your app, and name your software, each as CISA does:

   ```php
   final class OurExploited extends KnownExploitedSource
   {
       public const array PRODUCTS = ['php' => ['PHP Group | PHP', 'PHP | PHP'], 'apache' => ['Apache | HTTP Server']];
   }
   ```

2. Add it to your copy of [`templates/sources.config.php.dist`](templates/sources.config.php.dist), as for the weather, and run the
   refresh from a timer, every few hours: CISA adds to its catalog on working days.
3. Register it with your `DataSourceService`. For the list, register that too:

   ```php
   $dataSources->register(new StackReviewSource($exploited, '/var/lib/your-app/tech-stack.json'));
   ```

| | |
|---|---|
| Needs | What the weather needs, and a host allowed to reach `https://www.cisa.gov` and `https://cveawg.mitre.org`. No key |
| Your list | A file your app may read, where your web server never serves it |
| Kept in your cache, and nowhere else | Each product: fresh for a day, then `is_stale`, then gone at 3 days. Change it with a constant of your class: `FRESH_FOR`, `KEEP_FOR` |
| CISA is down | The last good copy stands until it is 3 days old. Then the rules that read it drop out, and a `RESTRICT` so dropped blocks nothing. `review` says so itself: `is_read` is `false`, and the first worked rule's sub-rule, 1.1, stops on it |

### What to know before you rely on it

- **None found is not "safe".** The catalog holds only flaws known to be exploited, a small part of all that are known.
- **Spell each name as the catalog does.** One it doesn't hold reads as `listed: 0`, and it can't tell you that you misspelled it. A vendor may go by two names,
  as PHP does: give both.
- **Many records are in doubt,** older ones above all: they say "n/a", or name versions in a sentence. Those are `unclear`, never clear: a person
  must look.
- **A version is numbers and dots.** A distribution may fix a flaw and keep the number (Debian does): the version alone can't say so, and a person must look.
- **The catalog is CISA's, in the public domain (CC0).** CISA endorses nothing here; don't use its logo. CVE records are used under the
  [CVE Program's terms](https://www.cve.org/Legal/TermsOfUse): a copy you pass on carries MITRE's copyright and that license.

## Questions, and a source you'd like

Open an issue in the Tapcraft Sources repository on GitHub, or write to support@hogansdesign.net. A security issue goes privately, to
security@hogansdesign.net ([`SECURITY.md`](SECURITY.md)). A contribution, as `CONTRIBUTING.md` in that repository says.

## License

Copyright 2026 James F. Hogan, Jr. Licensed under the [Apache License, Version 2.0](LICENSE); see also [`NOTICE`](NOTICE).
