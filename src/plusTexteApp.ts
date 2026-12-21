// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Anzeigenamen der Inhaltspakete dieser App für den Abschnitt „Gepflegte Inhalte“ der Plus-Seite. Die Plus-Seite selbst
// (src/lizenz, Kopie des Lizenzpakets) kennt nur die Namen anderer Apps und zeigt sonst den Rohschlüssel. vite.config.ts
// leitet ihren Import von plusTexte.ts hierher um; alles andere kommt unverändert aus dem Lizenzpaket.
import { translate as t } from '@nextcloud/l10n'
import { inhaltName as paketName } from './lizenz/plusTexte.ts'

// Alles Übrige unverändert aus dem Lizenzpaket (bei neuen Exporten von plusTexte.ts hier ergänzen).
export {
	ablehnungText, appAnzeigename, datum, datumZeit, fehlerText, GITHUB_ISSUES, hinweisText, imTestText, imTestTextFuer,
	INHALTE_AENDERUNGEN, inhaltZustand, STORE_BEWERTUNG, tageBis,
} from './lizenz/plusTexte.ts'

/** Anzeigename eines Inhaltspakets; unbekannte Schlüssel bleiben roh. */
export function inhaltName(paket: string): string {
	switch (paket) {
	case 'fristprofile': return t('nis2cockpit', 'Deadline profiles')
	case 'massnahmen': return t('nis2cockpit', 'Catalogue of measures')
	case 'notfallvorlagen': return t('nis2cockpit', 'Emergency handbook templates')
	case 'oesterreich': return t('nis2cockpit', 'Austria checklist')
	case 'warnungen': return t('nis2cockpit', 'Security warnings')
	default: return paketName(paket)
	}
}
