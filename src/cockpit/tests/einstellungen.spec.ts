// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Zugriffseinstellungen: Stand „x von y Personen mit einer Rolle“, Hinweis bei Überschreitung, Meldung bei 409 „plaetze“.
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import Einstellungen from '../../Einstellungen.vue'
import { fehlerText } from '../api.ts'

const axiosMock = vi.hoisted(() => ({ get: vi.fn(), put: vi.fn() }))

vi.mock('@nextcloud/axios', () => ({
	default: axiosMock,
	isAxiosError: (e: unknown) => typeof e === 'object' && e !== null && 'isAxiosError' in e,
}))
vi.mock('@nextcloud/password-confirmation', () => ({ confirmPassword: vi.fn().mockResolvedValue(undefined) }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (p: string) => '/index.php' + p }))
vi.mock('@nextcloud/dialogs', () => ({ showSuccess: vi.fn() }))

function stand(plaetze: { genutzt: number, grenze: number | null, ueberschritten: boolean }) {
	return {
		bearbeiten: ['it'],
		lesen: ['leitung'],
		gruppen: [{ id: 'it', name: 'IT' }, { id: 'leitung', name: 'Leitung' }],
		plaetze,
	}
}

function seite() {
	return mount(Einstellungen, { global: { stubs: { PlusSeite: true } }, attachTo: document.body })
}

function fehler409() {
	return { isAxiosError: true, response: { status: 409, data: { fehler: 'plaetze' } } }
}

beforeEach(() => {
	axiosMock.get.mockReset()
	axiosMock.put.mockReset()
})
afterEach(() => {
	document.body.innerHTML = ''
})

describe('Personen mit einer Rolle', () => {
	it('zeigt den Stand mit Grenze', async () => {
		axiosMock.get.mockResolvedValue({ data: stand({ genutzt: 2, grenze: 3, ueberschritten: false }) })
		const w = seite()
		await flushPromises()
		expect(w.find('[data-test="plaetze"]').text()).toContain('2 of 3 people with a role')
		expect(w.find('[data-test="plaetze-ueberschritten"]').exists()).toBe(false)
	})

	it('warnt bei Überschreitung, sperrt aber nichts', async () => {
		axiosMock.get.mockResolvedValue({ data: stand({ genutzt: 5, grenze: 3, ueberschritten: true }) })
		const w = seite()
		await flushPromises()
		expect(w.find('[data-test="plaetze"]').text()).toContain('5 of 3 people with a role')
		expect(w.find('[data-test="plaetze-ueberschritten"]').text()).toContain('Nothing is blocked')
		expect(w.find('[data-test="speichern"]').attributes('disabled')).toBeUndefined()
	})

	it('ohne Plus (null) und unbegrenzt (0) keine Anzeige', async () => {
		for (const grenze of [null, 0]) {
			axiosMock.get.mockResolvedValue({ data: stand({ genutzt: 7, grenze, ueberschritten: false }) })
			const w = seite()
			await flushPromises()
			expect(w.find('[data-test="plaetze"]').exists()).toBe(false)
			w.unmount()
		}
	})

	it('Speichern über der Grenze: klare Meldung', async () => {
		axiosMock.get.mockResolvedValue({ data: stand({ genutzt: 3, grenze: 3, ueberschritten: false }) })
		axiosMock.put.mockRejectedValue(fehler409())
		const w = seite()
		await flushPromises()
		await w.find('[data-test="speichern"]').trigger('click')
		await flushPromises()
		expect(w.text()).toContain('Your Plus plan does not allow more people with a role.')
	})

	it('Speichern übernimmt den neuen Stand', async () => {
		axiosMock.get.mockResolvedValue({ data: stand({ genutzt: 1, grenze: 3, ueberschritten: false }) })
		axiosMock.put.mockResolvedValue({ data: stand({ genutzt: 3, grenze: 3, ueberschritten: false }) })
		const w = seite()
		await flushPromises()
		await w.find('[data-test="speichern"]').trigger('click')
		await flushPromises()
		expect(w.find('[data-test="plaetze"]').text()).toContain('3 of 3 people with a role')
	})
})

describe('fehlerText', () => {
	it('409 plaetze', () => {
		expect(fehlerText(fehler409())).toContain('Remove people from the editing groups')
	})
})
