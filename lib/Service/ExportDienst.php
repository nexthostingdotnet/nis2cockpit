<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Service;

use OCA\Nis2Cockpit\AppInfo\Application;
use OCA\Nis2Cockpit\Db\Tabelle;
use OCA\Nis2Cockpit\Warnung\WarnDienst;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Datenexport (immer kostenlos, auch ohne Plus): alles, was die App gespeichert hat, als eine JSON-Datei.
 *
 * @psalm-api
 */
class ExportDienst {
	public function __construct(
		private Einrichtung $einrichtung,
		private RegisterDienst $register,
		private MassnahmenDienst $massnahmen,
		private VorfallDienst $vorfaelle,
		private HandbuchDienst $handbuch,
		private Tabelle $tabelle,
		private Protokoll $protokoll,
		private WarnDienst $warnungen,
		private IAppManager $apps,
		private ITimeFactory $zeit,
	) {
	}

	public function alles(): array {
		$punkte = array_map(static fn (array $z): array => [
			'modul' => (string)$z['modul'], 'punkt' => (string)$z['punkt'], 'status' => (string)$z['status'],
			'notiz' => (string)($z['notiz'] ?? ''), 'geaendert' => (int)$z['geaendert'],
		], $this->tabelle->alle('nis2_punkt', [], 'id', false, 5000));
		return [
			'format' => 'nis2cockpit-export',
			'version' => 1,
			'app_version' => $this->apps->getAppVersion(Application::APP_ID),
			'erstellt' => gmdate('c', $this->zeit->getTime()),
			'einrichtung' => $this->einrichtung->lesen(),
			'register' => $this->register->liste(),
			'massnahmen' => $this->massnahmen->liste(),
			'vorfaelle' => $this->vorfaelle->alleVoll(),
			'handbuch' => $this->handbuch->liste(),
			'punkte' => $punkte,
			'software' => $this->warnungen->softwareListe(),
			'warnungen' => $this->warnungen->trefferListe(),
			// die neuesten Protokoll::EXPORT_MAX Einträge; die Gesamtzahl zeigt, ob ältere fehlen
			'protokoll' => $this->protokoll->liste(null, null, Protokoll::EXPORT_MAX),
			'protokoll_gesamt' => $this->protokoll->anzahl(),
		];
	}
}
