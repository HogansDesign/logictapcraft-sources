# Security

_Last updated: 2026-12-21 18:24:56 CST_

## Reporting a vulnerability

Report it privately, never in a public issue, either way:

- on GitHub, in the Tapcraft Sources repository's **Security** tab, **Report a vulnerability**;
- by email to **security@hogansdesign.net**.

Say what you found, the version, and how to reproduce it. The sources are kept by one maintainer: reports are
read and answered as time allows, and a confirmed issue is fixed in the next release.

## Supported versions

| Version | Fixed |
|---|---|
| The latest beta | yes |
| Anything older | no: take the latest |

## What these sources do, and don't

- **They call out over HTTPS,** only to the addresses each source's page in `docs/` names. Those with a feed do it from your timer, never
  from a tap. The exchange rates and the respiratory illness have no feed: the first tap of the day to need one asks the European
  Central Bank, or the CDC, itself, from your server, and your cache answers the rest.
- **They hold no key and ask for none.** What they send is the state (for the weather and the illness), the medicine or the car you named and, for the weather, the
  application name and contact address you put in the config. The exchange rates send nothing of yours, not even the currency.
- **They keep what they download in your cache,** and nowhere else. Whoever can write to that folder can change what your rules read: keep
  it where your web server never serves it.
- **They don't vouch for the data.** It is the provider's, and what you decide with it is yours.
