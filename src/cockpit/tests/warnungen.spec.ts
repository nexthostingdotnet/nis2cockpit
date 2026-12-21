// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
import { describe, expect, it } from 'vitest'
import type { Treffer } from '../typen.ts'
import { dringend, filtern, passendeVorschlaege, quelleText, sortieren, vorEinemJahr } from '../warnungen.ts'

function treffer(id: number, d: Partial<Treffer>): Treffer {
	return {
		id,
		software_id: 1,
		software: 'X',
		quelle: 'kev',
		wid: 'CVE-2026-0001',
		titel: 'T',
		produkt: '',
		versionen: '',
		cves: [],
		cvss: null,
		schwere: null,
		ausgenutzt: 0,
		datum: '2026-12-01',
		im_paket: true,
		status: 'offen',
		notiz: '',
		massnahme_id: null,
		massnahme_titel: null,
		link: null,
		geaendert: 0,
		geaendert_von: null,
		...d,
	}
}

describe('Sicherheitswarnungen', () => {
	it('sortiert offene und ausgenutzte zuerst, dann nach Schwere und Datum', () => {
		const liste = [
			treffer(1, { schwere: 'mittel', datum: '2026-12-20' }),
			treffer(2, { schwere: 'kritisch', status: 'erledigt' }),
			treffer(3, { schwere: 'hoch', ausgenutzt: 1 }),
			treffer(4, { schwere: 'kritisch', datum: '2026-12-02' }),
			treffer(5, { schwere: 'kritisch', datum: '2026-12-10' }),
		]
		expect(sortieren(liste).map((w) => w.id)).toEqual([3, 5, 4, 1, 2])
		// Eingabe bleibt unverändert
		expect(liste[0]!.id).toBe(1)
	})

	it('filtert nach Status, Software und Alter', () => {
		const liste = [
			treffer(1, { datum: '2026-12-20' }),
			treffer(2, { datum: '2022-05-01' }),
			treffer(3, { datum: '2026-12-20', software_id: 2 }),
			treffer(4, { datum: '2026-12-20', status: 'erledigt' }),
		]
		const g = vorEinemJahr(new Date(2026, 11, 21))
		expect(g).toBe('2025-12-21')
		const ids = (f: Parameters<typeof filtern>[1]) => filtern(liste, f, g).map((w) => w.id)
		expect(ids({ nurOffen: true, software: null, zeitraum: 'jahr' })).toEqual([1, 3])
		expect(ids({ nurOffen: true, software: 1, zeitraum: 'jahr' })).toEqual([1])
		expect(ids({ nurOffen: true, software: null, zeitraum: 'aelter' })).toEqual([2])
		expect(ids({ nurOffen: false, software: null, zeitraum: 'alle' })).toEqual([1, 2, 3, 4])
	})

	it('erkennt dringende Treffer', () => {
		expect(dringend({ ausgenutzt: 1, schwere: null })).toBe(true)
		expect(dringend({ ausgenutzt: 0, schwere: 'kritisch' })).toBe(true)
		expect(dringend({ ausgenutzt: 0, schwere: 'hoch' })).toBe(false)
	})

	it('schlägt passende Namen vor, Anfang vor Mitte', () => {
		const alle = ['Microsoft', 'Mozilla', 'Fortinet', 'Apache Software Foundation', 'SAP', 'Cisco']
		expect(passendeVorschlaege(alle, 'mo')).toEqual(['Mozilla'])
		expect(passendeVorschlaege(alle, 'so')).toEqual(['Microsoft', 'Apache Software Foundation'])
		expect(passendeVorschlaege(alle, '', 2)).toEqual(['Microsoft', 'Mozilla'])
		// genau gleiche Eingabe wird nicht noch einmal angeboten
		expect(passendeVorschlaege(alle, 'sap')).toEqual([])
	})

	it('nennt bekannte Quellen lesbar', () => {
		expect(quelleText('kev')).toBe('CISA KEV')
		expect(quelleText('neu')).toBe('neu')
	})
})
