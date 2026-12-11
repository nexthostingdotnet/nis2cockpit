// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
import { describe, expect, it } from 'vitest'
import type { Frist } from '../typen.ts'
import { alsDatum, alsSekunden, ampel, anteil, kurz, zerlegen } from '../uhr.ts'

const H = 3600
const frist = (ab: number | null, faellig: number | null, erledigt: number | null = null): Frist => ({ ab, faellig, erledigt, vorlaeufig: false, optional: false })

describe('ampel', () => {
	it('erledigt geht vor allem anderen', () => {
		expect(ampel(frist(0, 10, 5), 100)).toBe('erledigt')
	})
	it('ohne Frist', () => {
		expect(ampel(frist(null, null), 100)).toBe('ohne')
	})
	it('überfällig ab dem Fälligkeitszeitpunkt', () => {
		expect(ampel(frist(0, 24 * H), 24 * H)).toBe('ueber')
	})
	it('24 h: knapp im letzten Viertel (6 h)', () => {
		expect(ampel(frist(0, 24 * H), 17 * H)).toBe('laeuft')
		expect(ampel(frist(0, 24 * H), 18 * H)).toBe('knapp')
	})
	it('1 Monat: knapp höchstens 7 Tage vorher', () => {
		const m = 30 * 24 * H
		expect(ampel(frist(0, m), m - 8 * 24 * H)).toBe('laeuft')
		expect(ampel(frist(0, m), m - 7 * 24 * H)).toBe('knapp')
	})
	it('sehr kurze Frist: mindestens 1 h Vorwarnung', () => {
		expect(ampel(frist(0, 2 * H), 0)).toBe('laeuft')
		expect(ampel(frist(0, 2 * H), H)).toBe('knapp')
	})
})

describe('anteil', () => {
	it('linear zwischen Beginn und Frist, begrenzt auf 0 … 1', () => {
		expect(anteil(frist(0, 100), 25)).toBe(0.25)
		expect(anteil(frist(0, 100), -5)).toBe(0)
		expect(anteil(frist(0, 100), 500)).toBe(1)
	})
	it('ohne Beginn: 0 vor und 1 nach der Frist', () => {
		expect(anteil(frist(null, 100), 50)).toBe(0)
		expect(anteil(frist(null, 100), 100)).toBe(1)
	})
})

describe('zerlegen und kurz', () => {
	const e = { t: 'd', h: 'h', min: 'min' }
	it('zerlegt positiv und negativ gleich', () => {
		expect(zerlegen(2 * 86400 + 4 * H + 61)).toEqual({ tage: 2, stunden: 4, minuten: 1 })
		expect(zerlegen(-(3 * H + 120))).toEqual({ tage: 0, stunden: 3, minuten: 2 })
	})
	it('kurze Schreibweise je nach Größe', () => {
		expect(kurz(2 * 86400 + 4 * H, e)).toBe('2 d 4 h')
		expect(kurz(17 * H + 23 * 60, e)).toBe('17 h 23 min')
		expect(kurz(12 * 60 + 59, e)).toBe('12 min')
	})
	it('Date und Unix-Sekunden', () => {
		expect(alsSekunden(alsDatum(1765450000))).toBe(1765450000)
	})
})
