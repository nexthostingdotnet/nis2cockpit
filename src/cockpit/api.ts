// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
import axios, { isAxiosError } from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'

export function url(pfad: string): string {
	return generateUrl('/apps/nis2cockpit' + pfad)
}

export async function holen<T>(pfad: string): Promise<T> {
	return (await axios.get<T>(url(pfad))).data
}

export async function senden<T = { ok: boolean }>(verb: 'post' | 'put' | 'delete', pfad: string, daten?: unknown): Promise<T> {
	if (verb === 'delete') {
		return (await axios.delete<T>(url(pfad), { data: daten })).data
	}
	return (await axios[verb]<T>(url(pfad), daten)).data
}

/**
 * Datei über axios laden (mit Anfrage-Token im Kopf, wie jede andere Anfrage) und im Browser als Download anbieten.
 * Ein einfacher Link ginge ohne Token und scheiterte an der CSRF-Prüfung von Nextcloud.
 */
export async function herunterladen(pfad: string, dateiname: string): Promise<void> {
	const r = await axios.get<Blob>(url(pfad), { responseType: 'blob' })
	const a = document.createElement('a')
	a.href = URL.createObjectURL(r.data)
	a.download = dateiname
	document.body.appendChild(a)
	a.click()
	a.remove()
	window.setTimeout(() => URL.revokeObjectURL(a.href), 10000)
}

/** Plus fehlt (403 plus_noetig)? */
export function istPlusFehler(e: unknown): boolean {
	return isAxiosError(e) && (e.response?.data as { fehler?: string } | undefined)?.fehler === 'plus_noetig'
}

/** Fehler aus der API in einen Satz für die Anzeige übersetzen (nie Rohdaten des Servers anzeigen). */
export function fehlerText(e: unknown): string {
	if (isAxiosError(e)) {
		const d = e.response?.data as { fehler?: string, feld?: string } | undefined
		if (d?.fehler === 'plus_noetig') {
			return t('nis2cockpit', 'This needs Plus.')
		}
		if (d?.fehler === 'zu_gross') {
			return t('nis2cockpit', 'This is too much text. Please shorten it.')
		}
		if (d?.fehler === 'plaetze') {
			return t('nis2cockpit', 'Your Plus plan does not allow more people with a role. Remove people from the editing groups or choose a larger plan.')
		}
		if (d?.fehler === 'zu_viele') {
			return t('nis2cockpit', 'The limit of entries has been reached.')
		}
		if (d?.fehler === 'eingabe') {
			return d.feld
				? t('nis2cockpit', 'Please check the field “{feld}”.', { feld: d.feld })
				: t('nis2cockpit', 'Please check your input.')
		}
		if (e.response?.status === 403) {
			return t('nis2cockpit', 'You are not allowed to do this.')
		}
		if (e.response?.status === 404) {
			return t('nis2cockpit', 'Not found.')
		}
		if (e.response?.status === 429) {
			return t('nis2cockpit', 'Too many requests. Please wait a moment.')
		}
	}
	return t('nis2cockpit', 'Something went wrong. Please try again.')
}
