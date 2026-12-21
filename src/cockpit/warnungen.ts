// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Texte, Reihenfolge und Vorschläge für die Sicherheitswarnungen. Der Abgleich selbst läuft auf dem Server dieser
// Nextcloud (lib/Warnung), hier wird nur angezeigt.
import { translate as t } from '@nextcloud/l10n'
import type { Treffer, WarnStatus } from './typen.ts'

export const WARN_STATUS: WarnStatus[] = ['offen', 'nicht_betroffen', 'erledigt']

export function warnStatusText(s: string): string {
	return ({
		offen: t('nis2cockpit', 'open'),
		nicht_betroffen: t('nis2cockpit', 'not affected'),
		erledigt: t('nis2cockpit', 'done'),
	} as Record<string, string>)[s] ?? s
}

export function schwereText(s: string | null): string {
	return ({
		kritisch: t('nis2cockpit', 'critical'),
		hoch: t('nis2cockpit', 'high'),
		mittel: t('nis2cockpit', 'medium'),
		niedrig: t('nis2cockpit', 'low'),
	} as Record<string, string>)[s ?? ''] ?? t('nis2cockpit', 'not rated')
}

/** Kurzname der Quelle für Tabelle und Filter. */
export function quelleText(q: string): string {
	return ({ kev: 'CISA KEV', euvd: 'ENISA EUVD', bsi: 'BSI CERT-Bund' } as Record<string, string>)[q] ?? q
}

export function ausgenutztText(a: number): string {
	return a >= 2
		? t('nis2cockpit', 'Actively exploited, also by ransomware')
		: t('nis2cockpit', 'Actively exploited')
}

/** Dringend: aktiv ausgenutzt oder kritisch. */
export function dringend(w: Pick<Treffer, 'ausgenutzt' | 'schwere'>): boolean {
	return w.ausgenutzt > 0 || w.schwere === 'kritisch'
}

/** Rang für die Sortierung: offen vor bearbeitet, dann ausgenutzt, dann nach Schwere. */
function rang(w: Treffer): number {
	const schwere = ({ kritisch: 0, hoch: 1, mittel: 2, niedrig: 3 } as Record<string, number>)[w.schwere ?? ''] ?? 4
	return (w.status === 'offen' ? 0 : 100) + (w.ausgenutzt > 0 ? 0 : 10) + schwere
}

/** Offene und dringende zuerst, innerhalb gleicher Stufe die neuesten zuerst. */
export function sortieren(liste: Treffer[]): Treffer[] {
	return [...liste].sort((a, b) => rang(a) - rang(b) || b.datum.localeCompare(a.datum) || b.id - a.id)
}

/**
 * Vorschläge zur Eingabe: zuerst, was mit dem Text beginnt, dann was ihn enthält; ohne Eingabe die ersten. Groß- und
 * Kleinschreibung zählt nicht, genau gleiche Einträge werden nicht noch einmal vorgeschlagen.
 */
export function passendeVorschlaege(alle: string[], eingabe: string, anzahl = 8): string[] {
	const q = eingabe.trim().toLocaleLowerCase()
	if (q === '') {
		return alle.slice(0, anzahl)
	}
	const anfang: string[] = []
	const drin: string[] = []
	for (const v of alle) {
		const k = v.toLocaleLowerCase()
		if (k === q) {
			continue
		}
		if (k.startsWith(q)) {
			anfang.push(v)
		} else if (k.includes(q)) {
			drin.push(v)
		}
		if (anfang.length >= anzahl) {
			break
		}
	}
	return [...anfang, ...drin].slice(0, anzahl)
}

export type Zeitraum = 'jahr' | 'aelter' | 'alle'

/** Heute vor zwölf Monaten als JJJJ-MM-TT. */
export function vorEinemJahr(heute = new Date()): string {
	const d = new Date(Date.UTC(heute.getFullYear() - 1, heute.getMonth(), heute.getDate()))
	return d.toISOString().slice(0, 10)
}

/** Treffer für die Anzeige: Status, eine Software (oder alle) und Alter der Warnung. */
export function filtern(liste: Treffer[], f: { nurOffen: boolean, software: number | null, zeitraum: Zeitraum }, grenze = vorEinemJahr()): Treffer[] {
	return liste.filter((w) => (!f.nurOffen || w.status === 'offen')
		&& (f.software === null || w.software_id === f.software)
		&& (f.zeitraum === 'alle' || (w.datum >= grenze) === (f.zeitraum === 'jahr')))
}
