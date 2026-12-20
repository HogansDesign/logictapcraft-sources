# Changelog

Every change to this package an adopter would notice, newest first. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the versions follow
[Semantic Versioning](https://semver.org/spec/v2.0.0.html): below 1.0, any release may change what you
rely on, and says so here.

## [Unreleased]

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

[Unreleased]: https://github.com/HogansDesign/logictapcraft-sources/compare/v0.1.0-beta.2...HEAD
[0.1.0-beta.2]: https://github.com/HogansDesign/logictapcraft-sources/releases/tag/v0.1.0-beta.2
[0.1.0-beta.1]: https://github.com/HogansDesign/logictapcraft-sources/releases/tag/v0.1.0-beta.1
