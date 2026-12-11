// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Verschlüsselte Offline-Kopie des Notfallhandbuchs. Alles passiert im Browser: Die Abschnitte werden als JSON mit
// AES-256-GCM verschlüsselt, der Schlüssel kommt aus dem Kennwort (PBKDF2-SHA-256, 600 000 Runden, zufälliges Salz).
// Ergebnis ist EINE HTML-Datei, die ohne Internet und ohne Nextcloud im Browser öffnet und nach Eingabe des Kennworts
// den Inhalt anzeigt (nur über textContent – kein HTML aus den Daten). Das Kennwort verlässt den Browser nie.
// Name der Einrichtung und Erstellungsdatum stehen nur im verschlüsselten Teil; der Klartext der Datei ist neutral.
// Eine Content-Security-Policy in der Datei verbietet jedes Nachladen und Senden.
import type { Abschnitt } from './typen.ts'

export const RUNDEN = 600000

function b64(bytes: Uint8Array): string {
	let s = ''
	for (const b of bytes) {
		s += String.fromCharCode(b)
	}
	return btoa(s)
}

function ausB64(s: string): Uint8Array {
	return Uint8Array.from(atob(s), (c) => c.charCodeAt(0))
}

async function schluessel(passwort: string, salz: Uint8Array, runden: number): Promise<CryptoKey> {
	const roh = await crypto.subtle.importKey('raw', new TextEncoder().encode(passwort), 'PBKDF2', false, ['deriveKey'])
	return crypto.subtle.deriveKey({ name: 'PBKDF2', hash: 'SHA-256', salt: salz as BufferSource, iterations: runden }, roh, { name: 'AES-GCM', length: 256 }, false, ['encrypt', 'decrypt'])
}

export interface Paket { v: 1, runden: number, salz: string, iv: string, daten: string }

export async function verschluesseln(klartext: string, passwort: string, runden = RUNDEN): Promise<Paket> {
	const salz = crypto.getRandomValues(new Uint8Array(16))
	const iv = crypto.getRandomValues(new Uint8Array(12))
	const k = await schluessel(passwort, salz, runden)
	const daten = new Uint8Array(await crypto.subtle.encrypt({ name: 'AES-GCM', iv: iv as BufferSource }, k, new TextEncoder().encode(klartext)))
	return { v: 1, runden, salz: b64(salz), iv: b64(iv), daten: b64(daten) }
}

/** Gegenstück zum Skript in der Datei (für Tests und zur Kontrolle direkt nach dem Erzeugen). */
export async function entschluesseln(p: Paket, passwort: string): Promise<string> {
	const k = await schluessel(passwort, ausB64(p.salz), p.runden)
	const klar = await crypto.subtle.decrypt({ name: 'AES-GCM', iv: ausB64(p.iv) as BufferSource }, k, ausB64(p.daten) as BufferSource)
	return new TextDecoder().decode(klar)
}

/** Feste Texte der Datei (Klartext, ohne Name der Einrichtung und ohne Datum) */
export interface Texte { titel: string, kennwort: string, oeffnen: string, falsch: string, rolle: string, name: string, vertretung: string, erreichbar: string, alternativ: string }

/** Verschlüsselter Inhalt: Titel mit Name der Einrichtung, Erstellungsdatum und die Abschnitte */
export interface KopieInhalt { titel: string, erstellt: string, abschnitte: Array<Pick<Abschnitt, 'typ' | 'titel' | 'inhalt'>> }

/** Mindestanforderung ans Kennwort: 12 Zeichen, mindestens 6 verschiedene, kein bloß wiederholtes Stück. */
export function kennwortGut(pw: string): boolean {
	const zeichen = [...pw]
	if (zeichen.length < 12 || new Set(zeichen).size < 6) {
		return false
	}
	for (let n = 1; n <= zeichen.length / 2; n++) {
		if (zeichen.length % n === 0 && zeichen.slice(0, n).join('').repeat(zeichen.length / n) === pw) {
			return false
		}
	}
	return true
}

const esc = (s: string) => s.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', '\'': '&#39;' })[c]!)

/** Die fertige HTML-Datei. Nur das verschlüsselte Paket und feste, neutrale Texte stehen im Klartext darin. */
export function htmlDatei(p: Paket, t: Texte, sprache: string): string {
	// Daten als JSON in einem <script type="application/json"> – „<“ maskiert, damit nichts den Block beenden kann
	const paket = JSON.stringify(p).replace(/</g, '\\u003c')
	const texte = JSON.stringify(t).replace(/</g, '\\u003c')
	return `<!DOCTYPE html>
<html lang="${esc(sprache)}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<meta http-equiv="Content-Security-Policy" content="default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'">
<title>${esc(t.titel)}</title>
<style>
body{margin:0;font:15px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:#1b2330;background:#f3f5f8}
main{max-width:860px;margin:32px auto;background:#fff;padding:40px 48px;border-radius:8px;box-shadow:0 1px 3px rgba(0,0,0,.08)}
h1{font-size:26px;margin:0 0 6px}h2{font-size:18px;margin:28px 0 8px;padding-bottom:4px;border-bottom:1px solid #d9dee5}h3{font-size:15px;margin:16px 0 4px}
form{display:flex;gap:8px;margin:20px 0}input{flex:1;font:inherit;padding:10px 12px;border:1px solid #b8c0cc;border-radius:6px}
button{font:inherit;padding:10px 18px;border:0;border-radius:6px;background:#0f5c8c;color:#fff;font-weight:600;cursor:pointer}
.leise{color:#5b6676;font-size:13px}.fehler{color:#9a3412;font-weight:600}
table{width:100%;border-collapse:collapse;font-size:14px}th,td{text-align:left;padding:6px 8px;border-bottom:1px solid #d9dee5;vertical-align:top}
pre{white-space:pre-wrap;font:inherit;margin:0}ul{padding-left:20px}
@media print{body{background:#fff}main{box-shadow:none;margin:0;padding:0}form{display:none}}
</style>
</head>
<body>
<main>
<h1 id="titel"></h1>
<p class="leise" id="erstellt"></p>
<form id="form"><input id="kennwort" type="password" autocomplete="off" required><button id="knopf" type="submit"></button></form>
<p class="fehler" id="fehler" hidden></p>
<div id="inhalt"></div>
</main>
<script type="application/json" id="paket">${paket}</script>
<script type="application/json" id="texte">${texte}</script>
<script>
(function () {
	var P = JSON.parse(document.getElementById('paket').textContent);
	var T = JSON.parse(document.getElementById('texte').textContent);
	function el(tag, text) { var e = document.createElement(tag); if (text !== undefined) { e.textContent = text; } return e; }
	function bytes(s) { return Uint8Array.from(atob(s), function (c) { return c.charCodeAt(0); }); }
	document.getElementById('titel').textContent = T.titel;
	document.getElementById('kennwort').setAttribute('placeholder', T.kennwort);
	document.getElementById('kennwort').setAttribute('aria-label', T.kennwort);
	document.getElementById('knopf').textContent = T.oeffnen;
	document.getElementById('form').addEventListener('submit', function (ev) {
		ev.preventDefault();
		var pw = document.getElementById('kennwort').value;
		var f = document.getElementById('fehler');
		crypto.subtle.importKey('raw', new TextEncoder().encode(pw), 'PBKDF2', false, ['deriveKey']).then(function (roh) {
			return crypto.subtle.deriveKey({ name: 'PBKDF2', hash: 'SHA-256', salt: bytes(P.salz), iterations: P.runden }, roh, { name: 'AES-GCM', length: 256 }, false, ['decrypt']);
		}).then(function (k) {
			return crypto.subtle.decrypt({ name: 'AES-GCM', iv: bytes(P.iv) }, k, bytes(P.daten));
		}).then(function (klar) {
			f.hidden = true;
			document.getElementById('form').hidden = true;
			var d = JSON.parse(new TextDecoder().decode(klar));
			if (d && !Array.isArray(d)) {
				document.title = d.titel || T.titel;
				document.getElementById('titel').textContent = d.titel || T.titel;
				document.getElementById('erstellt').textContent = d.erstellt || '';
			}
			zeigen(Array.isArray(d) ? d : (d.abschnitte || []));
		}).catch(function () { f.textContent = T.falsch; f.hidden = false; });
	});
	function zeigen(abschnitte) {
		var ziel = document.getElementById('inhalt');
		abschnitte.forEach(function (a, i) {
			ziel.appendChild(el('h2', (i + 1) + '. ' + a.titel));
			var x = a.inhalt || {};
			if (a.typ === 'text') {
				ziel.appendChild(el('pre', x.text || ''));
			} else if (a.typ === 'kontakte') {
				var tab = el('table'), kopf = el('tr');
				[T.rolle, T.name, T.vertretung, T.erreichbar, T.alternativ].forEach(function (s) { kopf.appendChild(el('th', s)); });
				tab.appendChild(kopf);
				(x.eintraege || []).forEach(function (k) {
					var z = el('tr');
					[k.rolle, k.name, k.vertretung, k.erreichbar, k.alternativ].forEach(function (s) { z.appendChild(el('td', s || '')); });
					tab.appendChild(z);
				});
				ziel.appendChild(tab);
			} else {
				(x.gruppen || []).forEach(function (g) {
					if (g.titel) { ziel.appendChild(el('h3', g.titel)); }
					var ul = el('ul');
					(g.punkte || []).forEach(function (p) { ul.appendChild(el('li', p)); });
					ziel.appendChild(ul);
				});
			}
		});
	}
})();
</script>
</body>
</html>
`
}

/** Nur die Felder, die in die Kopie gehören. */
export function abschnitteFuerKopie(liste: Abschnitt[]): Array<Pick<Abschnitt, 'typ' | 'titel' | 'inhalt'>> {
	return liste.map((a) => ({ typ: a.typ, titel: a.titel, inhalt: a.inhalt }))
}

/** Klartext für die Verschlüsselung: Titel (mit Name der Einrichtung), Datum und Abschnitte. */
export function kopieInhalt(titel: string, erstellt: string, liste: Abschnitt[]): string {
	const inhalt: KopieInhalt = { titel, erstellt, abschnitte: abschnitteFuerKopie(liste) }
	return JSON.stringify(inhalt)
}
