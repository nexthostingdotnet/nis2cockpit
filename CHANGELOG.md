# Changelog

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
