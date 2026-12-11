<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Plus;

use OCA\Nis2Cockpit\Lizenz\FunktionenQuelle;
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
		];
	}

	#[\Override]
	public function plaetzeAusStufe(string $stufe): ?int {
		return match ($stufe) {
			'n1' => 0,
			'n2' => 0,
			'n3' => 0,
			'test' => 0,
			default => null,
		};
	}

	#[\Override]
	public function plaetzeBezeichnung(): ?string {
		// Stufen richten sich nach der Zahl der Beschäftigten (Angabe beim Kauf); die App zählt nichts.
		return null;
	}

	#[\Override]
	public function plaetzeGenutzt(): ?int {
		// Zählt die App selbst (siehe App-Plan); null = Anzeige ohne „x von y“. Wird nie an den Server gesendet.
		return null;
	}
}
