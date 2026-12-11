<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
// Gemeinsamer Stil der Druckseiten (Bericht, Notfallhandbuch). Kein Skript, keine externen Quellen.
?>
<style>
	:root { --text: #1b2330; --leise: #5b6676; --linie: #d9dee5; --akzent: #0f5c8c; --warn: #9a3412; --gut: #166534; }
	* { box-sizing: border-box; }
	body { margin: 0; font: 11pt/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: var(--text); background: #f3f5f8; }
	main { max-width: 860px; margin: 24px auto; background: #fff; padding: 48px 56px; border-radius: 6px; box-shadow: 0 1px 3px rgba(0,0,0,.08); }
	header.kopf { border-bottom: 3px solid var(--akzent); padding-bottom: 16px; margin-bottom: 28px; }
	header.kopf .marke { font-size: 9pt; letter-spacing: .08em; text-transform: uppercase; color: var(--akzent); font-weight: 600; }
	h1 { font-size: 22pt; line-height: 1.2; margin: 6px 0 4px; }
	h2 { font-size: 13pt; margin: 28px 0 10px; padding-bottom: 4px; border-bottom: 1px solid var(--linie); page-break-after: avoid; }
	h3 { font-size: 11pt; margin: 18px 0 6px; page-break-after: avoid; }
	.leise { color: var(--leise); }
	.klein { font-size: 9pt; }
	table { width: 100%; border-collapse: collapse; margin: 6px 0 12px; font-size: 10pt; }
	th, td { text-align: left; padding: 6px 8px; border-bottom: 1px solid var(--linie); vertical-align: top; }
	th { font-weight: 600; color: var(--leise); font-size: 9pt; text-transform: uppercase; letter-spacing: .03em; }
	td.zahl, th.zahl { text-align: right; font-variant-numeric: tabular-nums; }
	.kacheln { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin: 10px 0 6px; }
	.kachel { border: 1px solid var(--linie); border-radius: 6px; padding: 10px 12px; }
	.kachel b { display: block; font-size: 18pt; line-height: 1.1; }
	.kachel span { font-size: 9pt; color: var(--leise); }
	.balken { height: 8px; background: #eef1f5; border-radius: 4px; overflow: hidden; display: flex; min-width: 120px; }
	.balken i { display: block; height: 100%; }
	.b-umgesetzt { background: #2f855a; } .b-in_arbeit { background: #d69e2e; } .b-offen { background: #c53030; } .b-nicht_anwendbar { background: #a0aec0; }
	.warn { color: var(--warn); font-weight: 600; }
	.gut { color: var(--gut); }
	.vorbehalt { margin-top: 32px; padding: 12px 14px; background: #f7f9fb; border-left: 3px solid var(--linie); font-size: 9pt; color: var(--leise); }
	.unterschrift { display: grid; grid-template-columns: 1fr 1fr; gap: 40px; margin-top: 48px; }
	.unterschrift div { border-top: 1px solid var(--text); padding-top: 4px; font-size: 9pt; color: var(--leise); }
	pre.text { white-space: pre-wrap; font: inherit; margin: 0; }
	ul.liste { margin: 4px 0 10px 18px; padding: 0; }
	ul.liste li { margin: 2px 0; }
	ul.haken { list-style: none; margin: 4px 0 10px; padding: 0; }
	ul.haken li { padding-left: 22px; position: relative; margin: 3px 0; }
	ul.haken li::before { content: ""; position: absolute; left: 0; top: 3px; width: 12px; height: 12px; border: 1.5px solid var(--text); border-radius: 2px; }
	.drucken { position: fixed; right: 20px; top: 20px; }
	@media print {
		body { background: #fff; }
		main { margin: 0; padding: 0; box-shadow: none; max-width: none; }
		.nicht-drucken { display: none !important; }
		@page { margin: 18mm 16mm; }
		section { page-break-inside: auto; }
		tr { page-break-inside: avoid; }
	}
</style>
