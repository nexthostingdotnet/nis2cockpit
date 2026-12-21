// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Lesbare Texte fürs Aktivitätsprotokoll. Der Server speichert die Einträge unveränderlich in einer festen, sprach-
// neutralen Form („fruehwarnung: werte.boeswillig“, „nis2:eu-nis2“, „2026-12-11 09:30:00 UTC“). Hier wird daraus beim
// Anzeigen ein übersetzter Text in der Zeitzone des Browsers. Unbekanntes (zum Beispiel Schritte und Felder gepflegter
// Länderprofile) bleibt, wie es gespeichert wurde.
import { translate as t } from '@nextcloud/l10n'
import { artText, einschaetzungText, statusText, tag, typText, zeit } from './texte.ts'
import { warnStatusText } from './warnungen.ts'

const TYPEN = ['system', 'dienstleister', 'risiko']

/** Schritte der eingebauten Profile (EU-Referenzprofil und DSGVO). */
function schrittName(id: string): string | null {
	return ({
		fruehwarnung: t('nis2cockpit', 'Early warning'),
		meldung: t('nis2cockpit', 'Incident notification'),
		zwischenbericht: t('nis2cockpit', 'Intermediate report on request'),
		abschlussbericht: t('nis2cockpit', 'Final report'),
		behoerde: t('nis2cockpit', 'Notification to the supervisory authority'),
		betroffene: t('nis2cockpit', 'Information to the persons concerned'),
		dokumentation: t('nis2cockpit', 'Internal documentation'),
	} as Record<string, string>)[id] ?? null
}

/** Ausfüllfelder der eingebauten Profile, je Schritt (die Titel enden zum Teil auf „?“). */
function feldName(schritt: string, feld: string): string | null {
	const name = ({
		'fruehwarnung.boeswillig': t('nis2cockpit', 'Suspected unlawful or malicious act?'),
		'fruehwarnung.grenzueberschreitend': t('nis2cockpit', 'Possible cross-border impact?'),
		'meldung.bewertung': t('nis2cockpit', 'Initial assessment'),
		'meldung.ioc': t('nis2cockpit', 'Indicators of compromise'),
		'abschlussbericht.beschreibung': t('nis2cockpit', 'Detailed description'),
		'abschlussbericht.ursache': t('nis2cockpit', 'Type of threat or root cause'),
		'abschlussbericht.abhilfe': t('nis2cockpit', 'Mitigation measures'),
		'abschlussbericht.grenzueberschreitend': t('nis2cockpit', 'Cross-border impact'),
		'behoerde.art': t('nis2cockpit', 'Nature of the breach'),
		'behoerde.folgen': t('nis2cockpit', 'Likely consequences'),
		'behoerde.massnahmen': t('nis2cockpit', 'Measures taken or proposed'),
		'behoerde.kontakt': t('nis2cockpit', 'Contact point'),
	} as Record<string, string>)[schritt + '.' + feld]
	return name === undefined ? null : name.replace(/[?？]$/, '')
}

function profilName(id: string): string {
	return ({
		'eu-nis2': t('nis2cockpit', 'EU: NIS2 Directive, Article 23 (general)'),
		dsgvo: t('nis2cockpit', 'GDPR: personal data breach (Articles 33 and 34)'),
	} as Record<string, string>)[id] ?? id
}

/** „2026-12-11 09:30:00 UTC“ im Text durch Datum und Uhrzeit in der Zeitzone des Browsers ersetzen. */
function zeiten(s: string): string {
	return s.replace(/(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2}):(\d{2}) UTC/g, (_, j, m, d, h, mi, se) => zeit(Date.UTC(+j, +m - 1, +d, +h, +mi, +se) / 1000))
}

function nachgetragen(s: string): string {
	return s.replace(/ \(nachgetragen\)$/, ' (' + t('nis2cockpit', 'added later') + ')')
}

function feldAbschnitt(schritt: string, f: string): string {
	if (f === 'referenz') {
		return t('nis2cockpit', 'Reference')
	}
	if (f === 'notiz') {
		return t('nis2cockpit', 'Note')
	}
	if (f.startsWith('werte.')) {
		return feldName(schritt, f.slice(6)) ?? f.slice(6)
	}
	return f
}

function vorfallStatus(s: string): string {
	return s === 'abgeschlossen' ? t('nis2cockpit', 'closed') : s === 'offen' ? t('nis2cockpit', 'open') : s
}

function vorfallAenderung(teil: string): string {
	const m = /^(kenntnis|einschaetzung|status): (.*) → (.*)$/.exec(teil)
	if (m) {
		const [, k, a, b] = m as unknown as [string, string, string, string]
		if (k === 'kenntnis') {
			return t('nis2cockpit', 'Aware since') + ': ' + zeiten(a) + ' → ' + zeiten(b)
		}
		if (k === 'einschaetzung') {
			return t('nis2cockpit', 'Assessment') + ': ' + einschaetzungText(a) + ' → ' + einschaetzungText(b)
		}
		return t('nis2cockpit', 'Status') + ': ' + vorfallStatus(a) + ' → ' + vorfallStatus(b)
	}
	if (teil === 'titel') {
		return t('nis2cockpit', 'Title')
	}
	if (teil === 'beschreibung') {
		return t('nis2cockpit', 'Description')
	}
	return teil
}

/** Beim Löschen: „nis2; offen; titel: X; kenntnis: …; erledigt: meldung …, …“ */
function vorfallGeloescht(notiz: string): string {
	const aus: string[] = []
	for (const [i, teil] of notiz.split('; ').entries()) {
		if (i === 0) {
			aus.push(artText(teil))
		} else if (i === 1) {
			aus.push(vorfallStatus(teil))
		} else if (teil.startsWith('titel: ')) {
			aus.push(t('nis2cockpit', 'Title') + ': ' + teil.slice(7))
		} else if (teil.startsWith('kenntnis: ')) {
			aus.push(t('nis2cockpit', 'Aware since') + ': ' + zeiten(teil.slice(10)))
		} else if (teil.startsWith('erledigt: ')) {
			const schritte = teil.slice(10).split(', ').map((s) => {
				const sp = s.indexOf(' ')
				return sp < 0 ? s : (schrittName(s.slice(0, sp)) ?? s.slice(0, sp)) + ' ' + zeiten(s.slice(sp + 1))
			})
			aus.push(t('nis2cockpit', 'completed') + ': ' + schritte.join(', '))
		} else {
			aus.push(teil)
		}
	}
	return aus.join('; ')
}

/** Typ eines Registereintrags aus dem Protokoll (nur wenn der Server ihn vermerkt hat). */
export function registerTyp(objekt: string, notiz: string | null): string | null {
	// beim Löschen steht der Name dahinter: „system: Mailserver“
	const typ = notiz?.split(': ', 1)[0] ?? ''
	return objekt === 'eintrag' && TYPEN.includes(typ) ? typ : null
}

/** Spalte „Bereich“: Bereichsname, bei Registereinträgen mit Typ, und die Nummer. */
export function bereichText(objekt: string, name: string, objektId: number | null, notiz: string | null): string {
	const typ = registerTyp(objekt, notiz)
	return name + (typ !== null ? ' (' + typText(typ) + ')' : '') + (objektId ? ' #' + objektId : '')
}

/** Spalte „Detail“. */
export function notizText(objekt: string, aktion: string, notiz: string | null): string {
	if (notiz === null || notiz === '') {
		return ''
	}
	const typ = registerTyp(objekt, notiz)
	if (typ !== null) {
		return notiz.slice(typ.length + 2)
	}
	if (objekt === 'vorfall') {
		if (aktion === 'angelegt') {
			const [art, ...rest] = notiz.split(':')
			return artText(art ?? '') + ' · ' + profilName(rest.join(':'))
		}
		if (aktion === 'geaendert') {
			return notiz.split('; ').map(vorfallAenderung).join('; ')
		}
		if (aktion === 'geloescht') {
			return vorfallGeloescht(notiz)
		}
		const m = /^([a-z][a-z0-9-]*): (.*)$/s.exec(notiz)
		if (m && aktion.startsWith('schritt_')) {
			const [, id, rest] = m as unknown as [string, string, string]
			const name = schrittName(id) ?? id
			if (aktion === 'schritt_geaendert') {
				return name + ': ' + rest.split(', ').map((f) => feldAbschnitt(id, f)).join(', ')
			}
			return name + ': ' + zeiten(nachgetragen(rest))
		}
	}
	if (objekt === 'massnahme' && aktion === 'status') {
		const m = /^(\S+) → (\S+)$/.exec(notiz)
		if (m) {
			return statusText(m[1]!) + ' → ' + statusText(m[2]!)
		}
	}
	if (objekt === 'warnung' && aktion === 'status') {
		// mehrere auf einmal: „erledigt: 12, 15“
		const m = /^(\w+): ([\d, ]+)$/.exec(notiz)
		if (m) {
			const ids = m[2]!.split(', ')
			return warnStatusText(m[1]!) + ' (' + ids.length + '): ' + ids.map((i) => '#' + i).join(', ')
		}
		return warnStatusText(notiz)
	}
	if (objekt === 'warnung' && aktion === 'massnahme' && /^\d+$/.test(notiz)) {
		return t('nis2cockpit', 'Measure') + ' #' + notiz
	}
	if (objekt === 'einrichtung' && aktion === 'schulung_leitung' && /^\d{4}-\d{2}-\d{2}$/.test(notiz)) {
		return tag(notiz)
	}
	if (objekt === 'einstellung' && aktion === 'gruppen') {
		return notiz.replace(/^bearbeiten=/, t('nis2cockpit', 'edit') + ': ').replace(/; lesen=/, '; ' + t('nis2cockpit', 'read') + ': ')
	}
	return notiz
}
