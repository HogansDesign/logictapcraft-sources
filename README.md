# Tapcraft Sources

_Last updated: 2026-12-30 15:14:59 CST_

**What happens outside your business can help you decide what happens inside it.** A storm warning matters to an airline, a trucking
company and a roofing crew, each for its own reason. Tap it, and your rules decide what it means for you. These sources show what's
possible. Yours may be one nobody has thought of yet.

**A source brings in facts from outside, so your rules can use them.** It only reads; your rules decide what the facts
mean.

> **If you stumbled in here, introduce yourself.** Take this, use it, build on it. All I ask is that you treat it as a
> relay and not a race: if you get ahead, reach back and bring the rest of us along.
> [Come say hello](https://github.com/HogansDesign/logictapcraft/discussions).

These are the ready-made integrations for [Logic Tapcraft](https://github.com/HogansDesign/logictapcraft), the core: a rules engine for PHP and JavaScript: tap your code once,
where something gets decided, and what gets checked there is a list you can read, test, count and change. Each source here is optional, and they are a package of their own because they call
other organizations and need PHP's curl, and the core does neither. Use one as it is, extend it, or copy it to build your own.

## The sources

Each has a page of its own: what a rule can read, rules to start from, how to wire it in, and what to know before you rely on it.

| Source | What your rules can ask | From | Kept fresh by |
|---|---|---|---|
| [Weather alerts](docs/weather-alerts.md) | Is there severe weather in the counties we work in? | US National Weather Service | Your timer |
| [Drug shortages](docs/drug-shortages.md) | Is this medicine in shortage, and does any maker still have it? | US Food and Drug Administration | Your timer |
| [Car recalls](docs/car-recalls.md) | Does this model have a recall that says not to drive it? | US National Highway Traffic Safety Administration | Your timer |
| [Known exploited](docs/known-exploited.md) | Do we run software with a flaw attackers are using? | US Cybersecurity and Infrastructure Security Agency | Your timer |
| [Exchange rates](docs/exchange-rates.md) | What is this price in the customer's currency today? | European Central Bank | The day's first to ask |
| [Respiratory illness](docs/respiratory-illness.md) | Is there more flu, COVID-19 or RSV in our state than in the country? | US Centers for Disease Control and Prevention | The day's first to ask |

A timer of yours refreshes the first four, so a tap never waits on a provider, nor fails because one is down, once the first refresh has run.

None needs a key or charges a fee. **Writing your own?** Start from the shortest, [one class](src/ExchangeRates/ExchangeRatesSource.php).

## Install

```bash
composer require "hogansdesign/logictapcraft:^0.2@beta" "hogansdesign/logictapcraft-sources:^0.2@beta"
```

**The first two numbers match:** Tapcraft 0.2 goes with Sources 0.2, since the sources are built on pieces of that Tapcraft. Upgrade the two together, with the same command. The last number is free:
either may be ahead. Composer refuses a pair that doesn't go together, so you can't
install one by mistake. Every source here moves forward with Tapcraft; a new version never leaves one behind.

## Switch them on

In the `logictapcraft.config.php` you already have, name each source you want, with its settings. One you leave out is off:

```php
'sources' => [
    'weather' => ['contact' => 'YourApp (you@example.com)', 'counties' => ['TX' => ['Travis', 'Hays', 'Williamson']]],
    'rates' => [],
],
```

The starter rules read the three counties named here, and each source's page shows the config its own rules need. What a rule reads and
your config doesn't ask for drops that rule out, a `RESTRICT` too, and it blocks nothing.

That is all, if you run Tapcraft's [front file](https://github.com/HogansDesign/logictapcraft/blob/main/docs/reference/php-config.md#switch-it-on): the cache, the log and the rule
store are the ones that file names. An app of your own registers what `LogicTapcraft\Sources\Backend\TapcraftSources::of($stores)` gives it.
That class is [`backend/`](backend/TapcraftSources.php), starter code: it lists every source's settings, and refuses a wrong one by name.
One source set up wrong costs itself alone: your log names it, and the others work. (Settings that aren't an array are refused by the config itself, and a `class` PHP can't compile stops
the request, as anywhere in PHP.) In an app of your own, give `of()` your logger for that
(`of($stores, logger: $logger)`); without one, the first wrong setting is thrown.
Those kept fresh by a timer need [one each](docs/weather-alerts.md#wire-it-in).

## Ready to tap

Each source here is a **Tapcraft Source** (`LogicTapcraft\DataSources\TapcraftSourceInterface`): an official, public data
source that works now, with a worked set of Tap Rules, its cases proved in both engines. No integration to wait for, and nothing
critical of yours to change: name it in your config, and tap it.

- **Opt-in.** Nothing changes until you register one. A source you don't register is never read, never offered and never fetched.
  Registering one is your yes to calling its provider and keeping its answers in your own cache: that is what makes it ready
  the moment a rule asks.
- **In the Practice Lane,** every Tapcraft Source you register is offered by its provider (NWS, FDA, NHTSA, CISA, ECB, CDC). A pick asks
  the source for its sample key, as a tap would, and opens its worked rules in a sandbox, read only, on what it answered: the
  rules read the answer itself. Run them, change the data, then *Transfer a copy*
  into your own rules to change them for your need. (With no cache given to the lane, a pick imports them as copies instead.)
- **Every part is yours to change,** each in one place:

| To change | Where |
|---|---|
| What it asks for: the counties, medicines, cars or software | Its settings in your config's `sources`: `counties`, `medicines`, `cars`, `products` |
| How fresh it stays, and how long a copy is kept | `FRESH_FOR`, `KEEP_FOR` in a class of yours that extends it, which its `class` setting names (the exchange rates and the respiratory illness are kept until the day is over) |
| How long it waits, and when it leaves a failing provider alone | `TIMEOUT`, `BREAK_AFTER`, `BREAK_FOR` in your class (the exchange rates and the respiratory illness: `TIMEOUT` alone, in a class [you register yourself](docs/exchange-rates.md#wait-longer-or-less), and [`RestingHttp`](docs/exchange-rates.md#let-a-bank-that-is-down-rest) comes with them in the config) |
| Where its copies are kept | Your config's `cache`: files in a folder of yours, or Redis |
| How often it is refreshed | Your timers, one for each source, running `vendor/bin/logictapcraft-sources refresh logictapcraft.config.php weather` (or `shortages`, `recalls`, `exploited`) |
| What its rules decide | Your copies of the worked rules, in your rule store ([start from our rules](#start-from-our-rules)): thresholds, messages, what stops and what warns |
| The example the Practice Lane opens on | Its answer to `sampleKey()`, and `sample()` in your class, which adds nothing but data a set's own form would hand it |

### Start from our rules

Each source comes with starter rules in [`fixtures/`](fixtures/): one JSON file a rule, with the cases that prove them. Add them to your own
rule store, the one your config's `rules` names, with one command. It adds those of each source your config's `sources` names.
For one source alone, add its name (`weather`). Known exploited's rules read `review`, which is there once you give `exploited` its `list`:

```bash
vendor/bin/logictapcraft-sources seed logictapcraft.config.php
```

They arrive as yours (`NWS_ALERTS`, without our `LTC_`) and switched off, so nothing decides until you say so: change them in the Rule Editor, then switch them on. The command
only adds. A set that already holds a rule is left as it is, and no rule of yours is ever changed or deleted.

### Make a source your own, tests and all

Each source's tests ship beside it, in [`tests/`](tests/): copy them with the source when you change it. None calls a provider; each reads
an answer recorded from it. The PHP ones need PHPUnit in your project (`composer require --dev phpunit/phpunit`), the JavaScript ones need Node.

| Tests | Run |
|---|---|
| Every source, its rules and their cases in PHP | `vendor/bin/phpunit -c vendor/hogansdesign/logictapcraft-sources/phpunit.xml.dist` |
| Every source's rules and cases in the JavaScript engine | `node --test vendor/hogansdesign/logictapcraft-sources/tests/js/*.test.js` |

In the Practice Lane, each worked set keeps its type under `LTC_` (`LTC_NWS_ALERTS`, `LTC_FDA_SHORTAGES`, `LTC_NHTSA_RECALLS`, `LTC_CISA_EXPLOITED`,
`LTC_ECB_RATES`, `LTC_CDC_ILLNESS`): what you import is a copy, named `_COPY`, and yours to change.

## Questions, and a source you'd like

Ask in [Tapcraft's Discussions](https://github.com/HogansDesign/logictapcraft/discussions), the one place for both packages, or write to
support@hogansdesign.net. A source you'd like, or a number that looks wrong, is an issue in the Tapcraft Sources repository on GitHub. A security issue goes privately, to
security@hogansdesign.net ([`SECURITY.md`](SECURITY.md)). A contribution, as `CONTRIBUTING.md` in that repository says.

## License

Copyright 2026 James F. Hogan, Jr. Licensed under the [Apache License, Version 2.0](LICENSE); see also [`NOTICE`](NOTICE).
