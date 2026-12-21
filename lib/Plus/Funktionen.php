<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Plus;

use OCA\Nis2Cockpit\Lizenz\FunktionenQuelle;
use OCA\Nis2Cockpit\Service\Plaetze;
use OCP\IL10N;

/**
 * Plus-Funktionen dieser App für das Lizenzpaket (Namen aus PLAN-0 3.8, Quelle der Wahrheit:
 * lizenz-server/config/lizenz.php). Diese Datei gehört der App – sie wird NICHT von lizenz-kopieren überschrieben.
 * Durchsetzung im App-Code: $this->lizenz->hat('<name>') serverseitig an jeder Plus-Aktion.
 *
 * @psalm-api
 */
class Funktionen implements FunktionenQuelle {
	public function __construct(
		private IL10N $l,
		private Plaetze $plaetze,
	) {
	}

	#[\Override]
	public function plusFunktionen(): array {
		return [
			'katalog' => $this->l->t('Maintained catalogue of measures'),
			'fristprofile' => $this->l->t('Maintained deadline profiles and reporting aids'),
			'bericht' => $this->l->t('Report for the management board'),
			'notfallhandbuch' => $this->l->t('Emergency handbook with annual review and offline copy'),
			'datenpanne' => $this->l->t('Data breach clock (GDPR)'),
			'at_modul' => $this->l->t('Austria: preparing the self-declaration (NISG 2026)'),
			'warnungen' => $this->l->t('Security warnings for your systems'),
		];
	}

	#[\Override]
	public function plaetzeAusStufe(string $stufe): ?int {
		return match ($stufe) {
			// Personen mit einer Rolle (muss zu lizenz-server/src/config/lizenz.php passen); 0 = unbegrenzt
			'n1' => 3,
			'n2' => 10,
			'n3' => 0,
			'test' => 3,
			default => null,
		};
	}

	#[\Override]
	public function plaetzeBezeichnung(): ?string {
		return $this->l->t('People with a role');
	}

	#[\Override]
	public function plaetzeGenutzt(): ?int {
		// Mitglieder der Bearbeiten-Gruppen, ohne Doppelte (Service\Plaetze). Wird nie an den Server gesendet.
		return $this->plaetze->genutzt();
	}
}
