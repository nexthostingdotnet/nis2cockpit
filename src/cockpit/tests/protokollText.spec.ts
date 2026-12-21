// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
import { describe, expect, it } from 'vitest'
import { inhaltName } from '../../plusTexteApp.ts'
import { bereichText, notizText, registerTyp } from '../protokollText.ts'

describe('Aktivitätsprotokoll: lesbare Texte', () => {
	it('Registertyp steht beim Bereich, nicht im Detail', () => {
		expect(bereichText('eintrag', 'Register', 3, 'system')).toBe('Register (System) #3')
		expect(notizText('eintrag', 'angelegt', 'system')).toBe('')
		// ältere Einträge ohne Typ
		expect(bereichText('eintrag', 'Register', 3, null)).toBe('Register #3')
	})

	it('Vorfall angelegt: Art und Profilname statt „nis2:eu-nis2“', () => {
		expect(notizText('vorfall', 'angelegt', 'nis2:eu-nis2')).toBe('Security incident · EU: NIS2 Directive, Article 23 (general)')
		expect(notizText('vorfall', 'angelegt', 'nis2:de-land')).toBe('Security incident · de-land')
	})

	it('Schritt und Feldnamen statt Rohschlüssel', () => {
		expect(notizText('vorfall', 'schritt_geaendert', 'fruehwarnung: referenz, werte.boeswillig')).toBe('Early warning: Reference, Suspected unlawful or malicious act')
		// Schritte gepflegter Länderprofile bleiben roh
		expect(notizText('vorfall', 'schritt_geaendert', 'de-meldung: notiz, werte.x')).toBe('de-meldung: Note, x')
	})

	it('Zeitangaben aus UTC in die Zeit des Browsers', () => {
		const t = notizText('vorfall', 'schritt_erledigt', 'meldung: 2026-12-11 09:30:00 UTC (nachgetragen)')
		expect(t).not.toContain('UTC')
		expect(t.startsWith('Incident notification: ')).toBe(true)
		expect(t.endsWith('(added later)')).toBe(true)
		const w = notizText('vorfall', 'schritt_zeit', 'meldung: 2026-12-11 09:30:00 UTC → 2026-12-11 10:00:00 UTC')
		expect(w).not.toContain('UTC')
		expect(w).toContain(' → ')
	})

	it('Änderungen am Vorfall und Löschen', () => {
		expect(notizText('vorfall', 'geaendert', 'einschaetzung: offen → ja; status: offen → abgeschlossen; titel')).toBe(
			'Assessment: not yet assessed → significant – reporting obligation assumed; Status: open → closed; Title',
		)
		expect(notizText('warnung', 'status', 'erledigt: 12, 15')).toBe('done (2): #12, #15')
		expect(notizText('warnung', 'status', 'offen')).toBe('open')
		expect(notizText('eintrag', 'angelegt', 'system')).toBe('')
		expect(notizText('eintrag', 'geloescht', 'system: Mailserver: alt')).toBe('Mailserver: alt')
		expect(registerTyp('eintrag', 'system: Mailserver')).toBe('system')
		const g = notizText('vorfall', 'geloescht', 'nis2; offen; titel: Test; kenntnis: 2026-12-11 09:30:00 UTC; erledigt: fruehwarnung 2026-12-11 10:00:00 UTC')
		expect(g).not.toContain('UTC')
		expect(g).toContain('Title: Test')
		expect(g).toContain('completed: Early warning ')
	})

	it('Maßnahmenstatus und Fallback auf den gespeicherten Text', () => {
		expect(notizText('massnahme', 'status', 'offen → umgesetzt')).toBe('open → implemented')
		expect(notizText('massnahme', 'uebernommen', 'm-12')).toBe('m-12')
		expect(notizText('vorfall', 'geaendert', null)).toBe('')
	})
})

describe('Plus-Seite: Namen der Inhaltspakete', () => {
	it('bekannte Pakete heißen schön, unbekannte bleiben roh', () => {
		expect(inhaltName('fristprofile')).toBe('Deadline profiles')
		expect(inhaltName('massnahmen')).toBe('Catalogue of measures')
		expect(inhaltName('notfallvorlagen')).toBe('Emergency handbook templates')
		expect(inhaltName('oesterreich')).toBe('Austria checklist')
		expect(inhaltName('laenderprofile')).toBe('Country profiles')
		expect(inhaltName('unbekannt')).toBe('unbekannt')
	})
})
