<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Inhalt;

use OCA\Nis2Cockpit\Lizenz\InhaltQuelle;
use OCA\Nis2Cockpit\Service\Eingabe;
use OCA\Nis2Cockpit\Service\HandbuchDienst;
use OCA\Nis2Cockpit\Service\MassnahmenDienst;
use OCA\Nis2Cockpit\Service\Profile;
use OCA\Nis2Cockpit\Warnung\WarnPaket;

/**
 * Schemaprüfung der gepflegten Pakete (SCHNITTSTELLE 3.15, Punkt 4). Auch ein korrekt signiertes Paket wird nur
 * genommen, wenn JEDER Eintrag in JEDER Sprache die strenge Prüfung besteht – ein einziger fehlerhafter Eintrag lehnt
 * das ganze Paket ab (dann bleibt die bisherige Lieferung bzw. der Grundstand).
 *
 * Streng heißt: ablehnen statt reparieren. Zu lange Texte, unbekannte Schlüssel, zu viele Einträge, eine vorhandene
 * aber ungültige Portal-Adresse, Steuer-, Bidi- oder unsichtbare Zeichen (gleiche Prüfung wie Eingabe::text()) und
 * Sprachen mit anderen IDs als Deutsch machen das Paket ungültig. Das nachsichtige Lesen in den Diensten bleibt als
 * zweite Schicht.
 *
 * @psalm-api
 */
class Quelle implements InhaltQuelle {
	private const LISTE = [
		'fristprofile' => ['profile', 20],
		'massnahmen' => ['massnahmen', 500],
		'notfallvorlagen' => ['vorlagen', 100],
		'oesterreich' => ['gruppen', 50],
	];

	#[\Override]
	public function inhaltPakete(): array {
		return InhaltDienst::PAKETE;
	}

	#[\Override]
	public function inhaltPruefen(string $paket, array $inhalt): bool {
		// Sicherheitswarnungen: eigenes Format ohne Sprachteile (eine Liste für alle Sprachen)
		if ($paket === 'warnungen') {
			return WarnPaket::pruefen($inhalt);
		}
		$liste = self::LISTE[$paket] ?? null;
		if ($liste === null || !isset($inhalt['de']) || count($inhalt) > 30) {
			return false;
		}
		$deIds = null;
		/** @var mixed $teil */
		foreach (['de' => $inhalt['de']] + $inhalt as $sprache => $teil) {
			if (!is_string($sprache) || preg_match('/^[a-z]{2}(_[A-Z]{2})?$/D', $sprache) !== 1 || !is_array($teil)) {
				return false;
			}
			$ids = self::teil($paket, $teil, $liste[0], $liste[1]);
			if ($ids === null) {
				return false;
			}
			// Alle Sprachen enthalten dieselben Einträge wie Deutsch (gleiche IDs, gleiche Reihenfolge)
			$deIds ??= $ids;
			if ($ids !== $deIds) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Prüft einen Sprachteil; Rückgabe die IDs (bei Österreich auch die Punkt-IDs) oder null = ungültig.
	 *
	 * @param array<array-key, mixed> $teil
	 * @return list<string>|null
	 */
	private static function teil(string $paket, array $teil, string $schluessel, int $max): ?array {
		foreach (array_keys($teil) as $k) {
			if ($k !== 'hinweis' && $k !== $schluessel) {
				return null;
			}
		}
		/** @var mixed $hinweis */
		$hinweis = $teil['hinweis'] ?? '';
		/** @var mixed $eintraege */
		$eintraege = $teil[$schluessel] ?? null;
		if (!self::text($hinweis, 3000, false, true) || !is_array($eintraege) || !array_is_list($eintraege)
			|| $eintraege === [] || count($eintraege) > $max) {
			return null;
		}
		$ids = [];
		/** @var mixed $e */
		foreach ($eintraege as $e) {
			$id = match ($paket) {
				'fristprofile' => self::profil($e),
				'massnahmen' => self::massnahme($e),
				'notfallvorlagen' => self::vorlage($e),
				default => self::gruppe($e, $ids),
			};
			if ($id === null || in_array($id, $ids, true)) {
				return null;
			}
			$ids[] = $id;
		}
		return $ids;
	}

	/** Fristprofil: muss den Parser der App ohne jede Änderung bestehen (nichts gekürzt, gefiltert oder verworfen). */
	private static function profil(mixed $e): ?string {
		$n = Profile::normalisieren($e, 'paket', 1);
		if ($n === null || !self::deckt($e, $n) || !is_array($e) || !isset($e['titel'])) {
			return null;
		}
		// Titel des Profils und der Schritte sind einzeilig und nicht leer
		$einzeilig = [$n['titel']];
		foreach ($n['schritte'] as $s) {
			$einzeilig[] = $s['titel'];
			foreach ($s['felder'] as $f) {
				$einzeilig[] = $f['titel'];
			}
		}
		if ($n['portal'] !== null) {
			$einzeilig[] = $n['portal']['titel'];
		}
		foreach ($einzeilig as $t) {
			if (!self::text($t, 300, true, false)) {
				return null;
			}
		}
		return $n['id'];
	}

	/** Katalogeintrag: unverändert vom Parser angenommen, Titel einzeilig und nicht leer. */
	private static function massnahme(mixed $e): ?string {
		if (!is_array($e) || !self::deckt($e, MassnahmenDienst::katalogEintrag($e)) || !self::text($e['titel'] ?? null, 200, true, false)) {
			return null;
		}
		return self::id($e);
	}

	/**
	 * Notfallvorlage: feste Schlüssel je Typ, Längen wie bei Eingaben, Zeichenprüfung; danach muss der Parser der App
	 * sie annehmen.
	 */
	private static function vorlage(mixed $v): ?string {
		if (!is_array($v) || HandbuchDienst::vorlage($v) === null) {
			return null;
		}
		/** @var mixed $typ */
		$typ = $v['typ'] ?? null;
		$inhaltSchluessel = match ($typ) {
			'text' => 'text',
			'kontakte' => 'rollen',
			default => 'gruppen',
		};
		foreach (array_keys($v) as $k) {
			if (!in_array($k, ['id', 'typ', 'titel', 'beschreibung', $inhaltSchluessel], true)) {
				return null;
			}
		}
		if (!self::text($v['titel'] ?? null, 200, true, false) || !self::text($v['beschreibung'] ?? '', 2000, false, true)) {
			return null;
		}
		/** @var mixed $inhalt */
		$inhalt = $v[$inhaltSchluessel] ?? null;
		if ($typ === 'text') {
			if (!self::text($inhalt, 50000, false, true)) {
				return null;
			}
		} elseif ($typ === 'kontakte') {
			if (!is_array($inhalt) || !array_is_list($inhalt) || count($inhalt) > 60) {
				return null;
			}
			/** @var mixed $rolle */
			foreach ($inhalt as $rolle) {
				if (!self::text($rolle, 500, true, false)) {
					return null;
				}
			}
		} else {
			if (!is_array($inhalt) || !array_is_list($inhalt) || count($inhalt) > 30) {
				return null;
			}
			/** @var mixed $g */
			foreach ($inhalt as $g) {
				if (!is_array($g) || array_diff(array_keys($g), ['titel', 'punkte']) !== [] || !self::text($g['titel'] ?? '', 200, false, false)) {
					return null;
				}
				/** @var mixed $punkte */
				$punkte = $g['punkte'] ?? null;
				if (!is_array($punkte) || !array_is_list($punkte) || count($punkte) > 80) {
					return null;
				}
				/** @var mixed $p */
				foreach ($punkte as $p) {
					if (!self::text($p, 1000, true, true)) {
						return null;
					}
				}
			}
		}
		return self::id($v);
	}

	/**
	 * Gruppe der Prüfpunkte Österreich: id, titel, punkte [{id, titel, hilfe}]; Rückgabe die id oder null. Punkt-IDs
	 * werden an $ids angehängt (eindeutig über alle Gruppen und Teil des Sprachvergleichs).
	 *
	 * @param list<string> $ids
	 */
	private static function gruppe(mixed $g, array &$ids): ?string {
		if (!is_array($g) || array_diff(array_keys($g), ['id', 'titel', 'punkte']) !== []) {
			return null;
		}
		$id = self::id($g);
		/** @var mixed $punkte */
		$punkte = $g['punkte'] ?? null;
		if ($id === null || !self::text($g['titel'] ?? null, 200, true, false)
			|| !is_array($punkte) || !array_is_list($punkte) || $punkte === [] || count($punkte) > 200) {
			return null;
		}
		/** @var mixed $p */
		foreach ($punkte as $p) {
			if (!is_array($p) || array_diff(array_keys($p), ['id', 'titel', 'hilfe']) !== []) {
				return null;
			}
			$pid = self::id($p);
			if ($pid === null || in_array('punkt:' . $pid, $ids, true) || !self::text($p['titel'] ?? null, 500, true, false)
				|| !self::text($p['hilfe'] ?? '', 2000, false, true)) {
				return null;
			}
			$ids[] = 'punkt:' . $pid;
		}
		return $id;
	}

	/** @param array<array-key, mixed> $e */
	private static function id(array $e): ?string {
		/** @var mixed $id */
		$id = $e['id'] ?? null;
		return is_string($id) && preg_match('/^[a-z0-9-]{1,64}$/D', $id) === 1 ? $id : null;
	}

	/** Text: Zeichenkette, höchstens $max Zeichen, ohne Rand-Leerraum, gleiche Zeichenprüfung wie Eingabe::text(). */
	private static function text(mixed $v, int $max, bool $pflicht, bool $mehrzeilig): bool {
		return is_string($v) && Eingabe::zeichenOk($v, $mehrzeilig) && mb_strlen($v) <= $max && trim($v) === $v
			&& (!$pflicht || $v !== '');
	}

	/**
	 * Hat der Parser nichts verändert? Jeder Schlüssel des Rohwerts muss im Ergebnis mit gleichem Wert stehen (Listen
	 * gleich lang); vom Parser ergänzte Standardwerte sind erlaubt. Unbekannte Schlüssel, Kürzungen, gefilterte Zeichen
	 * und verworfene Werte fallen so auf.
	 */
	private static function deckt(mixed $roh, mixed $norm): bool {
		if (!is_array($roh)) {
			if (is_string($roh) && !Eingabe::zeichenOk($roh, true)) {
				return false;
			}
			return $roh === $norm;
		}
		if (!is_array($norm)) {
			return false;
		}
		if (array_is_list($roh) && $roh !== []) {
			if (!array_is_list($norm) || count($roh) !== count($norm)) {
				return false;
			}
		}
		/** @var mixed $wert */
		foreach ($roh as $k => $wert) {
			if (!array_key_exists($k, $norm) || !self::deckt($wert, $norm[$k])) {
				return false;
			}
		}
		return true;
	}
}
