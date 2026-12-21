// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Gemeinsamer Stand der Oberfläche: Startdaten vom Server, Ansicht aus der Adresse (#/vorfaelle/12) und eine Uhr,
// die jede Minute tickt (für Restzeiten). Rechte und Plus entscheidet immer der Server.
import { loadState } from '@nextcloud/initial-state'
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { holen } from './api.ts'
import type { Stand } from './typen.ts'

export type Ansicht = 'uebersicht' | 'vorfaelle' | 'massnahmen' | 'register' | 'handbuch' | 'bericht' | 'oesterreich' | 'warnungen' | 'einrichtung' | 'protokoll'

export const ANSICHTEN: Ansicht[] = ['uebersicht', 'vorfaelle', 'massnahmen', 'register', 'handbuch', 'bericht', 'oesterreich', 'warnungen', 'einrichtung', 'protokoll']

export interface Start { nutzer: string, admin: boolean, darf_bearbeiten: boolean }

export const start = loadState<Start>('nis2cockpit', 'start', { nutzer: '', admin: false, darf_bearbeiten: false })
export const stand = ref<Stand | null>(null)
export const jetzt = ref(Math.floor(Date.now() / 1000))

export async function standLaden(): Promise<void> {
	stand.value = await holen<Stand>('/api/stand')
}

/** Ansicht und optionale ID aus der Adresse lesen (#/vorfaelle/12). Unbekanntes → Übersicht. */
export function ausAdresse(hash: string): { ansicht: Ansicht, id: number | null } {
	const m = /^#\/([a-z]+)(?:\/(\d{1,12}))?$/.exec(hash)
	const a = (m?.[1] ?? '') as Ansicht
	return ANSICHTEN.includes(a) ? { ansicht: a, id: m?.[2] ? Number(m[2]) : null } : { ansicht: 'uebersicht', id: null }
}

export function gehe(ansicht: Ansicht, id: number | null = null): void {
	window.location.hash = '#/' + ansicht + (id !== null ? '/' + id : '')
}

/** Uhr für Restzeiten: aktualisiert jetzt alle 30 Sekunden, solange die Komponente lebt. */
export function useUhr() {
	let zeitgeber: number | undefined
	onMounted(() => {
		zeitgeber = window.setInterval(() => { jetzt.value = Math.floor(Date.now() / 1000) }, 30000)
	})
	onBeforeUnmount(() => window.clearInterval(zeitgeber))
	return jetzt
}
