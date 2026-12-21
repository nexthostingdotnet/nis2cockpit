# Changelog

## 0.3.0 – 2026-12-21

- New (Plus): security warnings for your systems. List the software you use (vendor, product, optional version), and the cockpit compares it with current security warnings from CISA (actively exploited vulnerabilities), ENISA (EU Vulnerability Database) and BSI CERT-Bund. The list of warnings comes signed with the daily content update; the comparison runs only in your Nextcloud, and your software list is never sent anywhere.
- Each match shows severity, source, date, a link to the original warning and whether the vulnerability is actively exploited. Set it to "Not affected" or "Done", add a note, or create a measure from it with one click.
- Notifications: one per new match that is actively exploited or rated critical or high, to the person responsible for the system (otherwise to everyone who can edit). Many new matches at once arrive as one summary. No emails.
- Without Plus the software list and earlier matches stay available; new matches need Plus.
- The JSON export now contains the software list and the matches.
- The list of matches starts with the last 12 months and can be filtered by period and software. Several matches can be set to a status in one step, with one note. Long lists load in parts.
- Comparison: model numbers and years after the product name no longer prevent a match ("FortiGate 60F"), and a product that starts with another vendor's name is found ("VMware ESXi" under Broadcom). If a source names a fixed version for each release branch, your own branch counts. Imprecise versions ("7.4") and years ("2019") never hide a warning.
- Software whose name does not occur in the list of warnings is marked, so a spelling mistake does not look like "no warnings". The same software can only be entered once per system.
- A new list is compared as soon as someone with editing rights opens the page.
- Small screens: tables in the register, the activity log, the organisation page and the security warnings turn into cards; the points of the Austrian self-declaration wrap. Register entries can be opened with the keyboard.
- The activity log names what was deleted (measures, register entries, handbook sections, software), not only its number.

## 0.2.1 – 2026-12-20

- Incidents: the next deadline is clearly readable in light and dark mode and shows a clock symbol, the time left and the due date together.
- Keyboard: incident titles are links, measures are buttons, and every reporting step can be opened and closed with the keyboard (screen readers announce whether it is open).
- Small screens: the overview tiles wrap, the link to the reporting channel moves below the profile, and the incident list switches to compact cards with title and deadline at the top. Nothing sticks out to the right any more.
- Admin settings: the access settings come first, with a one-line Plus status and a link "Plus and prices" at the top. The Plus section follows below. The number of people allowed by the plan updates right after starting the trial.

## 0.2.0 – 2026-12-19

- Start page (administrators only): after a few days of real use the app may show one quiet card offering the free 30-day trial of Plus, and later one asking for an honest rating in the Nextcloud App Store. At most one card per page view, each with "Later" and "Don't show again". No notification, no pop-up. They can be switched off on the Plus page ("Hints in this app (trial, rating)").
- Plus hints at locked functions: administrators get a link straight to the trial button of the Plus page; other users are asked to contact their administrator.
- Plus page: a line "In the trial: …" says what the trial includes, and a link "What has changed?" leads to the list of maintained content changes (CHANGELOG-INHALTE.md).
- README and App Store description: store link, website, licence and supported Nextcloud versions at the top.

## 0.1.2 – 2026-12-18

- Plus page: the result of an action (for example starting the trial) appears right below the status, no longer at the bottom of the page.
- Plus page: a free trial can be paused at most 5 times. The dialog for removing the key says so, and after the 5th time the page explains why the trial cannot be continued again.

## 0.1.1 – 2026-12-18

- Plus page: if you remove the key of a running free trial, you can continue the trial on the same Nextcloud until its original end date (button "Continue free trial"). The confirmation dialog says so.
- Plus page: when the free trial has already been used, the page says so and shows "Buy Plus" instead of the trial button.
- Plus page: the links "Buy Plus" and "Prices and plans" open the right shop page. The message after too many attempts no longer says "wait a minute".

## 0.1.0 – 2026-12-15

First version.

- Register of systems, service providers and risks.
- Risk management measures in ten areas with owner, due date, evidence and status.
- Incident clock: deadlines from the selected profile (EU reference profile built in), reporting aids with copy button,
  record of submission and reference, notifications before and after a deadline.
- Emergency handbook: contacts, texts and checklists, print view, encrypted offline copy (AES-256-GCM in the browser).
- Activity log and JSON export of all data.
- Access by groups (edit / read only).
- Plus plans limit the people with a role (members of the editing groups; read-only access does not count):
  3, 10 or unlimited. The admin settings show “x of y people with a role” and warn when the limit is exceeded;
  nothing is blocked. Without Plus there is no limit.
- Plus: maintained content packages (deadline profiles, catalogue of measures, handbook templates, Austrian
  self-declaration checklist), data breach clock (GDPR), report for management, handbook review.
- Languages: English, German (informal and formal), Polish, French, Italian, Spanish, Dutch, Danish.
