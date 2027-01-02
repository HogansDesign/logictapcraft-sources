<!-- audience: adopter, author · depth: guide -->
<!-- summary: US car recalls by make, model and year: what a rule reads, worked rules, wiring it in, its limits -->
# Car recalls

_Last updated: 2026-12-30 15:14:59 CST_

One of the [Tapcraft Sources](../README.md), which says how to install them.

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
| Warn of more than you accept | `recalls.Ford_F_150_2021.all` | `num_<=` | `["{{ shop.recalls_limit }}"]` | `WARN` |

**Its worked rules,** `LTC_NHTSA_RECALLS · CHECK_OUT`, five of them with their cases in
[`fixtures/car-recalls/`](../fixtures/car-recalls/), check a 2024 Subaru Outback on its way out by its own paths
(`recalls.Subaru_Outback_2024.do_not_drive`), and nothing beside the answer. The first checks a key every answer holds,
`recalls.updated_at` (`exists`, `RESTRICT`). A do-not-drive recall keeps it in the lot; a park-outside one warns. When the recalls
cannot be had at all, every rule drops out instead, named in `engine_error`. A car of yours is a rule of its own. To see two cars now, from a project with this package installed:

```bash
php vendor/hogansdesign/logictapcraft-sources/examples/car-recalls/live.php
```

<!-- audience: adopter -->
## Wire it in

1. In your `logictapcraft.config.php`, name it in `sources`, with your cars:

   ```php
   'sources' => [
       'recalls' => ['cars' => ['Ford | F-150 | 2021', 'Subaru | Outback | 2024']],
   ],
   ```

2. Run the refresh from a timer of its own, a few times a day: `vendor/bin/logictapcraft-sources refresh logictapcraft.config.php recalls`.
3. The front file has it now; an app of your own registers it as [the weather](weather-alerts.md#wire-it-in) is. A tap loads it as `recalls`, with the car as its key:
   `Ford_F_150_2021`, or several with commas between.
   In the browser, load it with `logicTapcraft.load('recalls', 'Ford_F_150_2021', { cache: false })`: without that, the page keeps the first answer for as
   long as it is open, its `is_stale` as it was then.

| | |
|---|---|
| Needs | What [the weather](weather-alerts.md#wire-it-in) needs, and a host allowed to reach `https://api.nhtsa.gov` and `https://vpic.nhtsa.dot.gov`. No key |
| Kept in your cache, and nowhere else | Each car: fresh for a day, then `is_stale`, then gone at 3 days. Change it with a constant of your class: `FRESH_FOR`, `KEEP_FOR` |
| NHTSA is down | The last good copy stands until it is 3 days old. Then the rules that read it drop out, and a `RESTRICT` so dropped blocks nothing: say "recalls not checked" on your screen |

### A class of your own

To change how long a copy is kept, or anything else its class says, extend it, and name your class in the config:
`'recalls' => ['class' => OurRecalls::class]`. It may name your cars itself, and then the config need not:

```php
namespace App\Tapcraft;

use LogicTapcraft\Sources\CarRecalls\CarRecallsSource;

final class OurRecalls extends CarRecallsSource
{
    public const array CARS = ['Ford | F-150 | 2021', 'Honda | Civic | 2024'];
    public const int KEEP_FOR = 172800;
}
```

Its namespace is yours. Composer must be able to load it, and the config names it whole: `\App\Tapcraft\OurRecalls::class`.

<!-- /audience -->
## What to know before you rely on it

- **A recall is of a model and year, never of your very car.** It may cover only some of them, and it stays on record after a car is
  repaired. To look up one car, enter its VIN at [nhtsa.gov/recalls](https://www.nhtsa.gov/recalls).
- **A car is named as NHTSA names it.** One it doesn't know is never read as having no recall: its refresh fails, and your log says which.
- **A hybrid may be filed apart,** as `Toyota | Camry Hybrid | 2025` is. When a name finds no recall and a longer one does, its refresh
  fails and, with `debug` on in your config, your log gives the longer name. When both have some, each counts its own: name both.
- **US only.** The recalls are NHTSA's, and their use is yours to judge: this is not a safety system.
