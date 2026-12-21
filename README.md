<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
# NIS2 Cockpit

Register, security measures and an incident clock for NIS2 in your own Nextcloud

[![Licence: AGPL-3.0-or-later](https://img.shields.io/badge/licence-AGPL--3.0--or--later-blue)](LICENSE)
[![GitHub release](https://img.shields.io/github/v/release/nexthostingdotnet/nis2cockpit)](https://github.com/nexthostingdotnet/nis2cockpit/releases)
[![Nextcloud 34–35](https://img.shields.io/badge/Nextcloud-34%E2%80%9335-0082c9)](https://apps.nextcloud.com/apps/nis2cockpit)

- App Store: https://apps.nextcloud.com/apps/nis2cockpit
- Website: https://nexthosting.net/en/apps/nis2-cockpit
- Licence: AGPL-3.0-or-later
- Nextcloud: 34–35
- The free version sends nothing to us ([what the licence check sends](#what-the-licence-check-sends)).

App for Nextcloud by Nexthosting (nexthosting.net).

The cockpit helps an organisation keep its NIS2 work in one place: a register of systems, service providers and
risks, the risk management measures (with owner, due date and evidence), an incident clock that shows which report is
due when, an emergency handbook and an activity log. It is a working tool, not a certification: it does not decide
whether an organisation falls under NIS2 and it does not submit reports – reports go through the reporting channel of
the authority.

## Free and Plus

The free features work without any connection to Nexthosting: register, measures, incident clock with the EU
reference profile (24 h / 72 h / 1 month), emergency handbook (edit, print, encrypted offline copy), activity log,
JSON export and notifications before deadlines.

Plus is a paid subscription and is unlocked with a key (Administration settings → NIS2 Cockpit → Plus). A 30-day
trial can be started there as well. Plus adds maintained content, signed by Nexthosting and fetched once a day:
country deadline profiles with reporting aids, a catalogue of measures, emergency handbook templates and the
checklist for the Austrian self-declaration. Plus also adds the 72-hour clock for personal data breaches (GDPR),
the report for management and the yearly handbook review. Without Plus, everything already entered stays readable,
editable and exportable; the built-in basic content applies.

Plus has three plans, chosen by company size: up to 50 employees with up to 3 people with a role, up to 250
employees with up to 10 people with a role, and more than 250 employees with no limit. People with a role are the
members of the groups that may edit the cockpit, each person counted once; read-only access (for example for
management) and administrators outside these groups do not count. The admin settings show how many people have a role.
If there are more than the plan allows (for example after switching to a smaller plan, or because a group grew),
nothing is blocked: the settings show a warning, and the editing groups cannot be changed so that more people get a
role. The free features have no limit.

### What the licence check sends

Without a key and without a trial this app sends nothing to us. With a key or trial it checks once a day with
lizenz.nexthosting.net (server in Germany) and sends only the key, a non-reversible identifier of this Nextcloud,
the address of this Nextcloud (host and path, in plain text, shown in your customer account), the app and Nextcloud
versions and a random number. The web server log keeps the IP address shortened for at most 7 days; the licence
database stores only a checksum of the shortened network (at most 30 days, for trials 12 months). When the trial starts it additionally sends a hash of the
address only. The licence check never sends: content, files, user names, email addresses, user counts. If our server cannot be reached,
Plus keeps working for 14 days. If Plus ends, all data stays readable and exportable.

With Plus the app also fetches the maintained content once a day. The requests use the same fields plus the package name and
the version the app already has. Your list of systems and software is never sent; the comparison with the security warnings
runs only in this Nextcloud.

### Diagnostic report and anonymous usage statistics

Both are in the administration settings of the app (Nextcloud administrators only).

- **Diagnostic report:** a text report for support with versions, settings, background jobs and recent errors of this
  app. Names, email and web addresses, paths, contents, passwords and keys are removed. It is only shown in the
  browser to copy or download; nothing is sent automatically.
- **Anonymous usage statistics:** off by default; nothing is sent unless an administrator switches it on. "Show
  example" shows the exact data. When on, at most once a week: a random identifier created only for this (not
  derived from this Nextcloud, its address or a key; renewable), app and version, main versions of Nextcloud and PHP,
  database type, default language, Plus yes/no, the number of users and of objects of the app only as a rough range
  (for example 11-50) and which functions are set up (yes/no). Our server does not store the IP address and deletes
  the data after 13 months. Switching off stops the sending at once and deletes the identifier.

## Development

```
npm ci && npm run build        # frontend
composer install               # PHP tools (psalm, php-cs-fixer, phpunit in vendor-bin/)
composer test:unit && composer psalm && composer cs:check
npm run lint && npm run typecheck && npm test
```

Support: support@nexthosting.net
