// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Reine Rechenhilfen für die Vorfall-Uhr (ohne Vue, ohne Server). Die Fristen selbst rechnet der Server aus dem
// Profil; hier geht es nur um Anzeige: Restzeit, Ampel und Anteil der verbrauchten Zeit.
import type { Frist } from './typen.ts'

export type Ampel = 'erledigt' | 'ueber' | 'knapp' | 'laeuft' | 'ohne'

/** Ampel einer Frist: knapp = weniger als ein Viertel der Zeit übrig (höchstens 7 Tage, mindestens 1 Stunde). */
export function ampel(f: Frist, jetzt: number): Ampel {
	if (f.erledigt !== null) {
		return 'erledigt'
	}
	if (f.faellig === null) {
		return 'ohne'
	}
	if (jetzt >= f.faellig) {
		return 'ueber'
	}
	const gesamt = f.ab === null ? 0 : f.faellig - f.ab
	const grenze = Math.min(7 * 86400, Math.max(3600, Math.floor(gesamt / 4)))
	return f.faellig - jetzt <= grenze ? 'knapp' : 'laeuft'
}

/** Verbrauchter Anteil der Zeit zwischen Beginn und Frist (0 … 1). */
export function anteil(f: Frist, jetzt: number): number {
	if (f.faellig === null || f.ab === null || f.faellig <= f.ab) {
		return f.faellig !== null && jetzt >= f.faellig ? 1 : 0
	}
	return Math.min(1, Math.max(0, (jetzt - f.ab) / (f.faellig - f.ab)))
}

export interface Dauer { tage: number, stunden: number, minuten: number }

/** Sekunden in Tage, Stunden, Minuten zerlegen (immer positiv, Minuten abgerundet). */
export function zerlegen(sekunden: number): Dauer {
	const s = Math.max(0, Math.floor(Math.abs(sekunden)))
	return { tage: Math.floor(s / 86400), stunden: Math.floor((s % 86400) / 3600), minuten: Math.floor((s % 3600) / 60) }
}

/** Kurzform „2 T 4 h“, „17 h 23 min“, „12 min“ – sprachneutral genug für die große Uhr, Einheiten kommen von außen. */
export function kurz(sekunden: number, e: { t: string, h: string, min: string }): string {
	const d = zerlegen(sekunden)
	if (d.tage > 0) {
		return `${d.tage} ${e.t} ${d.stunden} ${e.h}`
	}
	if (d.stunden > 0) {
		return `${d.stunden} ${e.h} ${d.minuten} ${e.min}`
	}
	return `${d.minuten} ${e.min}`
}

/** Unix-Sekunden ↔ Date (für Datumsfelder). */
export function alsDatum(sekunden: number): Date {
	return new Date(sekunden * 1000)
}

export function alsSekunden(d: Date): number {
	return Math.floor(d.getTime() / 1000)
}
