<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Service;

use OCA\Nis2Cockpit\AppInfo\Application;
use OCP\IAppConfig;

/**
 * Stammdaten der Einrichtung (IAppConfig, ein JSON-Wert). Die App entscheidet nicht, ob die Einrichtung unter NIS2
 * fällt: „einstufung“ ist die eigene Einschätzung der Einrichtung, „offen“ ist ausdrücklich erlaubt.
 *
 * @psalm-api
 */
class Einrichtung {
	public const SCHLUESSEL = 'einrichtung';
	public const LAENDER = ['de', 'at', 'eu'];
	public const EINSTUFUNGEN = ['offen', 'besonders_wichtig', 'wichtig', 'keine'];
	public const LEER = [
		'name' => '',
		'land' => 'eu',
		'sektor' => '',
		'einstufung' => 'offen',
		'registriert_am' => null,
		'registrierung' => '',
		'ansprechpartner' => '',
		'schulung_leitung' => null,
		'notiz' => '',
	];

	public function __construct(
		private IAppConfig $config,
	) {
	}

	/** @return array{name: string, land: string, sektor: string, einstufung: string, registriert_am: ?string, registrierung: string, ansprechpartner: string, schulung_leitung: ?string, notiz: string} */
	public function lesen(): array {
		$d = Eingabe::ausJson($this->config->getValueString(Application::APP_ID, self::SCHLUESSEL, '', lazy: true));
		try {
			return $this->pruefen($d + self::LEER);
		} catch (Fehler) {
			return self::LEER;
		}
	}

	/**
	 * @param array<array-key, mixed> $d
	 * @return array{name: string, land: string, sektor: string, einstufung: string, registriert_am: ?string, registrierung: string, ansprechpartner: string, schulung_leitung: ?string, notiz: string}
	 */
	public function pruefen(array $d): array {
		return [
			'name' => Eingabe::text($d['name'] ?? '', 'name', 200),
			'land' => Eingabe::wahl($d['land'] ?? 'eu', 'land', self::LAENDER),
			'sektor' => Eingabe::text($d['sektor'] ?? '', 'sektor', 200),
			'einstufung' => Eingabe::wahl($d['einstufung'] ?? 'offen', 'einstufung', self::EINSTUFUNGEN),
			'registriert_am' => Eingabe::datum($d['registriert_am'] ?? null, 'registriert_am'),
			'registrierung' => Eingabe::text($d['registrierung'] ?? '', 'registrierung', 200),
			'ansprechpartner' => Eingabe::text($d['ansprechpartner'] ?? '', 'ansprechpartner', 500, false, true),
			'schulung_leitung' => Eingabe::datum($d['schulung_leitung'] ?? null, 'schulung_leitung'),
			'notiz' => Eingabe::text($d['notiz'] ?? '', 'notiz', 5000, false, true),
		];
	}

	/**
	 * @param array<array-key, mixed> $d
	 * @return array{name: string, land: string, sektor: string, einstufung: string, registriert_am: ?string, registrierung: string, ansprechpartner: string, schulung_leitung: ?string, notiz: string}
	 */
	public function speichern(array $d): array {
		$neu = $this->pruefen($d);
		$this->config->setValueString(Application::APP_ID, self::SCHLUESSEL, Eingabe::json($neu), lazy: true);
		return $neu;
	}

	public function land(): string {
		return $this->lesen()['land'];
	}
}
