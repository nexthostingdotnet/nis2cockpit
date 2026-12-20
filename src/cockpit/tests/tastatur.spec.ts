// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Tastaturwege (Prüfbericht 20.12., W02): Schrittköpfe im Vorfall sind Schaltflächen mit aria-expanded/aria-controls,
// Vorfalltitel in der Liste sind Links, Maßnahmen sind Schaltflächen. Die nächste Frist zeigt Restzeit und Datum (W01).
import type { Massnahme, Profil, Stand, Vorfall, VorfallZeile } from '../typen.ts'

import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import Massnahmen from '../Massnahmen.vue'
import { stand } from '../store.ts'
import VorfallAnsicht from '../VorfallAnsicht.vue'
import Vorfaelle from '../Vorfaelle.vue'

const axiosMock = vi.hoisted(() => ({ get: vi.fn(), put: vi.fn(), post: vi.fn(), request: vi.fn() }))

vi.mock('@nextcloud/axios', () => ({
	default: axiosMock,
	isAxiosError: (e: unknown) => typeof e === 'object' && e !== null && 'isAxiosError' in e,
}))
vi.mock('@nextcloud/password-confirmation', () => {
	class PasswordConfirmationCancelledError extends Error {}
	return { confirmPassword: vi.fn(), PasswordConfirmationCancelledError }
})
vi.mock('@nextcloud/router', () => ({ generateUrl: (p: string) => '/index.php' + p }))
vi.mock('@nextcloud/dialogs', () => ({ showSuccess: vi.fn(), showConfirmation: vi.fn() }))

const H = 3600
const jetzt = Math.floor(Date.now() / 1000)

const profil: Profil = {
	id: 'eu-nis2',
	art: 'nis2',
	land: 'eu',
	titel: 'EU',
	norm: 'Art. 23',
	stelle: 'CSIRT',
	portal: { titel: 'Meldeportal', url: 'https://melden.example.org/start' },
	hinweis: '',
	quelle: 'eingebaut',
	version: 0,
	schritte: [
		{ id: 'fruehwarnung', titel: 'Early warning', frist: { stunden: 24 }, bezug: 'kenntnis', optional: false, beschreibung: '', felder: [{ id: 'a', titel: 'Feld A', hilfe: '' }] },
		{ id: 'meldung', titel: 'Notification', frist: { stunden: 72 }, bezug: 'kenntnis', optional: false, beschreibung: '', felder: [] },
	],
}

function vorfall(): Vorfall {
	return {
		id: 7,
		art: 'nis2',
		titel: 'Ransomware',
		beschreibung: '',
		kenntnis: jetzt - H,
		einschaetzung: 'ja',
		status: 'offen',
		profil,
		schritte: {},
		fristen: {
			fruehwarnung: { faellig: jetzt + 23 * H, ab: jetzt - H, vorlaeufig: false, erledigt: null, optional: false },
			meldung: { faellig: jetzt + 71 * H, ab: jetzt - H, vorlaeufig: false, erledigt: null, optional: false },
		},
		naechste: { schritt: 'fruehwarnung', faellig: jetzt + 23 * H, ueberfaellig: false },
		erstellt: jetzt,
		geaendert: jetzt,
	}
}

beforeEach(() => {
	stand.value = { darf_bearbeiten: true, bereiche: { b1: 'Area 1' }, profile: { nis2: [profil], datenpanne: [] }, vorschlag: { nis2: 'eu-nis2', datenpanne: '' } } as unknown as Stand
	axiosMock.get.mockReset()
})
afterEach(() => {
	document.body.innerHTML = ''
	stand.value = null
})

describe('Meldeschritte im Vorfall', () => {
	it('jeder Schrittkopf ist eine Schaltfläche mit aria-expanded und aria-controls', async () => {
		const w = mount(VorfallAnsicht, { props: { vorfall: vorfall() }, attachTo: document.body })
		const koepfe = w.findAll('[data-test="schritt-kopf"]')
		expect(koepfe).toHaveLength(2)
		for (const k of koepfe) {
			expect(k.element.tagName).toBe('BUTTON')
			expect(k.attributes('type')).toBe('button')
			const ziel = k.attributes('aria-controls')!
			expect(document.getElementById(ziel)).not.toBeNull()
		}
		// Der erste offene Pflichtschritt ist aufgeklappt, der zweite zu
		expect(koepfe[0]!.attributes('aria-expanded')).toBe('true')
		expect(koepfe[1]!.attributes('aria-expanded')).toBe('false')

		await koepfe[1]!.trigger('click')
		expect(koepfe[0]!.attributes('aria-expanded')).toBe('false')
		expect(koepfe[1]!.attributes('aria-expanded')).toBe('true')
		expect((document.getElementById(koepfe[1]!.attributes('aria-controls')!) as HTMLElement).style.display).not.toBe('none')
		expect((document.getElementById(koepfe[0]!.attributes('aria-controls')!) as HTMLElement).style.display).toBe('none')
	})
})

describe('Vorfallliste', () => {
	it('Titel ist ein Link zum Vorfall, die Frist nennt Restzeit und Fälligkeitsdatum', async () => {
		const v = vorfall()
		const zeile: VorfallZeile = { id: v.id, art: v.art, titel: v.titel, kenntnis: v.kenntnis, einschaetzung: v.einschaetzung, status: v.status, profil_titel: 'EU', naechste: v.naechste, erstellt: v.erstellt, geaendert: v.geaendert }
		axiosMock.get.mockResolvedValue({ data: [zeile] })
		const w = mount(Vorfaelle, { props: { id: null }, attachTo: document.body })
		await flushPromises()
		const link = w.find('[data-test="vorfall-zeile"] a')
		expect(link.attributes('href')).toBe('#/vorfaelle/7')
		expect(link.text()).toBe('Ransomware')
		const frist = w.find('[data-test="frist"]')
		expect(frist.text()).toContain('left')
		expect(frist.text()).toContain('due ')
		expect(frist.find('svg').exists()).toBe(true)
	})
})

describe('Maßnahmen', () => {
	it('jede Maßnahme ist eine Schaltfläche', async () => {
		const m: Massnahme = { id: 3, titel: '2FA for admins', beschreibung: '', bereich: 'b1', status: 'in_arbeit', verantwortlich: null, verantwortlich_name: null, faellig: null, nachweis: '', katalog_id: null } as Massnahme
		axiosMock.get.mockResolvedValue({ data: [m] })
		const w = mount(Massnahmen, { attachTo: document.body })
		await flushPromises()
		const knopf = w.find('[data-test="massnahme"]')
		expect(knopf.element.tagName).toBe('BUTTON')
		expect(knopf.attributes('type')).toBe('button')
		expect(knopf.text()).toContain('2FA for admins')
	})
})
