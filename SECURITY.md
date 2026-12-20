# Security

_Last updated: 2026-12-20 12:50:34 CST_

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

- **They call out from one place,** your timer, over HTTPS, to the addresses the README names for each source. A tap never does.
- **They hold no key and ask for none.** What they send is the state, the medicine or the car you named and, for the weather, the
  application name and contact address you put in the config.
- **They keep what they download in your cache,** and nowhere else. Whoever can write to that folder can change what your rules read: keep
  it where your web server never serves it.
- **They don't vouch for the data.** It is the provider's, and what you decide with it is yours.
