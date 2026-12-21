// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

export type MassnahmeStatus = 'offen' | 'in_arbeit' | 'umgesetzt' | 'nicht_anwendbar'
export type VorfallArt = 'nis2' | 'datenpanne'

export interface Einrichtung {
	name: string
	land: 'de' | 'at' | 'eu'
	sektor: string
	einstufung: 'offen' | 'besonders_wichtig' | 'wichtig' | 'keine'
	registriert_am: string | null
	registrierung: string
	ansprechpartner: string
	schulung_leitung: string | null
	notiz: string
}

export interface Feld { id: string, titel: string, hilfe: string }

export interface Schritt {
	id: string
	titel: string
	frist: { stunden?: number, monate?: number } | null
	bezug: string
	optional: boolean
	beschreibung: string
	felder: Feld[]
}

export interface Profil {
	id: string
	art: VorfallArt
	land: string
	titel: string
	norm: string
	stelle: string
	portal: { titel: string, url: string } | null
	hinweis: string
	schritte: Schritt[]
	quelle: 'eingebaut' | 'paket'
	version: number
}

export interface Frist {
	faellig: number | null
	ab: number | null
	vorlaeufig: boolean
	erledigt: number | null
	optional: boolean
}

export interface SchrittStand {
	erledigt: number | null
	referenz: string
	notiz: string
	werte: Record<string, string>
}

export interface Vorfall {
	id: number
	art: VorfallArt
	titel: string
	beschreibung: string
	kenntnis: number
	einschaetzung: 'offen' | 'ja' | 'nein'
	status: 'offen' | 'abgeschlossen'
	profil: Profil | null
	schritte: Record<string, SchrittStand>
	fristen: Record<string, Frist>
	naechste: { schritt: string, faellig: number, ueberfaellig: boolean } | null
	erstellt: number
	geaendert: number
}

/** Kurze Zeile der Vorfall-Liste (ohne Beschreibung, Profil und Schrittstand) */
export interface VorfallZeile {
	id: number
	art: VorfallArt
	titel: string
	kenntnis: number
	einschaetzung: 'offen' | 'ja' | 'nein'
	status: 'offen' | 'abgeschlossen'
	profil_titel: string
	naechste: Vorfall['naechste']
	erstellt: number
	geaendert: number
}

export interface Massnahme {
	id: number
	titel: string
	beschreibung: string
	bereich: string
	status: MassnahmeStatus
	verantwortlich: string | null
	verantwortlich_name: string | null
	faellig: string | null
	nachweis: string
	katalog_id: string | null
	katalog_version: number | null
	geaendert: number
	geaendert_von: string | null
}

export interface KatalogEintrag {
	id: string
	bereich: string
	titel: string
	beschreibung: string
	nachweis: string
	norm: string
	uebernommen: boolean
}

export type EintragTyp = 'system' | 'dienstleister' | 'risiko'

export interface Eintrag {
	id: number
	typ: EintragTyp
	name: string
	beschreibung: string
	verantwortlich: string | null
	verantwortlich_name: string | null
	stufe: number
	daten: Record<string, string | number | boolean | number[] | null>
	geaendert: number
	geaendert_von: string | null
}

export interface Abschnitt {
	id: number
	typ: 'kontakte' | 'text' | 'checkliste'
	titel: string
	inhalt: {
		text?: string
		eintraege?: Array<{ rolle: string, name: string, vertretung: string, erreichbar: string, alternativ: string }>
		gruppen?: Array<{ titel: string, punkte: string[] }>
	}
	reihenfolge: number
	vorlage: string | null
	geaendert: number
}

export interface Vorlage {
	id: string
	typ: Abschnitt['typ']
	titel: string
	beschreibung: string
	inhalt: Abschnitt['inhalt']
}

export interface Nachweis { id: number, zeit: number, nutzer: string | null, objekt: string, objekt_id: number | null, aktion: string, notiz: string | null }

export interface InhaltStand { zustand: 'aktuell' | 'veraltet' | 'abgelaufen' | 'ohne_plus' | 'keins' | 'ungueltig', version: number | null, stand: string | null, pruefen_bis: string | null, letzter_abruf: string | null }

export interface Lage {
	einrichtung: Einrichtung
	massnahmen: {
		gesamt: number
		status: Record<MassnahmeStatus, number>
		bereiche: Record<string, Record<MassnahmeStatus, number>>
		ueberfaellig: Array<{ id: number, titel: string, faellig: string, verantwortlich_name: string | null }>
		ueberfaellig_anzahl: number
	}
	register: { system: number, dienstleister: number, risiko: number, risiken_hoch: Array<{ id: number, name: string, behandlung: string }>, dienstleister_kritisch: number }
	vorfaelle: {
		offen: Array<{ id: number, art: VorfallArt, titel: string, kenntnis: number, einschaetzung: string, naechste: Vorfall['naechste'] }>
		zwoelf_monate: Record<VorfallArt, number>
	}
	handbuch: { abschnitte: number, geprueft: number | null }
	warnungen: { offen: number, dringend: number }
	bericht_kenntnis: { zeit: number, notiz: string | null } | null
	jetzt: number
}

export interface Stand {
	lage: Lage
	darf_bearbeiten: boolean
	bereiche: Record<string, string>
	profile: Record<VorfallArt, Profil[]>
	vorschlag: Record<VorfallArt, string | null>
	inhalte: Record<string, InhaltStand>
}

export interface OesterreichPunkt { id: string, titel: string, hilfe: string, status: string, notiz: string, geaendert: number }
export interface Oesterreich {
	hinweis: string
	version: number | null
	stand: string | null
	gruppen: Array<{ id: string, titel: string, punkte: OesterreichPunkt[] }>
	plus: boolean
}

export type WarnStatus = 'offen' | 'nicht_betroffen' | 'erledigt'
export type Schwere = 'kritisch' | 'hoch' | 'mittel' | 'niedrig'

/** Eigenes System bzw. eigene Software für den Abgleich (bleibt in dieser Nextcloud). */
export interface Software {
	id: number
	hersteller: string
	produkt: string
	version: string
	eintrag_id: number | null
	eintrag_name: string | null
	verantwortlich: string | null
	verantwortlich_name: string | null
	offen: number
	/** Kommt der Name in der Warnliste vor? null = kein nutzbares Paket */
	bekannt: boolean | null
	geaendert: number
}

/** Treffer einer Sicherheitswarnung für einen Software-Eintrag. */
export interface Treffer {
	id: number
	software_id: number
	software: string
	quelle: string
	wid: string
	titel: string
	produkt: string
	versionen: string
	cves: string[]
	cvss: number | null
	schwere: Schwere | null
	/** 0 = nein, 1 = aktiv ausgenutzt, 2 = auch durch Ransomware */
	ausgenutzt: number
	datum: string
	im_paket: boolean
	status: WarnStatus
	notiz: string
	massnahme_id: number | null
	massnahme_titel: string | null
	link: string | null
	geaendert: number
	geaendert_von: string | null
}

export interface WarnQuelle { id: string, name: string, herausgeber: string, lizenz: string, url: string | null, stand: string | null, ok: boolean }

export interface WarnLage {
	paket: { zustand: InhaltStand['zustand'], version: number | null, stand: string | null, anzahl: number, gekuerzt: number, quellen: WarnQuelle[] }
	software: Software[]
	treffer: Treffer[]
	plus: boolean
	/** Neue Liste oder geänderte Software, noch nicht abgeglichen */
	abgleich_noetig: boolean
}
