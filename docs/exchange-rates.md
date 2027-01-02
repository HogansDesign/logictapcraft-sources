<!-- audience: adopter, author · depth: guide -->
<!-- summary: The day's exchange rates: what a rule reads, showing a price, worked rules, wiring it in, its limits -->
# Exchange rates

_Last updated: 2026-12-30 15:14:59 CST_

One of the [Tapcraft Sources](../README.md), which says how to install them.

You have an item for sale, priced in dollars. The shipment goes to Mexico, so the invoice is in pesos. This source gives you the
day's rate, from the European Central Bank (ECB): ask for the currency you price in, and read what it is worth in any of 29 others.

```text
rates.<currency>     rates.MXN     what one US dollar is worth in Mexican pesos
```

`rates.date` is the day the bank set them, and `rates.base` the currency you asked for.

**Show the price.** On your server, or in the browser, where the currency's own form comes free:

```php
$rates = $dataSources->load('rates', ['foreign_key' => 'USD']);
$pesos = round($price * $rates['MXN'], 2);                                  // 1250.00 is 24971.86
```

```javascript
const rates = await logicTapcraft.load('rates', 'USD');
new Intl.NumberFormat('en-US', { style: 'currency', currency: 'MXN', currencyDisplay: 'code' }).format(price * rates.MXN);   // MXN 24,971.86
```

**The first to ask each day waits; everyone after doesn't.** The answer is kept in the cache you gave your `DataSourceService` until the
day (UTC) is over, so everyone works from the same rates. There is no timer to run and nothing to refresh.

| To say | Target | Operator | Criteria | On fail |
|---|---|---|---|---|
| Stop without a rate for pesos | `rates.MXN` | `exists` | | `RESTRICT` |
| Warn when the rates are old | `rates.date` | `days_from_today_>=` | `[-5]` | `WARN` |

**Its worked rules,** `LTC_ECB_RATES · INVOICE`, three of them with their cases in
[`fixtures/exchange-rates/`](../fixtures/exchange-rates/), check an invoice in pesos. The first checks a key every answer
holds, `rates.date` (`exists`, `RESTRICT`). When the rates cannot be had at all, every rule drops out instead, named in
`engine_error`: say "no rate today" on your screen. To see a price now, from a project with this package installed:

```bash
php vendor/hogansdesign/logictapcraft-sources/examples/exchange-rates/live.php 1250 MXN
```

<!-- audience: adopter -->
## Wire it in

In your `logictapcraft.config.php`, name it in `sources`. It takes no settings, and needs no timer:

```php
'sources' => ['rates' => []],
```

The front file has it now, and an app of your own registers it as [the weather](weather-alerts.md#wire-it-in) is. Named there, it already
[lets a bank that is down rest](#let-a-bank-that-is-down-rest). Or make it yourself, over a cache that outlives a request:

```php
$dataSources = new DataSourceService($logger, $cache);
$dataSources->register(new ExchangeRatesSource());
```

**It is also the shortest source to copy for one of your own:** [one class](../src/ExchangeRates/ExchangeRatesSource.php) holds the call, what
came back made into JSON, and how long it is kept.

| | |
|---|---|
| Needs | PHP 8.4, its curl extension, a cache that outlives a request, and a host allowed to reach `https://www.ecb.europa.eu`. No key |
| Kept in your cache, and nowhere else | One answer for each currency you price in, until the day (UTC) is over |
| The bank is down | Whoever asks waits up to 5 seconds (`TIMEOUT`, in [a class of yours](#wait-longer-or-less) that extends it), and the next to ask tries again, unless you [let it rest](#let-a-bank-that-is-down-rest). Until it answers, the rules that read it drop out, and a `RESTRICT` so dropped blocks nothing |

### Wait longer, or less

To change `TIMEOUT`, extend the class. The config's `rates` takes no settings, a `class` included, so leave `rates` out of `sources` and register your class yourself,
in the `sources:` of Tapcraft's [front file](https://github.com/HogansDesign/logictapcraft/blob/main/docs/reference/php-config.md#switch-it-on) or with your own
`DataSourceService`. Its namespace is yours, and Composer must be able to load it:

```php
namespace App\Tapcraft;

use LogicTapcraft\Sources\ExchangeRates\ExchangeRatesSource;

final class OurRates extends ExchangeRatesSource
{
    public const int TIMEOUT = 2;
}
```

### Let a bank that is down rest

While the bank is down, everyone who asks waits those 5 seconds. Give the source a `RestingHttp`, and after one failure the bank is
left alone for a minute: whoever asks meanwhile is told at once that the rates can't be had, and the first to ask after it tries again.

```php
$dataSources->register(new ExchangeRatesSource(new RestingHttp(new Breaker($cache))));
```

It is `LogicTapcraft\Sources\RestingHttp`, over Tapcraft's own `LogicTapcraft\DataSources\Common\Breaker`, in the same cache. For another
length, `new RestingHttp(new Breaker($cache), seconds: 30)`. The cost: when the bank comes back, your
rates may follow up to a minute later. A currency the bank doesn't list is no failure, and rests nothing.

<!-- /audience -->
## What to know before you rely on it

- **These are reference rates, not a price anyone will trade at.** The ECB publishes them for information, and
  [strongly discourages using them for transactions](https://www.ecb.europa.eu/stats/policy_and_exchange_rates/euro_reference_exchange_rates/html/index.en.html).
  What your bank pays you will differ. Whether to invoice at this rate is yours to decide.
- **Name the bank where you show its rates:** it lets anyone use them free, and asks to be credited as the source.
- **Keep the rate with the invoice.** Tomorrow's will be another.
- **The bank sets them about 16:00 its own time on working days.** Whoever asks earlier gets the last working day's, for the rest of the
  day; on a weekend, Friday's. `rates.date` says which.
- **Not every currency is there.** Panama's balboa is not, for one: `exists` stops on one the bank doesn't list; any other operator drops out.
- **A rule's path is fixed text:** each currency you invoice in is a rule of its own.
