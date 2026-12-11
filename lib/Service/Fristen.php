<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Service;

/**
 * Reine Fristberechnung für die Schritte eines Profils (ohne Datenbank, ohne Uhr).
 *
 *  - Ein Schritt bezieht sich auf „kenntnis“ (Zeitpunkt der Kenntnis) oder auf einen früheren Schritt.
 *  - Bezug auf einen Schritt: Ist er erledigt, zählt der Zeitpunkt der Erledigung, sonst seine eigene Frist
 *    (vorläufig, damit man früh sieht, wann es ungefähr fällig wird). Hat der Bezug keine Frist und ist nicht
 *    erledigt, gibt es auch hier keine.
 *  - Frist: {stunden: n} oder {monate: n}; null = keine feste Frist (nur auf Ersuchen oder „unverzüglich“).
 *  - Monate werden kalendarisch addiert und am Monatsende gekappt (31.01. + 1 Monat = 28./29.02.).
 *
 * Die Werte kommen aus dem gewählten Profil; im Code ist keine Frist fest eingebaut.
 */
final class Fristen {
	public const MAX_STUNDEN = 24 * 366;
	public const MAX_MONATE = 24;

	/**
	 * @param list<array{id: string, frist: array{stunden?: int, monate?: int}|null, bezug: string}> $schritte
	 * @param array<string, int|null> $erledigt Schritt-ID => Zeitpunkt der Erledigung (null = offen)
	 * @return array<string, array{faellig: int|null, ab: int|null, vorlaeufig: bool}>
	 */
	public static function berechnen(array $schritte, int $kenntnis, array $erledigt): array {
		$aus = [];
		foreach ($schritte as $s) {
			$ab = null;
			$vorlaeufig = false;
			if ($s['bezug'] === 'kenntnis') {
				$ab = $kenntnis;
			} elseif (isset($aus[$s['bezug']])) {
				$bezug = $aus[$s['bezug']];
				$fertig = $erledigt[$s['bezug']] ?? null;
				if ($fertig !== null) {
					$ab = $fertig;
				} elseif ($bezug['faellig'] !== null) {
					$ab = $bezug['faellig'];
					$vorlaeufig = true;
				}
				$vorlaeufig = $vorlaeufig || ($fertig === null && $bezug['vorlaeufig']);
			}
			$faellig = $ab === null ? null : self::plus($ab, $s['frist']);
			$aus[$s['id']] = ['faellig' => $faellig, 'ab' => $ab, 'vorlaeufig' => $faellig !== null && $vorlaeufig];
		}
		return $aus;
	}

	/** @param array{stunden?: int, monate?: int}|null $frist */
	public static function plus(int $ab, ?array $frist): ?int {
		if ($frist === null) {
			return null;
		}
		if (isset($frist['stunden'])) {
			return $ab + $frist['stunden'] * 3600;
		}
		if (isset($frist['monate'])) {
			$d = (new \DateTimeImmutable('@' . $ab))->setTimezone(new \DateTimeZone('UTC'));
			$j = (int)$d->format('Y');
			$m = (int)$d->format('n') + $frist['monate'];
			$j += intdiv($m - 1, 12);
			$m = ($m - 1) % 12 + 1;
			$tag = min((int)$d->format('j'), (int)(new \DateTimeImmutable(sprintf('%04d-%02d-01', $j, $m), new \DateTimeZone('UTC')))->format('t'));
			return (new \DateTimeImmutable(sprintf('%04d-%02d-%02d %s', $j, $m, $tag, $d->format('H:i:s')), new \DateTimeZone('UTC')))->getTimestamp();
		}
		return null;
	}

	/**
	 * Erinnerungsstufe für eine offene Frist: „ueber“ (überschritten), „viertel“ (weniger als ein Viertel der Zeit
	 * übrig, höchstens aber 7 Tage vorher) oder null.
	 */
	public static function stufe(?int $ab, ?int $faellig, int $jetzt): ?string {
		if ($faellig === null) {
			return null;
		}
		if ($jetzt >= $faellig) {
			return 'ueber';
		}
		$gesamt = $ab === null ? 0 : $faellig - $ab;
		$rest = $faellig - $jetzt;
		$grenze = min(7 * 86400, max(3600, intdiv($gesamt, 4)));
		return $rest <= $grenze ? 'viertel' : null;
	}

	/**
	 * Prüft eine Frist-Angabe aus einem Profil streng: genau ein Schlüssel, ganze Zahl im erlaubten Bereich.
	 *
	 * @return array{stunden: int}|array{monate: int}|null|false false = ungültig
	 */
	public static function frist(mixed $f): array|null|false {
		if ($f === null) {
			return null;
		}
		if (!is_array($f) || count($f) !== 1) {
			return false;
		}
		if (isset($f['stunden']) && is_int($f['stunden']) && $f['stunden'] >= 1 && $f['stunden'] <= self::MAX_STUNDEN) {
			return ['stunden' => $f['stunden']];
		}
		if (isset($f['monate']) && is_int($f['monate']) && $f['monate'] >= 1 && $f['monate'] <= self::MAX_MONATE) {
			return ['monate' => $f['monate']];
		}
		return false;
	}
}
