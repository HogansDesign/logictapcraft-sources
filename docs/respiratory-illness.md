<!-- audience: adopter, author · depth: guide -->
<!-- summary: Flu, COVID-19 and RSV by US state: what a rule reads, worked rules, wiring it in, its limits -->
# Respiratory illness

_Last updated: 2026-12-30 15:14:59 CST_

One of the [Tapcraft Sources](../README.md), which says how to install them.

You have visitors to check in, at a clinic, a care home, a school. This source tells your rules how much flu, COVID-19 and RSV there is
in your state, from the US Centers for Disease Control and Prevention (CDC). Ask for a state by its name, and the same paths answer
for any of them, so one rule works in every state:

```text
illness.<virus>.<what>     illness.flu.percent     the share of emergency room visits that are flu
```

| | Is |
|---|---|
| `<virus>` | `flu`, `covid` or `rsv` |
| `percent` | its share of the state's emergency room visits that week, `5` for 5% |
| `last_week` | the same, the week before |
| `us` | the same week, in the country as a whole |
| `illness.is_reported` | `true` when the state reported all three. When it didn't, `percent` is blank, **never 0** |
| `illness.week_ending`, `illness.state` | the Saturday the week ended, and the state you asked for |

| To say | Target | Operator | Criteria | On fail |
|---|---|---|---|---|
| Warn when flu is above the nation's | `illness.flu.percent` | `num_<=` | `["{{ illness.flu.us }}"]` | `WARN` |
| Warn when it is rising | `illness.flu.percent` | `num_<=` | `["{{ illness.flu.last_week }}"]` | `WARN` |
| Warn above a limit of yours | `illness.flu.percent` | `num_<=` | `["{{ clinic.flu_limit }}"]` | `WARN` |
| Warn when the state did not report | `illness.is_reported` | `is_true` | | `WARN` |

**Its worked rules,** `LTC_CDC_ILLNESS · CHECK_IN`, five of them with their cases in
[`fixtures/respiratory-illness/`](../fixtures/respiratory-illness/), check a visitor in. They hold no limit of ours: each
compares the CDC's own figures. The first checks a key every answer holds, `illness.week_ending` (`exists`, `RESTRICT`). When the
figures cannot be had at all, every rule drops out instead, named in `engine_error`: say "illness not checked" on your screen. To see
a state now, from a project with this package installed:

```bash
php vendor/hogansdesign/logictapcraft-sources/examples/respiratory-illness/live.php Texas
```

<!-- audience: adopter -->
## Wire it in

In your `logictapcraft.config.php`, name it in `sources`: `'illness' => []`. It takes no settings, and a CDC that is down is left to rest for a
minute, as for the [exchange rates](exchange-rates.md#wire-it-in). Or register it with your `DataSourceService` yourself, over a cache that outlives a request.
There is no timer: the first to ask for a state each day waits, and everyone after reads your cache.

```php
$dataSources->register(new RespiratoryIllnessSource());
$illness = $dataSources->load('illness', ['foreign_key' => 'Texas']);
```

| | |
|---|---|
| Needs | PHP 8.4, its curl extension, a cache that outlives a request, and a host allowed to reach `https://data.cdc.gov`. No key |
| Kept in your cache, and nowhere else | One answer for each state asked about, until the day (UTC) is over |
| The CDC is down | Whoever asks waits up to 5 seconds (`TIMEOUT`, in a class of yours that extends it, registered [as the exchange rates' is](exchange-rates.md#wait-longer-or-less)), and the next to ask tries again, unless you let it rest for a minute, as [the exchange rates](exchange-rates.md#let-a-bank-that-is-down-rest) can: `new RespiratoryIllnessSource(new RestingHttp(new Breaker($cache)))`. Until it answers, the rules that read it drop out, and a `RESTRICT` so dropped blocks nothing |

<!-- /audience -->
## What to know before you rely on it

- **Not reported is not "no flu".** Some states' numbers are missing, for a week or for long. Their rules drop out, so keep the one that
  reads `is_reported`.
- **It is about a week behind.** The CDC publishes on Fridays, for the week that ended the Saturday before. It suits a policy, not an alarm.
- **It counts emergency room visits,** not everyone who is ill, and for a whole state, never your town.
- **The 50 states and the District of Columbia,** by name: `New York`, `District of Columbia`. `United States` answers for the nation.
- **The figures are the CDC's, in the public domain,** from its National Syndromic Surveillance Program. This is not medical advice, and what
  your rules do with them is yours to judge.
