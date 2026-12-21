// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Ansicht „Sicherheitswarnungen“: neue Liste gleich abgleichen, ältere Treffer erst auf Wunsch, mehrere auf einmal
// einstufen, unbekannte Namen kennzeichnen.
import type { Software, Stand, Treffer, WarnLage } from '../typen.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { stand } from '../store.ts'
import { vorEinemJahr } from '../warnungen.ts'
import Warnungen from '../Warnungen.vue'

const axiosMock = vi.hoisted(() => ({ get: vi.fn(), put: vi.fn(), post: vi.fn(), delete: vi.fn() }))

vi.mock('@nextcloud/axios', () => ({
	default: axiosMock,
	isAxiosError: (e: unknown) => typeof e === 'object' && e !== null && 'isAxiosError' in e,
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (p: string) => '/index.php' + p }))
vi.mock('@nextcloud/dialogs', () => ({ showConfirmation: vi.fn() }))

const heute = new Date().toISOString().slice(0, 10)

function treffer(id: number, datum = heute): Treffer {
	return {
		id,
		software_id: 1,
		software: 'Microsoft Windows',
		quelle: 'kev',
		wid: 'CVE-2026-0001',
		titel: 'Warnung ' + id,
		produkt: '',
		versionen: '',
		cves: [],
		cvss: null,
		schwere: 'hoch',
		ausgenutzt: 0,
		datum,
		im_paket: true,
		status: 'offen',
		notiz: '',
		massnahme_id: null,
		massnahme_titel: null,
		link: null,
		geaendert: 0,
		geaendert_von: null,
	}
}

function lage(d: Partial<WarnLage>): WarnLage {
	const software: Software = {
		id: 1,
		hersteller: 'Microsoft',
		produkt: 'Windows',
		version: '',
		eintrag_id: null,
		eintrag_name: null,
		verantwortlich: null,
		verantwortlich_name: null,
		offen: 0,
		bekannt: true,
		geaendert: 0,
	}
	return {
		paket: { zustand: 'aktuell', version: 2, stand: heute, anzahl: 10, gekuerzt: 0, quellen: [] },
		software: [software],
		treffer: [],
		plus: true,
		abgleich_noetig: false,
		...d,
	}
}

function zeigen(l: WarnLage) {
	axiosMock.get.mockImplementation((u: string) => Promise.resolve({ data: u.endsWith('/api/warnungen') ? l : u.endsWith('/api/stand') ? stand.value : [] }))
	return mount(Warnungen, { props: { id: null }, attachTo: document.body })
}

beforeEach(() => {
	stand.value = { darf_bearbeiten: true } as unknown as Stand
	axiosMock.get.mockReset()
	axiosMock.post.mockReset()
	axiosMock.put.mockReset()
})
afterEach(() => {
	document.body.innerHTML = ''
	stand.value = null
})

describe('Ansicht Sicherheitswarnungen', () => {
	it('gleicht eine neue Liste beim Öffnen ab', async () => {
		axiosMock.post.mockResolvedValue({ data: { ergebnis: { neu: 3, gesamt: 3 } } })
		zeigen(lage({ abgleich_noetig: true }))
		await flushPromises()
		expect(axiosMock.post).toHaveBeenCalledWith('/index.php/apps/nis2cockpit/api/warnungen/abgleichen', undefined)
	})

	it('meldet ohne Bearbeitungsrecht den ausstehenden Abgleich statt „keine Warnungen“', async () => {
		stand.value = { darf_bearbeiten: false } as unknown as Stand
		const w = zeigen(lage({ abgleich_noetig: true }))
		await flushPromises()
		expect(axiosMock.post).not.toHaveBeenCalled()
		expect(w.text()).toContain('has not been compared')
	})

	it('lässt die Liste stehen, wenn der Abgleich abgelehnt wird', async () => {
		axiosMock.post.mockRejectedValue({ isAxiosError: true, response: { status: 429, data: {} } })
		const w = zeigen(lage({ treffer: [treffer(1)], abgleich_noetig: true }))
		await flushPromises()
		expect(w.text()).toContain('Too many requests')
		expect(w.text()).toContain('Warnung 1')
	})

	it('zeigt zuerst die letzten zwölf Monate und nennt die Zahl der älteren', async () => {
		const w = zeigen(lage({ treffer: [treffer(1), treffer(2, '2021-11-03'), treffer(3, vorEinemJahr())] }))
		await flushPromises()
		expect(w.findAll('tbody tr')).toHaveLength(2)
		expect(w.text()).toContain('1 open warnings are older than 12 months')
		await w.findAll('button').find((b) => b.text() === 'Show older warnings')!.trigger('click')
		expect(w.findAll('tbody tr')).toHaveLength(1)
		expect(w.text()).toContain('Warnung 2')
	})

	it('lädt lange Listen in Teilen und stuft alle gefilterten auf einmal ein', async () => {
		axiosMock.put.mockResolvedValue({ data: { geaendert: 60 } })
		const w = zeigen(lage({ treffer: Array.from({ length: 60 }, (_, i) => treffer(i + 1)) }))
		await flushPromises()
		expect(w.findAll('tbody tr')).toHaveLength(50)
		await w.findAll('button').find((b) => b.text() === 'Set status for all 60')!.trigger('click')
		await flushPromises()
		const speichern = [...document.querySelectorAll<HTMLButtonElement>('[role="dialog"] button')].find((b) => b.textContent?.trim() === 'Save')!
		speichern.click()
		await flushPromises()
		const [url, daten] = axiosMock.put.mock.calls[0]! as [string, { ids: number[], status: string }]
		expect(url).toBe('/index.php/apps/nis2cockpit/api/warnungen')
		expect(daten.ids).toHaveLength(60)
		expect(daten.status).toBe('erledigt')
	})

	it('kennzeichnet Namen, die in keiner Warnung vorkommen', async () => {
		const l = lage({})
		l.software[0]!.bekannt = false
		const w = zeigen(l)
		await flushPromises()
		await w.findAll('[role="tab"]')[1]!.trigger('click')
		expect(w.text()).toContain('does not occur in the current list')
	})
})
