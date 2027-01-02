# Changelog

Every change to this package an adopter would notice, newest first. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the versions follow
[Semantic Versioning](https://semver.org/spec/v2.0.0.html): below 1.0, any release may change what you
rely on, and says so here.

## [Unreleased]

## [0.2.0-beta.12] - 2027-01-02

### Changed

- **The log names the setting that is wrong, with `debug` off too.** A source that can't be set up was named alone, with the exception's class; now its setting is named beside
  it (`"setting":"sources.weather.counties"`), never its value. What refuses it is `Backend\SettingRefused`, an `InvalidArgumentException` as before, with the name in `$setting`.
- **`seed` says why it added nothing for `exploited`:** its starter rules read `review`, which is there once you give it a `list`.

- **A `class` Composer can't load is refused as one that can't be found.** It was said not to extend the source, which sent you looking in the wrong place.
- **`refresh` and `seed` say when the config file isn't there,** and to give a timer its whole path. They printed only how to call them.

### Fixed

- **`'class' => null` is refused, by name.** It was read as no class given, though nothing in `sources` is meant to be guessed. Take the line out.
- **The known-exploited page says which names its example knows,** eighteen of them, and where to name your own: your config's `products`, never the example, which an update writes over.
- **The pages say how to change `TIMEOUT` for the exchange rates and the respiratory illness:** register your class yourself. The config takes no `class` for those two, and refuses one.
- **The peso rule stops when there is no rate for pesos.** Worked rule 2 of `LTC_ECB_RATES · INVOICE` asked `num_>` `[0]`, which drops out when the bank lists no such rate, so the
  `RESTRICT` blocked nothing. It asks `exists` now. If you took a copy, change its operator and clear its criteria.
- **The known-exploited example judges again.** `examples/known-exploited/live.php` looked for its rules where they no longer are, so it said `ok` to everything, software with a flaw
  attackers are using included, and exited `0`. **If you ran it on your own list, run it again.** With no rules to judge by, it now stops with `2`.
- **The configs we print ask for what the starter rules read:** Williamson county, Ketorolac, the 2024 Outback, and a `list` for `exploited`. Without them those rules dropped out, `RESTRICT`s
  among them. If you copied one and use our rules, add what is missing.
- **`seed` ends in one line and `2` when your rule store can't be opened** (MySQL is down, say), not in a stack trace.
- **The pages say when your log gives the name to use:** with `debug` on.

## [0.2.0-beta.11] - 2026-12-29

### Changed

- **The README says what Logic Tapcraft is in its new words:** tap your code once, where something gets decided, and what gets checked there is a list you can read, test, count and
  change. No source changed.

## [0.2.0-beta.10] - 2026-12-29

### Changed

- **Needs Tapcraft `0.2.0-beta.9` or later.** Upgrade the two together.

## [0.2.0-beta.9] - 2026-12-29

### Changed

- **One source set up wrong costs itself alone.** Give `TapcraftSources::of()` your logger (`logger:`) and it names each source it can't set up there, and answers the
  rest; with none, the first is thrown, as before. Tapcraft's front file gives it one: copy its `tapcraftSources` line again if you have a copy.
- **`vendor/bin/logictapcraft-sources` does the rest too.** It names a source that is set up wrong, refreshes or seeds the others, and exits `1`; it refused them all
  with `2`. Asked for one source by name, it no longer fails for a mistake in another. Asked for `review`, it names what is wrong with `exploited`, which sets it up.
- **A class of yours that keeps a copy for less time than it is fresh is refused as it is set up,** by name; it used to stop the whole `refresh`.
- **The README opens with why there are sources at all:** what happens outside your business can help you decide what happens inside it, whatever your industry.
- **Your name goes by what you bring:** `CONTRIBUTING.md` promises that when your pull request is brought into Tapcraft Sources, that release's
  changelog names you on its line, unless you'd rather not be.

## [0.2.0-beta.8] - 2026-12-27

### Changed

- **Needs Tapcraft `0.2.0-beta.8` or later.** Upgrade the two together.

## [0.2.0-beta.7] - 2026-12-27

### Added

- **One config for everything.** Name the sources you want in the `logictapcraft.config.php` you already have, each with its settings:
  `'sources' => ['recalls' => ['cars' => ['Ford | F-150 | 2021']], 'rates' => []]`. They use the cache, the log and the rule store named there, and
  `refresh` and `seed` read the same file. `backend/TapcraftSources.php` builds them, starter code to use or copy.
- **Start from our rules, with one command.** `vendor/bin/logictapcraft-sources seed logictapcraft.config.php` adds each source's starter rules to your own
  rule store, named as yours (`NWS_ALERTS`, without our `LTC_`) and switched off. It only adds: a set that already holds a rule is left as it is.
  The store is the one your config's `rules` names.
- **Name your counties, medicines, cars or software without writing a class.** Give them where you make the source:
  `new CarRecallsSource($shelf, cars: ['Ford | F-150 | 2021'])`, or `counties:`, `medicines:`, `products:` for the others. A class of yours that names them
  in its constant works as before.
- **Each source's tests ship, PHP and JavaScript,** in `tests/`, to copy with the source when you make it your own. None calls a provider.

### Changed

- **Each source's rules are in `fixtures/<source>/`, in place of `examples/<source>/rules/`.** `examples/` keeps the scripts that read a source live. If a
  script of yours names the old path, change it.
- **Needs Tapcraft `0.2.0-beta.7` or later,** whose data source check these tests use.

- **The exchange rates' worked rule on a recent rate explains itself more plainly:** the ECB doesn't set rates every day, so a few days old
  is normal, and five covers its longest gap. What the rule checks is as it was.

### Removed

- **`sources.config.php`, and the four class templates beside it (`OurWeather`, `OurShortages`, `OurRecalls`, `OurExploited`).** Your
  `logictapcraft.config.php` says it all, and `refresh` and `seed` read nothing else. To move:
  1. Name each source you use in its `sources`, with the counties, medicines, cars or software you ask about, and for the weather your `contact`. To
     keep a class of yours, name it: `'weather' => ['class' => OurWeather::class, 'contact' => 'YourApp (you@example.com)']`.
  2. Say in its `cache` and `log` where the copies and the log go. Copies you have now are not read from there: refresh once.
  3. In your app, register what `TapcraftSources::of($stores)` gives, in place of the sources your old file listed. The front file does it for you.
  4. Point your timers at it: `vendor/bin/logictapcraft-sources refresh logictapcraft.config.php weather`. Then delete `sources.config.php`.

## [0.2.0-beta.6] - 2026-12-24

### Added

- **`RestingHttp`: leave the ECB or the CDC alone for a minute once it fails.** While one is down, everyone who asks for the exchange rates
  or the respiratory illness waits for it, up to 5 seconds each. Give the source a `RestingHttp` where you register it, and once one
  request has failed, the rest of that minute's are told at once. Opt-in: nothing changes until you do.

### Fixed

- **The links at the foot of this file lead only to versions published here.** One that never was led to a missing page.
- **A CVE record whose versions are not a list is `unclear`.** It could read as not affected, or stop the review with an error.
- **A weather alert that names no county fails the refresh,** and the last good copy stands. It was left out without a word.
- **The weather page says what an old copy does with an alert that has no stated end:** it stops counting once its message expires, and
  `weather.is_stale` is `true`. Make a rule on `is_stale` a `RESTRICT` where that matters.
- **Each source's page shows the lines that register it,** and the known exploited flaws' page says what `$exploited` is.
- **A weather alert is never dropped without a word because of its county codes.** One issued for a whole state counted in no county
  and not for the state; it now counts in every county. One for a county the weather service's own list lacks was left out, so the
  county read `0`; the refresh now fails, the code in your log, and the last good copy stands.
- **When the list of your own software can't be read, the Practice Lane no longer blames CISA.** `StackReviewSource` says its file is what
  failed, and with the next Tapcraft the cause is in your log.
- **Exchange rates cut off on their way are refused.** A file that ended between two rates was taken as whole, and the currencies after it
  were missing for the day.
- **One lost answer no longer costs a product its known-exploited refresh.** Each CVE record that fails is asked for once more, and one that
  fails twice is named in your log.

## [0.2.0-beta.5] - 2026-12-23

### Changed

- The repository's own pull request check now also serves our private copy, where a release is tried first. Nothing you
  install or run changes.

## [0.2.0-beta.4] - 2026-12-23

### Changed

- **Questions have a place of their own:** Tapcraft's Discussions on GitHub, for both packages, or support@hogansdesign.net as before. The
  README opens with a welcome that leads there, and an issue is for a bug, a wrong number or a source you'd like.

### Fixed

- **A drug shortage is never read as none because of how you named the medicine.** `Ketorolac | Injection`, its salt left out, or
  `Ketorolac Tromethamine | Injection, Solution`, a longer form than the FDA's list uses, answered `current: 0` while the list held 25
  packages in shortage. Its refresh now fails, and your log gives the listed name to use. After you update, read your log once: a
  medicine it names has been answered as well supplied.
- **The weather page's first step works as printed:** it names `COUNTIES`, which the class reads; `STATES` stopped it with an error.
- **Each source's page gives its own refresh command, naming the source.** The weather's, every five minutes, named none, so it asked every
  provider in your file each time: with a few medicines, past the FDA's 1,000 questions a day. If your timer names no source, give each its own.
- **Each page says how to load its source in the browser:** with `{ cache: false }`. Without it a page left open keeps its first answer, and
  `is_stale` never turns true. If yours stay open, add it.

## [0.2.0-beta.3] - 2026-12-21

### Changed

- **No change to the package since 0.2.0-beta.2,** which was never published: this is the first release with what it lists.

## [0.2.0-beta.2] - 2026-12-21

### Added

- **The day's exchange rates** (`ExchangeRates\ExchangeRatesSource`): price in your currency, and show or invoice in your customer's.
  Ask for `USD`, and your rules and your screens read what a dollar is worth in 29 other currencies, as `rates.MXN`, from the European
  Central Bank. One class is the whole integration, with no feed and no timer: the first to ask each day waits for the bank, and
  everyone after reads your cache. Three worked rules come with it (`LTC_ECB_RATES · INVOICE`). It needs no key.
- **Flu, COVID-19 and RSV by US state** (`RespiratoryIllness\RespiratoryIllnessSource`): ask for `Texas`, and your rules read the
  share of its emergency room visits that are each, as `illness.flu.percent`, beside last week's and the nation's, from the CDC. One
  rule works in every state. One class with no feed, as the exchange rates. A state that did not report reads as blank, never zero.
  Five worked rules come with it (`LTC_CDC_ILLNESS · CHECK_IN`). It needs no key.

### Changed

- **Each source has a page of its own,** in `docs/`, and the README lists them, one line each.
- **A source in your config may have no feed:** the refresh command says there is nothing to refresh for it, and goes on.

## [0.2.0-beta.1] - 2026-12-21

### Added

- **`HttpGet`, the one request every feed asks for:** give a feed your own (your HTTP client behind it, a proxy, a recorded
  answer in a test) by implementing it. `Http`, the one that reaches the network, implements it, and stays every feed's default.
- **The software flaws attackers are using, held to the versions you run** (`KnownExploited\KnownExploitedSource`): CISA's catalog of known
  exploited vulnerabilities, with the affected versions read from each flaw's CVE record, for your rules to read as
  `exploited.php.affecting`; each flaw's name, the day CISA listed it and whether ransomware uses it are there for a person
  (`flaws`). Extend it, name your software in one constant, and run the refresh from a timer. It needs no key.
- **Your own software, held to the flaws attackers are using** (`KnownExploited\StackReviewSource`): a JSON file of what you run,
  read beside the catalog for your rules as `review.affecting`; asked for several, it reports on each. It only reads. Four worked
  rules come with it, and `examples/known-exploited/live.php` runs them on your own list in one command.
- **Every source is ready to tap now from the Practice Lane** (`TapcraftSourceInterface`, from Logic Tapcraft; the known exploited flaws through `StackReviewSource`, the list beside them): register one, and the
  Practice Lane offers it by its provider (NWS, FDA, NHTSA, CISA). A pick opens its worked rules in a sandbox, read only, on what
  it answers now and a sample made from it (or, with no cache given to the lane, imports them as copies). Opt-in: a source you don't register changes nothing. The README's *Ready to tap* says
  where each part is yours to change: what it asks for, how fresh it stays, its cache, its rules, and the sample.

### Changed

- **Install 0.2 with `^0.2@beta`, beside Logic Tapcraft 0.2:** the two go together by their first two numbers, so a project on
  `^0.1@beta` stays on 0.1 of both until you raise both lines.
- **A name with an accent keys its rules by its plain letters:** Doña Ana is `Dona_Ana`, never `Do_a_Ana`; medicines and cars
  the same (`PathKey`).
- **The refresh command fills the Shelf each source reads** (`shelf()`), never one built beside it from the config's cache.
- **Every source extends Logic Tapcraft's `ShelvedSourceBase`:** what they did alike is written once there. Your class still sets
  its constants (`COUNTIES`, `FRESH_FOR`, …) as before; a copy not kept still fails the whole answer, its message naming the copy.
- **Weather names its counties, not just its states:** `WeatherAlertsSource::COUNTIES`, such as `['TX' => ['Travis', 'Hays']]`,
  at least one county in at least one state, replaces `STATES`. It answers the counties you name, so its answer stays small; a
  county you don't name is not in it, and a rule on it drops out, as does one on a county the weather service doesn't list
  (misspelled, say), so it never reads as quiet. A state's own counts are still the whole state's. Rename the constant in your
  class, and name your counties.
- **Every worked set reads its source's answer itself, by its own paths, and starts with a key every answer holds** (`exists`,
  `RESTRICT`: an answer without it stops the set). Weather's `LTC_NWS_ALERTS · APPROVAL` is eleven rules on Travis, Hays and
  Williamson counties (`weather.TX.Travis.severe`); drug shortages' `LTC_FDA_SHORTAGES · ORDER` five on ketorolac injection;
  car recalls' `LTC_NHTSA_RECALLS · CHECK_OUT` five on the 2024 Subaru Outback; the known exploited flaws' first rule checks
  `review.is_read` is there, then holds its old check as sub-rule 1.1. No `site`, `job`, `order`, `shortage`, `trip` or
  `recall` is made beside an answer, and `sample()` adds nothing. A source that cannot be had drops every rule that reads it, named in `engine_error`:
  say so on your screen. The weather's set opens in the Practice Lane now: a whole state's answer could be too big for its
  sandbox.
- **Requires Logic Tapcraft 0.2:** `TapcraftSourceInterface` is Tapcraft's, new in 0.2, so the two move to 0.2 together.
  Upgrade both with one command, as always.
- **Each worked set is under a type of its own.** Weather is `LTC_NWS_ALERTS · APPROVAL` (a crew sent out to three counties),
  drug shortages `LTC_FDA_SHORTAGES · ORDER` (a clinic's order), car recalls `LTC_NHTSA_RECALLS · CHECK_OUT` (a company car going
  out), and the known exploited flaws `LTC_CISA_EXPLOITED · REVIEW`. They replace the `TRIP · FINALIZE`,
  `ORDER · SUBMIT`, `CAR · CHECK_OUT` and `STACK` sets: a copy of those you have kept goes on working as it is.

### Fixed

- **Weather: an alert whose start or end the National Weather Service sends as anything but a time fails the refresh**, and the
  last good copy stands. It was read as already over (or never begun), so its county read `0` and a rule that stops on a severe
  alert let the job through.

## [0.1.0-beta.2] - 2026-12-20

### Added

- **Where to ask, and what the sources do on your network:** `SECURITY.md` says what they send, what they keep and where, and how to report a
  vulnerability privately; the README says where to ask a question or for a source you'd like.

## [0.1.0-beta.1] - 2026-12-20

### Added

- **Weather alerts by US state and county** (`WeatherAlerts\WeatherAlertsSource`): the National Weather Service's alerts in
  effect now, counted by severity and by type, and those on their way, for your rules to read as `weather.TX.alerts` or `weather.TX.Travis.severe`. Extend it, name
  your states in one constant, and run the refresh from a timer.
- **US drug shortages** (`DrugShortages\DrugShortagesSource`): for each medicine you name, how many of its packages the FDA lists in a
  shortage now, still in supply, or being given up, for your rules to read as `shortages.Lorazepam_Injection.current`. Extend it, name your
  medicines in one constant, and run the refresh from a timer. It needs no key.
- **US car recalls** (`CarRecalls\CarRecallsSource`): for each make, model and year you name, how many safety recalls are on
  record, how many say not to drive it, and how many to park it outside, for your rules to read as `recalls.Ford_F_150_2021.do_not_drive`.
  Extend it, name your cars in one constant, and run the refresh from a timer. It needs no key.

[Unreleased]: https://github.com/HogansDesign/logictapcraft-sources/compare/v0.2.0-beta.12...HEAD
[0.2.0-beta.12]: https://github.com/HogansDesign/logictapcraft-sources/releases/tag/v0.2.0-beta.12
[0.2.0-beta.11]: https://github.com/HogansDesign/logictapcraft-sources/releases/tag/v0.2.0-beta.11
[0.2.0-beta.10]: https://github.com/HogansDesign/logictapcraft-sources/releases/tag/v0.2.0-beta.10
[0.2.0-beta.6]: https://github.com/HogansDesign/logictapcraft-sources/releases/tag/v0.2.0-beta.6
[0.2.0-beta.4]: https://github.com/HogansDesign/logictapcraft-sources/releases/tag/v0.2.0-beta.4
[0.2.0-beta.3]: https://github.com/HogansDesign/logictapcraft-sources/releases/tag/v0.2.0-beta.3
[0.2.0-beta.1]: https://github.com/HogansDesign/logictapcraft-sources/releases/tag/v0.2.0-beta.1
[0.1.0-beta.2]: https://github.com/HogansDesign/logictapcraft-sources/releases/tag/v0.1.0-beta.2
