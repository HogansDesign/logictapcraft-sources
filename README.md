# Tapcraft Sources

_Last updated: 2026-12-23 21:45:12 CST_

**A source brings in facts from outside, so your rules can use them.** It only reads; your rules decide what the facts
mean.

> **If you stumbled in here, introduce yourself.** Take this, use it, build on it. All I ask is that you treat it as a
> relay and not a race: if you get ahead, reach back and bring the rest of us along.
> [Come say hello](https://github.com/HogansDesign/logictapcraft/discussions).

These are the ready-made integrations for [Logic Tapcraft](https://github.com/HogansDesign/logictapcraft), the core: a rules engine for PHP and JavaScript that lets you
change a form's rules without a release. Each source here is optional. Use one as it is, extend it, or copy it to build your own.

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

None needs a key or charges a fee. **Writing your own?** Start from the shortest, [one class](src/ExchangeRates/ExchangeRatesSource.php).

## Install

```bash
composer require "hogansdesign/logictapcraft:^0.2@beta" "hogansdesign/logictapcraft-sources:^0.2@beta"
```

**The first two numbers match:** Tapcraft 0.2 goes with Sources 0.2. Upgrade the two together, with the same command. The last number is free:
either may be ahead. Composer refuses a pair that doesn't go together, so you can't
install one by mistake. Every source here moves forward with Tapcraft; a new version never leaves one behind.

## Ready to tap

Each source here is a **Tapcraft Source** (`LogicTapcraft\DataSources\TapcraftSourceInterface`): an official, public data
source that works now, with a worked set of Tap Rules, its cases proved in both engines. No integration to wait for, and nothing
critical of yours to change: register it, and tap it.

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
| What it asks for: the counties, medicines, cars or software | One constant of your class: `COUNTIES`, `MEDICINES`, `CARS`, `PRODUCTS` |
| How fresh it stays, and how long a copy is kept | `FRESH_FOR`, `KEEP_FOR` in your class (the exchange rates and the respiratory illness are kept until the day is over) |
| How long it waits, and when it leaves a failing provider alone | `TIMEOUT`, `BREAK_AFTER`, `BREAK_FOR` in your class (the exchange rates and the respiratory illness: `TIMEOUT`, and [`RestingHttp`](docs/exchange-rates.md#let-a-bank-that-is-down-rest) where you register them) |
| Where its copies are kept | The cache in your copy of `templates/sources.config.php.dist`: `FileCache` in a folder of yours, or any PSR-16 cache (Redis, say) |
| How often it is refreshed | Your timers, one for each source, running `vendor/bin/logictapcraft-sources refresh sources.config.php weather` (or `shortages`, `recalls`, `exploited`) |
| What its rules decide | Your copies of the worked rules, in your rule store: thresholds, messages, what stops and what warns |
| The example the Practice Lane opens on | Its answer to `sampleKey()`, and `sample()` in your class, which adds nothing but data a set's own form would hand it |

Each worked set keeps its type under `LTC_` (`LTC_NWS_ALERTS`, `LTC_FDA_SHORTAGES`, `LTC_NHTSA_RECALLS`, `LTC_CISA_EXPLOITED`,
`LTC_ECB_RATES`, `LTC_CDC_ILLNESS`): what you import is a copy, named `_COPY`, and yours to change.

## Questions, and a source you'd like

Ask in [Tapcraft's Discussions](https://github.com/HogansDesign/logictapcraft/discussions), the one place for both packages, or write to
support@hogansdesign.net. A source you'd like, or a number that looks wrong, is an issue in the Tapcraft Sources repository on GitHub. A security issue goes privately, to
security@hogansdesign.net ([`SECURITY.md`](SECURITY.md)). A contribution, as `CONTRIBUTING.md` in that repository says.

## License

Copyright 2026 James F. Hogan, Jr. Licensed under the [Apache License, Version 2.0](LICENSE); see also [`NOTICE`](NOTICE).
