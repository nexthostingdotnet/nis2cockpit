// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
import { getCanonicalLocale, translate as t } from '@nextcloud/l10n'
import type { Frist, MassnahmeStatus } from './typen.ts'
import { kurz } from './uhr.ts'

export const STATUS: MassnahmeStatus[] = ['offen', 'in_arbeit', 'umgesetzt', 'nicht_anwendbar']

export function statusText(s: string): string {
	return ({
		offen: t('nis2cockpit', 'open'),
		in_arbeit: t('nis2cockpit', 'in progress'),
		umgesetzt: t('nis2cockpit', 'implemented'),
		nicht_anwendbar: t('nis2cockpit', 'not applicable'),
	} as Record<string, string>)[s] ?? s
}

export function einschaetzungText(s: string): string {
	return ({
		offen: t('nis2cockpit', 'not yet assessed'),
		ja: t('nis2cockpit', 'significant – reporting obligation assumed'),
		nein: t('nis2cockpit', 'not significant – no report planned'),
	} as Record<string, string>)[s] ?? s
}

export function artText(s: string): string {
	return s === 'datenpanne' ? t('nis2cockpit', 'Data breach (GDPR)') : t('nis2cockpit', 'Security incident')
}

export function typText(s: string): string {
	return ({
		system: t('nis2cockpit', 'System'),
		dienstleister: t('nis2cockpit', 'Service provider'),
		risiko: t('nis2cockpit', 'Risk'),
	} as Record<string, string>)[s] ?? s
}

export function stufeText(typ: string, s: number): string {
	if (s === 0) {
		return t('nis2cockpit', 'not assessed')
	}
	if (typ === 'risiko') {
		return [t('nis2cockpit', 'low risk'), t('nis2cockpit', 'medium risk'), t('nis2cockpit', 'high risk')][s - 1] ?? ''
	}
	return [t('nis2cockpit', 'low criticality'), t('nis2cockpit', 'medium criticality'), t('nis2cockpit', 'high criticality')][s - 1] ?? ''
}

export function fristText(f: Frist): string {
	return f.faellig === null ? t('nis2cockpit', 'no fixed deadline') : zeit(f.faellig)
}

const EINHEITEN = () => ({ t: t('nis2cockpit', 'd'), h: t('nis2cockpit', 'h'), min: t('nis2cockpit', 'min') })

/** „noch 17 h 23 min“ oder „seit 2 h 5 min überschritten“. */
export function restText(faellig: number, jetzt: number): string {
	const k = kurz(faellig - jetzt, EINHEITEN())
	return faellig > jetzt
		? t('nis2cockpit', '{dauer} left', { dauer: k })
		: t('nis2cockpit', 'overdue by {dauer}', { dauer: k })
}

export function dauerText(sekunden: number): string {
	return kurz(sekunden, EINHEITEN())
}

export function zeit(sekunden: number): string {
	return new Date(sekunden * 1000).toLocaleString(getCanonicalLocale(), { dateStyle: 'medium', timeStyle: 'short' })
}

export function tag(iso: string | null): string {
	if (!iso) {
		return '–'
	}
	const [j, m, d] = iso.split('-').map(Number)
	return new Date(Date.UTC(j!, (m ?? 1) - 1, d ?? 1, 12)).toLocaleDateString(getCanonicalLocale(), { dateStyle: 'medium', timeZone: 'UTC' })
}

export function tagAusZeit(sekunden: number | null): string {
	return sekunden === null ? '–' : new Date(sekunden * 1000).toLocaleDateString(getCanonicalLocale(), { dateStyle: 'medium' })
}

/** Frist-Angabe des Profils lesbar: „24 h“, „1 Monat“. */
export function fristDauer(f: { stunden?: number, monate?: number } | null): string {
	if (!f) {
		return t('nis2cockpit', 'no fixed deadline')
	}
	if (f.stunden) {
		return t('nis2cockpit', '{n} hours', { n: f.stunden })
	}
	return f.monate === 1 ? t('nis2cockpit', '1 month') : t('nis2cockpit', '{n} months', { n: f.monate ?? 0 })
}
