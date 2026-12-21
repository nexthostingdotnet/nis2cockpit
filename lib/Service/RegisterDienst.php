<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Service;

use OCA\Nis2Cockpit\Db\Tabelle;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Register (kostenlos): Systeme, Dienstleister (Lieferkette) und Risiken. Zusatzfelder je Typ nur nach fester Liste.
 * „stufe“: 0 = nicht eingeschätzt, 1 = gering, 2 = mittel, 3 = hoch (Kritikalität bzw. Risikohöhe).
 *
 * @psalm-api
 * @psalm-type Eintrag = array{id: int, typ: string, name: string, beschreibung: string, verantwortlich: string|null, verantwortlich_name: string|null, stufe: int, daten: object, geaendert: int, geaendert_von: string|null}
 */
class RegisterDienst {
	public const TYPEN = ['system', 'dienstleister', 'risiko'];
	public const MAX = 2000;
	/** Typ => Feld => [Art, Grenze] */
	public const FELDER = [
		'system' => [
			'art' => ['text', 200], 'standort' => ['text', 200], 'sicherung' => ['text', 500], 'kritisch' => ['bool', 0],
		],
		'dienstleister' => [
			'leistung' => ['text', 500], 'vertrag' => ['text', 500], 'kontakt' => ['text', 500], 'avv' => ['bool', 0],
			'kritisch' => ['bool', 0], 'geprueft' => ['datum', 0],
		],
		'risiko' => [
			'wahrscheinlichkeit' => ['zahl', 4], 'auswirkung' => ['zahl', 4], 'behandlung' => ['wahl', 0], 'massnahmen' => ['ids', 50],
			'ueberpruefen' => ['datum', 0],
		],
	];
	public const BEHANDLUNG = ['', 'mindern', 'vermeiden', 'uebertragen', 'akzeptieren'];

	public function __construct(
		private Tabelle $tabelle,
		private Personen $personen,
		private Protokoll $protokoll,
		private ITimeFactory $zeit,
	) {
	}

	/** @return list<Eintrag> */
	public function liste(?string $typ = null): array {
		$gleich = $typ === null ? [] : ['typ' => Eingabe::wahl($typ, 'typ', self::TYPEN)];
		return array_map($this->aus(...), $this->tabelle->alle('nis2_eintrag', $gleich, 'name'));
	}

	/**
	 * @param array<array-key, mixed> $d
	 * @return Eintrag
	 */
	public function anlegen(array $d, string $uid): array {
		if ($this->tabelle->zaehle('nis2_eintrag') >= self::MAX) {
			throw Fehler::zustand('zu_viele');
		}
		$typ = Eingabe::wahl($d['typ'] ?? null, 'typ', self::TYPEN);
		$jetzt = $this->zeit->getTime();
		$werte = $this->werte($typ, $d) + ['typ' => $typ, 'erstellt' => $jetzt, 'geaendert' => $jetzt, 'geaendert_von' => $uid];
		$id = $this->tabelle->einfuegen('nis2_eintrag', $werte);
		$this->protokoll->vermerken($uid, 'eintrag', $id, 'angelegt', $typ);
		return $this->holen($id);
	}

	/**
	 * @param array<array-key, mixed> $d
	 * @return Eintrag
	 */
	public function aendern(int $id, array $d, string $uid): array {
		$alt = $this->zeile($id);
		$werte = $this->werte((string)$alt['typ'], $d) + ['geaendert' => $this->zeit->getTime(), 'geaendert_von' => $uid];
		$this->tabelle->aendern('nis2_eintrag', $id, $werte);
		$this->protokoll->vermerken($uid, 'eintrag', $id, 'geaendert', (string)$alt['typ']);
		return $this->holen($id);
	}

	public function loeschen(int $id, string $uid): void {
		$alt = $this->zeile($id);
		$this->tabelle->loeschen('nis2_eintrag', $id);
		$this->protokoll->vermerken($uid, 'eintrag', $id, 'geloescht', (string)$alt['typ'] . ': ' . (string)$alt['name']);
	}

	/** @return Eintrag */
	public function holen(int $id): array {
		return $this->aus($this->zeile($id));
	}

	/** @return array<string, mixed> */
	private function zeile(int $id): array {
		$z = $this->tabelle->finde('nis2_eintrag', $id);
		if ($z === null) {
			throw Fehler::nichtGefunden();
		}
		return $z;
	}

	/**
	 * @param array<array-key, mixed> $d
	 * @return array<string, string|int|null>
	 */
	private function werte(string $typ, array $d): array {
		$daten = Eingabe::objekt($d['daten'] ?? null, 'daten');
		$sauber = [];
		/** @var mixed $v */
		foreach ($daten as $k => $v) {
			$regel = self::FELDER[$typ][$k] ?? null;
			if ($regel === null) {
				throw Fehler::eingabe('daten');
			}
			[$art, $grenze] = $regel;
			$sauber[$k] = match ($art) {
				'text' => Eingabe::text($v, 'daten.' . $k, $grenze, false, true),
				'bool' => Eingabe::bool($v, 'daten.' . $k),
				'datum' => Eingabe::datum($v, 'daten.' . $k),
				'zahl' => Eingabe::zahl($v, 'daten.' . $k, 0, $grenze),
				'wahl' => Eingabe::wahl($v, 'daten.' . $k, self::BEHANDLUNG),
				'ids' => array_values(array_unique(array_map(static fn (mixed $x): int => Eingabe::zahl($x, 'daten.' . $k, 1, PHP_INT_MAX), Eingabe::liste($v, 'daten.' . $k, $grenze)))),
			};
		}
		return [
			'name' => Eingabe::text($d['name'] ?? null, 'name', 200, true),
			'beschreibung' => Eingabe::text($d['beschreibung'] ?? '', 'beschreibung', 10000, false, true),
			'verantwortlich' => $this->personen->pruefen($d['verantwortlich'] ?? null, 'verantwortlich'),
			'stufe' => Eingabe::zahl($d['stufe'] ?? 0, 'stufe', 0, 3),
			'daten' => Eingabe::json((object)$sauber),
		];
	}

	/**
	 * @param array<string, mixed> $z
	 * @return Eintrag
	 */
	private function aus(array $z): array {
		$verantwortlich = Zeile::textOderNull($z, 'verantwortlich');
		return [
			'id' => (int)$z['id'],
			'typ' => (string)$z['typ'],
			'name' => (string)$z['name'],
			'beschreibung' => (string)($z['beschreibung'] ?? ''),
			'verantwortlich' => $verantwortlich,
			'verantwortlich_name' => $this->personen->name($verantwortlich),
			'stufe' => (int)$z['stufe'],
			'daten' => (object)Eingabe::ausJson($z['daten'] ?? null),
			'geaendert' => (int)$z['geaendert'],
			'geaendert_von' => $this->personen->name(Zeile::textOderNull($z, 'geaendert_von')),
		];
	}
}
