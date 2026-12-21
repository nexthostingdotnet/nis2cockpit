<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Kleiner Zugriff auf die eigenen Tabellen. Tabellen- und Spaltennamen kommen nur aus dem App-Code (Konstanten der
 * Dienste), nie aus Anfragen; Werte gehen immer als Parameter in die Abfrage.
 *
 * @psalm-api
 */
class Tabelle {
	public const TABELLEN = ['nis2_eintrag', 'nis2_massnahme', 'nis2_vorfall', 'nis2_handbuch', 'nis2_punkt', 'nis2_protokoll', 'nis2_paket', 'nis2_software', 'nis2_warnung'];

	public function __construct(
		private IDBConnection $db,
	) {
	}

	private static function pruefe(string $tabelle): void {
		if (!in_array($tabelle, self::TABELLEN, true)) {
			throw new \InvalidArgumentException('unbekannte Tabelle');
		}
	}

	/**
	 * @param array<string, string|int|null> $gleich Spalte => Wert (null = IS NULL)
	 * @return list<array<string, mixed>>
	 */
	public function alle(string $tabelle, array $gleich = [], string $sortiere = 'id', bool $absteigend = false, int $grenze = 5000): array {
		return iterator_to_array($this->jede($tabelle, $gleich, $sortiere, $absteigend, $grenze), false);
	}

	/**
	 * Wie alle(), aber Zeile für Zeile (es liegt immer nur eine Zeile im Speicher) und auf Wunsch nur einige Spalten.
	 *
	 * @param array<string, string|int|null> $gleich Spalte => Wert (null = IS NULL)
	 * @param list<string> $spalten leer = alle
	 * @param ?int $vorId nur Zeilen mit kleinerer ID (Blättern)
	 * @return \Generator<int, array<string, mixed>>
	 */
	public function jede(string $tabelle, array $gleich = [], string $sortiere = 'id', bool $absteigend = false, int $grenze = 5000, array $spalten = [], ?int $vorId = null): \Generator {
		self::pruefe($tabelle);
		$q = $this->db->getQueryBuilder();
		$q->select(...($spalten === [] ? ['*'] : $spalten))->from($tabelle);
		foreach ($gleich as $spalte => $wert) {
			$q->andWhere($wert === null ? $q->expr()->isNull($spalte) : $q->expr()->eq($spalte, $q->createNamedParameter($wert, is_int($wert) ? IQueryBuilder::PARAM_INT : IQueryBuilder::PARAM_STR)));
		}
		if ($vorId !== null) {
			$q->andWhere($q->expr()->lt('id', $q->createNamedParameter($vorId, IQueryBuilder::PARAM_INT)));
		}
		$q->orderBy($sortiere, $absteigend ? 'DESC' : 'ASC')->setMaxResults($grenze);
		$r = $q->executeQuery();
		try {
			while (($zeile = $r->fetch()) !== false) {
				yield $zeile;
			}
		} finally {
			$r->closeCursor();
		}
	}

	/**
	 * Summe der Längen (Bytes) einiger Textspalten über die ganze Tabelle (Obergrenze der Gesamtgröße).
	 *
	 * @param list<string> $spalten
	 */
	public function summeLaenge(string $tabelle, array $spalten): int {
		self::pruefe($tabelle);
		$n = 0;
		foreach ($spalten as $spalte) {
			$q = $this->db->getQueryBuilder();
			$q->select($q->func()->sum($q->func()->octetLength($spalte)))->from($tabelle);
			$r = $q->executeQuery();
			$n += (int)$r->fetchOne();
			$r->closeCursor();
		}
		return $n;
	}

	/** @return array<string, mixed>|null */
	public function finde(string $tabelle, int $id): ?array {
		self::pruefe($tabelle);
		$q = $this->db->getQueryBuilder();
		$q->select('*')->from($tabelle)->where($q->expr()->eq('id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)));
		$r = $q->executeQuery();
		$zeile = $r->fetch();
		$r->closeCursor();
		/** @var array<string, mixed>|false $zeile */
		return $zeile === false ? null : $zeile;
	}

	/** @param array<string, string|int|null> $werte */
	public function einfuegen(string $tabelle, array $werte): int {
		self::pruefe($tabelle);
		$q = $this->db->getQueryBuilder();
		$q->insert($tabelle);
		foreach ($werte as $spalte => $wert) {
			$q->setValue($spalte, $q->createNamedParameter($wert, self::typ($wert)));
		}
		$q->executeStatement();
		return $q->getLastInsertId();
	}

	/** @param array<string, string|int|null> $werte */
	public function aendern(string $tabelle, int $id, array $werte): void {
		self::pruefe($tabelle);
		if ($werte === []) {
			return;
		}
		$q = $this->db->getQueryBuilder();
		$q->update($tabelle);
		foreach ($werte as $spalte => $wert) {
			$q->set($spalte, $q->createNamedParameter($wert, self::typ($wert)));
		}
		$q->where($q->expr()->eq('id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)))->executeStatement();
	}

	public function loeschen(string $tabelle, int $id): void {
		self::pruefe($tabelle);
		$q = $this->db->getQueryBuilder();
		$q->delete($tabelle)->where($q->expr()->eq('id', $q->createNamedParameter($id, IQueryBuilder::PARAM_INT)))->executeStatement();
	}

	/** @param array<string, string|int|null> $gleich */
	public function zaehle(string $tabelle, array $gleich = [], ?string $ab = null, int $abWert = 0): int {
		self::pruefe($tabelle);
		$q = $this->db->getQueryBuilder();
		$q->select($q->func()->count('*', 'n'))->from($tabelle);
		foreach ($gleich as $spalte => $wert) {
			$q->andWhere($wert === null ? $q->expr()->isNull($spalte) : $q->expr()->eq($spalte, $q->createNamedParameter($wert, is_int($wert) ? IQueryBuilder::PARAM_INT : IQueryBuilder::PARAM_STR)));
		}
		if ($ab !== null) {
			$q->andWhere($q->expr()->gte($ab, $q->createNamedParameter($abWert, IQueryBuilder::PARAM_INT)));
		}
		$r = $q->executeQuery();
		$n = (int)$r->fetchOne();
		$r->closeCursor();
		return $n;
	}

	public function atomar(callable $arbeit): mixed {
		$this->db->beginTransaction();
		try {
			/** @var mixed $r */
			$r = $arbeit();
			$this->db->commit();
			return $r;
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
	}

	private static function typ(string|int|null $wert): int {
		/** @var int $typ */
		$typ = match (true) {
			$wert === null => IQueryBuilder::PARAM_NULL,
			is_int($wert) => IQueryBuilder::PARAM_INT,
			default => IQueryBuilder::PARAM_STR,
		};
		return $typ;
	}
}
