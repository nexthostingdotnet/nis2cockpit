// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
import { describe, expect, it } from 'vitest'
import { entschluesseln, htmlDatei, kennwortGut, kopieInhalt, verschluesseln } from '../handbuchKopie.ts'

const TEXTE = { titel: 'Handbuch </title><script>x()</script>', kennwort: 'Kennwort', oeffnen: 'Öffnen', falsch: 'falsch', rolle: 'Rolle', name: 'Name', vertretung: 'Vertretung', erreichbar: 'erreichbar', alternativ: 'alternativ' }

describe('verschlüsselte Offline-Kopie', () => {
	it('lässt sich mit dem richtigen Kennwort öffnen, mit einem falschen nicht', async () => {
		const klar = JSON.stringify([{ typ: 'text', titel: 'Erste Schritte', inhalt: { text: 'Ruhe bewahren' } }])
		const p = await verschluesseln(klar, 'richtig-langes-kennwort', 1000)
		expect(p.v).toBe(1)
		expect(p.daten).not.toContain('Ruhe')
		expect(await entschluesseln(p, 'richtig-langes-kennwort')).toBe(klar)
		await expect(entschluesseln(p, 'falsches-kennwort!!')).rejects.toBeDefined()
	})

	it('jede Kopie hat eigenes Salz und eigenen IV', async () => {
		const a = await verschluesseln('x', 'kennwort-kennwort', 1000)
		const b = await verschluesseln('x', 'kennwort-kennwort', 1000)
		expect(a.salz).not.toBe(b.salz)
		expect(a.iv).not.toBe(b.iv)
	})

	it('die HTML-Datei enthält keinen Klartext und keine ausführbaren Texte aus den Daten', async () => {
		const p = await verschluesseln('{"geheim":"Telefonnummer 0123"}', 'kennwort-kennwort', 1000)
		const html = htmlDatei(p, TEXTE, 'de"><x')
		expect(html).not.toContain('Telefonnummer')
		// Titel im <title> maskiert, im JSON-Block ohne „<“
		expect(html).toContain('<title>Handbuch &lt;/title&gt;&lt;script&gt;x()&lt;/script&gt;</title>')
		expect(html).not.toContain('</title><script>x()')
		expect(html).toContain('<html lang="de&quot;&gt;&lt;x">')
		const bloecke = html.match(/<script type="application\/json" id="(paket|texte)">([^<]*)<\/script>/g)
		expect(bloecke).toHaveLength(2)
	})

	it('Name der Einrichtung und Datum stehen nur im verschlüsselten Teil, die Datei hat eine CSP', async () => {
		const klar = kopieInhalt('Notfallhandbuch – Musterwerk GmbH', 'Erstellt am 11.12.2026', [
			{ id: 1, typ: 'text', titel: 'Erste Schritte', inhalt: { text: 'Ruhe bewahren' }, reihenfolge: 1, vorlage: null, geaendert: 0 },
		])
		const p = await verschluesseln(klar, 'kennwort-kennwort', 1000)
		const html = htmlDatei(p, { ...TEXTE, titel: 'Notfallhandbuch' }, 'de')
		expect(html).not.toContain('Musterwerk')
		expect(html).not.toContain('11.12.2026')
		expect(html).toContain('<title>Notfallhandbuch</title>')
		expect(html).toContain('<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; script-src \'unsafe-inline\'; style-src \'unsafe-inline\'; base-uri \'none\'; form-action \'none\'">')
		const d = JSON.parse(await entschluesseln(p, 'kennwort-kennwort'))
		expect(d.titel).toBe('Notfallhandbuch – Musterwerk GmbH')
		expect(d.erstellt).toBe('Erstellt am 11.12.2026')
		expect(d.abschnitte).toEqual([{ typ: 'text', titel: 'Erste Schritte', inhalt: { text: 'Ruhe bewahren' } }])
	})

	it('Mindestanforderung ans Kennwort', () => {
		expect(kennwortGut('aaaaaaaaaaaa')).toBe(false)
		expect(kennwortGut('abcabcabcabc')).toBe(false)
		expect(kennwortGut('abcdefabcdef')).toBe(false)
		expect(kennwortGut('kurz-1')).toBe(false)
		expect(kennwortGut('Pferd Batterie Heftklammer')).toBe(true)
		expect(kennwortGut('richtig-langes-kennwort')).toBe(true)
	})
})
