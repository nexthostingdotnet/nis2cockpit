<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Diagnose;

use OCA\Nis2Cockpit\Db\Tabelle;
use OCA\Nis2Cockpit\Inhalt\InhaltDienst;
use OCA\Nis2Cockpit\Lizenz\Bereich;
use OCA\Nis2Cockpit\Lizenz\DiagnoseQuelle;
use OCA\Nis2Cockpit\Service\Zugriff;

/**
 * Beitrag dieser App zu Diagnosebericht und anonymer Nutzungsstatistik (Lizenzpaket). Diese Datei gehört der App.
 * Nur Zählwerte, Ja/Nein und feste Kürzel – nie Namen, Titel, Beschreibungen oder Inhalte von Vorfällen.
 * Schlüssel für nutzung()/funktionenAktiv() kennt der Lizenzserver (lizenz-server/config/lizenz.php → statistik).
 *
 * Die Nutzungsstatistik (nutzung, funktionenAktiv) enthält bewusst NICHTS über Vorfälle oder Datenpannen – weder eine
 * Anzahl noch „gab es welche“: Schon „0“ gegen „1-10“ verriete dem Hersteller, ob die Einrichtung einen
 * Sicherheitsvorfall oder eine Datenpanne hatte. Nur der Diagnosebericht (sieht nur der Admin, wird nie automatisch
 * gesendet) nennt die offenen Vorfälle als Bereich. Ebenso die Sicherheitswarnungen: Welche Software eingetragen ist und
 * welche Warnungen passen, verlässt die Nextcloud nie; der Diagnosebericht nennt nur die Anzahl der Einträge und der
 * offenen Treffer als Bereich.
 *
 * @psalm-api
 */
class AppDiagnose implements DiagnoseQuelle {
	public function __construct(
		private Tabelle $tabelle,
		private InhaltDienst $inhalte,
		private Zugriff $zugriff,
	) {
	}

	#[\Override]
	public function gesundheit(): array {
		$stand = [];
		foreach ($this->inhalte->stand() as $paket => $s) {
			$stand['content_' . $paket] = $s['zustand'] . ($s['version'] === null ? '' : ' v' . (string)$s['version']);
		}
		return [
			'register_entries' => Bereich::klein($this->tabelle->zaehle('nis2_eintrag')),
			'measures' => Bereich::klein($this->tabelle->zaehle('nis2_massnahme')),
			'incidents_open' => Bereich::klein($this->tabelle->zaehle('nis2_vorfall', ['status' => 'offen'])),
			'handbook_sections' => $this->tabelle->zaehle('nis2_handbuch'),
			'software_entries' => Bereich::klein($this->tabelle->zaehle('nis2_software')),
			'warnings_open' => Bereich::klein($this->tabelle->zaehle('nis2_warnung', ['status' => 'offen'])),
			'groups_edit_set' => $this->zugriff->gruppen(Zugriff::BEARBEITEN) !== [],
			'groups_read_set' => $this->zugriff->gruppen(Zugriff::LESEN) !== [],
		] + $stand;
	}

	#[\Override]
	public function nutzung(): array {
		return [
			'massnahmen' => $this->tabelle->zaehle('nis2_massnahme'),
			'eintraege' => $this->tabelle->zaehle('nis2_eintrag'),
		];
	}

	#[\Override]
	public function nutzungGross(): array {
		return [];
	}

	#[\Override]
	public function funktionenAktiv(): array {
		return [
			'katalog' => $this->tabelle->zaehle('nis2_massnahme') > 0 && $this->inhalte->paket('massnahmen') !== null,
			'notfallhandbuch' => $this->tabelle->zaehle('nis2_handbuch') > 0,
			'at_modul' => $this->tabelle->zaehle('nis2_punkt', ['modul' => 'at']) > 0,
			'gruppen' => $this->zugriff->gruppen(Zugriff::BEARBEITEN) !== [] || $this->zugriff->gruppen(Zugriff::LESEN) !== [],
		];
	}

	#[\Override]
	public function erweiterungen(): array {
		return [];
	}

	#[\Override]
	public function streng(): bool {
		// Vorfallbeschreibungen können vertraulich sein: keine Zeilen aus dem Nextcloud-Log in den Bericht
		return true;
	}
}
