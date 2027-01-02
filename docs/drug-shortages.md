<!-- audience: adopter, author · depth: guide -->
<!-- summary: US drug shortages by medicine: what a rule reads, worked rules, wiring it in, its limits -->
# Drug shortages

_Last updated: 2026-12-30 15:14:59 CST_

One of the [Tapcraft Sources](../README.md), which says how to install them.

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
[`fixtures/drug-shortages/`](../fixtures/drug-shortages/), check an order of ketorolac injection by its own paths
(`shortages.Ketorolac_Tromethamine_Injection.current`), and nothing beside the answer. The first checks a key every answer holds,
`shortages.updated_at` (`exists`, `RESTRICT`). An order of it while no maker has it stops; in shortage, it warns. When the list
cannot be had at all, every rule drops out instead, named in `engine_error`. A medicine of yours is a rule of its own. To see two medicines now, from a project with this package installed:

```bash
php vendor/hogansdesign/logictapcraft-sources/examples/drug-shortages/live.php
```

<!-- audience: adopter -->
## Wire it in

1. In your `logictapcraft.config.php`, name it in `sources`, with your medicines, each with its form:

   ```php
   'sources' => [
       'shortages' => ['medicines' => ['Lorazepam | Injection', 'Ketorolac Tromethamine | Injection']],
   ],
   ```

2. Run the refresh from a timer of its own, every six hours: `vendor/bin/logictapcraft-sources refresh logictapcraft.config.php shortages`. The FDA's
   list changes once a day, and on the weather's five minutes four medicines alone would pass its daily limit.
3. The front file has it now; an app of your own registers it as [the weather](weather-alerts.md#wire-it-in) is. A tap loads it as `shortages`, with the medicine as its key:
   `Lorazepam_Injection`, or several with commas between.
   In the browser, load it with `logicTapcraft.load('shortages', 'Lorazepam_Injection', { cache: false })`: without that, the page keeps the first answer for as
   long as it is open, its `is_stale` as it was then.

| | |
|---|---|
| Needs | What [the weather](weather-alerts.md#wire-it-in) needs, and a host allowed to reach `https://api.fda.gov`. No key |
| How many medicines | The FDA answers 1,000 questions a day to one address, and a medicine takes up to three: refreshed every six hours, about 80 |
| Kept in your cache, and nowhere else | Each medicine: fresh for a day, then `is_stale`, then gone at 3 days. Change it with a constant of your class: `FRESH_FOR`, `KEEP_FOR` |
| The FDA is down | The last good copy stands until it is 3 days old. Then the rules that read it drop out, and a `RESTRICT` so dropped blocks nothing: say "shortages not checked" on your screen |

### A class of your own

To change how long a copy is kept, or anything else its class says, extend it, and name your class in the config:
`'shortages' => ['class' => OurShortages::class]`. It may name your medicines itself, and then the config need not:

```php
namespace App\Tapcraft;

use LogicTapcraft\Sources\DrugShortages\DrugShortagesSource;

final class OurShortages extends DrugShortagesSource
{
    public const array MEDICINES = ['Lorazepam | Injection', 'Amoxicillin | Capsule'];
    public const int KEEP_FOR = 172800;
}
```

Its namespace is yours. Composer must be able to load it, and the config names it whole: `\App\Tapcraft\OurShortages::class`.

<!-- /audience -->
## What to know before you rely on it

- **A medicine is named as the FDA's list names it,** its salt and all: `Ketorolac Tromethamine | Injection`. One the FDA doesn't
  know is never read as well supplied: its refresh fails, and your log says which. So does one the list holds under a nearby name
  (`Ketorolac | Injection`, its salt left out, or `Ketorolac Tromethamine | Injection, Solution`): with
  [`debug`](https://github.com/HogansDesign/logictapcraft/blob/main/docs/reference/php-config.md) on, the log gives the name to use.
- **A form takes in the longer ones that start with it:** `Tablet` counts `Tablet, Extended Release` too.
- **A shortage is rarely every package.** Read `in_supply` beside `current` before you stop an order.
- **US only, and not medical advice.** The list is the FDA's, in the public domain, and the FDA asks that it not be relied on to
  make decisions about medical care. What your rules do with it is yours to judge.
