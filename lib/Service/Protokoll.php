<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Service;

use OCA\Nis2Cockpit\Db\Tabelle;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Änderungsprotokoll und Nachweise. Jede Änderung wird mit Zeit, Person, Objekt und Aktion vermerkt – ohne Inhalte
 * (bei Zeitpunkten alt → neu, bei Texten nur, welches Feld geändert wurde). Nachweise (Kenntnisnahme des Berichts,
 * Prüfung des Notfallhandbuchs, Schulung der Geschäftsleitung) tragen eine kurze Notiz.
 *
 * Aufbewahrung (bewusste Entscheidung): Die App ändert und löscht Einträge NIE – es gibt nur vermerken(), keine Route,
 * keinen Befehl und keinen Hintergrundjob zum Ändern oder Löschen, und auch das Entfernen der App lässt die Tabelle
 * stehen. Ein automatisches Aufräumen gibt es nicht, weil die Einträge als Nachweis (Meldefristen, Kenntnisnahme)
 * jahrelang gebraucht werden können und die Aufbewahrungsfrist die Einrichtung festlegt, nicht die App. Die Einträge
 * sind klein; die Ansicht blättert (je 500), der Export enthält die neuesten EXPORT_MAX und die Gesamtzahl. Wer alte
 * Einträge entfernen muss, tut das bewusst in der Datenbank (Tabelle oc_nis2_protokoll).
 *
 * @psalm-api
 */
class Protokoll {
	public const NACHWEISE = ['kenntnis_bericht', 'pruefung_handbuch', 'schulung_leitung'];
	public const SEITE = 500;
	public const EXPORT_MAX = 50000;

	public function __construct(
		private Tabelle $tabelle,
		private ITimeFactory $zeit,
	) {
	}

	public function vermerken(string $uid, string $objekt, ?int $objektId, string $aktion, ?string $notiz = null): void {
		$this->tabelle->einfuegen('nis2_protokoll', [
			'zeit' => $this->zeit->getTime(),
			'nutzer' => $uid === '' ? null : $uid,
			'objekt' => substr($objekt, 0, 16),
			'objekt_id' => $objektId,
			'aktion' => substr($aktion, 0, 32),
			'notiz' => $notiz,
		]);
	}

	/** @return list<array{id: int, zeit: int, nutzer: ?string, objekt: string, objekt_id: ?int, aktion: string, notiz: ?string}> */
	public function liste(?string $objekt = null, ?int $objektId = null, int $grenze = 200, ?int $vorId = null): array {
		$gleich = [];
		if ($objekt !== null) {
			$gleich['objekt'] = $objekt;
		}
		if ($objektId !== null) {
			$gleich['objekt_id'] = $objektId;
		}
		$aus = [];
		foreach ($this->tabelle->jede('nis2_protokoll', $gleich, 'id', true, $grenze, [], $vorId) as $z) {
			$aus[] = self::zeile($z);
		}
		return $aus;
	}

	public function anzahl(): int {
		return $this->tabelle->zaehle('nis2_protokoll');
	}

	/** @return list<array{id: int, zeit: int, nutzer: ?string, objekt: string, objekt_id: ?int, aktion: string, notiz: ?string}> */
	public function nachweise(string $aktion, int $grenze = 50): array {
		return array_map(self::zeile(...), $this->tabelle->alle('nis2_protokoll', ['aktion' => $aktion], 'id', true, $grenze));
	}

	/** @param array<string, mixed> $z
	 * @return array{id: int, zeit: int, nutzer: ?string, objekt: string, objekt_id: ?int, aktion: string, notiz: ?string}
	 */
	private static function zeile(array $z): array {
		return [
			'id' => (int)$z['id'],
			'zeit' => (int)$z['zeit'],
			'nutzer' => isset($z['nutzer']) ? (string)$z['nutzer'] : null,
			'objekt' => (string)$z['objekt'],
			'objekt_id' => isset($z['objekt_id']) ? (int)$z['objekt_id'] : null,
			'aktion' => (string)$z['aktion'],
			'notiz' => isset($z['notiz']) ? (string)$z['notiz'] : null,
		];
	}
}
