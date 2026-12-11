<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Service;

/**
 * Strenge Prüfung von Eingaben: feste Längen, feste Auswahlwerte, keine Steuerzeichen. Fehler nennen nur den
 * Feldnamen (Fehler::eingabe), nie den Wert.
 *
 * @psalm-api
 */
final class Eingabe {
	/**
	 * Unsichtbare und umschaltende Zeichen, die in keinem Text der App stehen dürfen (Eingaben und gepflegte Pakete):
	 * C1-Steuerzeichen, arabische Richtungsmarke, Null-Breite-Zeichen (U+200B–200D), Richtungsmarken (U+200E/200F),
	 * Zeilen-/Absatztrenner (U+2028/2029), Bidi-Einbettungen und -Isolierungen (U+202A–202E, U+2066–2069), unsichtbare
	 * Operatoren (U+2060–2064) und das Byte-Order-Mark (U+FEFF). Die C0-Zeichen prüft das Muster je nach Mehrzeiligkeit.
	 */
	private const UNSICHTBAR = '\x{0080}-\x{009F}\x{061C}\x{200B}-\x{200F}\x{2028}\x{2029}\x{202A}-\x{202E}\x{2060}-\x{2064}\x{2066}-\x{2069}\x{FEFF}';

	/** @return non-empty-string */
	private static function muster(bool $mehrzeilig): string {
		return $mehrzeilig
			? '/[\x00-\x08\x0B-\x1F\x7F' . self::UNSICHTBAR . ']/u'
			: '/[\x00-\x1F\x7F' . self::UNSICHTBAR . ']/u';
	}

	/**
	 * Gemeinsame Zeichenprüfung für Eingaben und Pakettexte: gültiges UTF-8 ohne Steuer-, Bidi- und unsichtbare Zeichen
	 * (Zeilenumbruch und Tab nur, wenn $mehrzeilig; „\r\n“ gilt als Zeilenumbruch).
	 */
	public static function zeichenOk(string $wert, bool $mehrzeilig): bool {
		return mb_check_encoding($wert, 'UTF-8') && preg_match(self::muster($mehrzeilig), str_replace("\r\n", "\n", $wert)) === 0;
	}

	/** Für nachsichtiges Lesen (zweite Schicht): dieselben Zeichen entfernen statt ablehnen. */
	public static function zeichenEntfernen(string $wert, bool $mehrzeilig): string {
		if (!mb_check_encoding($wert, 'UTF-8')) {
			return '';
		}
		return preg_replace(self::muster($mehrzeilig), '', str_replace("\r\n", "\n", $wert)) ?? '';
	}

	/** Text ohne Steuerzeichen (Zeilenumbruch und Tab nur, wenn $mehrzeilig), getrimmt, höchstens $max Zeichen. */
	public static function text(mixed $wert, string $feld, int $max, bool $pflicht = false, bool $mehrzeilig = false): string {
		if ($wert === null) {
			$wert = '';
		}
		if (!is_string($wert)) {
			throw Fehler::eingabe($feld);
		}
		if (!self::zeichenOk($wert, $mehrzeilig)) {
			throw Fehler::eingabe($feld);
		}
		$wert = str_replace("\r\n", "\n", $wert);
		$wert = trim($wert);
		if (mb_strlen($wert) > $max || ($pflicht && $wert === '')) {
			throw Fehler::eingabe($feld);
		}
		return $wert;
	}

	/** @param list<string> $erlaubt */
	public static function wahl(mixed $wert, string $feld, array $erlaubt): string {
		if (!is_string($wert) || !in_array($wert, $erlaubt, true)) {
			throw Fehler::eingabe($feld);
		}
		return $wert;
	}

	public static function zahl(mixed $wert, string $feld, int $min, int $max): int {
		if (is_string($wert) && preg_match('/^-?\d{1,12}$/D', $wert) === 1) {
			$wert = (int)$wert;
		}
		if (!is_int($wert) || $wert < $min || $wert > $max) {
			throw Fehler::eingabe($feld);
		}
		return $wert;
	}

	/** Datum JJJJ-MM-TT oder null/leer. */
	public static function datum(mixed $wert, string $feld): ?string {
		if ($wert === null || $wert === '') {
			return null;
		}
		if (!is_string($wert) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $wert, $m) !== 1 || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])
			|| (int)$m[1] < 1970 || (int)$m[1] > 2200) {
			throw Fehler::eingabe($feld);
		}
		return $wert;
	}

	public static function bool(mixed $wert, string $feld): bool {
		if (!is_bool($wert)) {
			throw Fehler::eingabe($feld);
		}
		return $wert;
	}

	/** Nutzerkennung (nur Format; ob es den Nutzer gibt, prüft der Aufrufer). */
	public static function uid(mixed $wert, string $feld): ?string {
		if ($wert === null || $wert === '') {
			return null;
		}
		if (!is_string($wert) || strlen($wert) > 64 || preg_match('/[\x00-\x1F\x7F]/', $wert) === 1) {
			throw Fehler::eingabe($feld);
		}
		return $wert;
	}

	/** @return list<mixed> */
	public static function liste(mixed $wert, string $feld, int $max): array {
		if ($wert === null) {
			return [];
		}
		if (!is_array($wert) || !array_is_list($wert) || count($wert) > $max) {
			throw Fehler::eingabe($feld);
		}
		return $wert;
	}

	/** @return array<string, mixed> */
	public static function objekt(mixed $wert, string $feld): array {
		if ($wert === null || $wert === []) {
			return [];
		}
		if (!is_array($wert) || array_is_list($wert)) {
			throw Fehler::eingabe($feld);
		}
		/** @var array<string, mixed> $wert */
		return $wert;
	}

	public static function json(mixed $wert): string {
		return json_encode($wert, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
	}

	/** @return array<array-key, mixed> */
	public static function ausJson(mixed $text): array {
		if (!is_string($text) || $text === '') {
			return [];
		}
		try {
			/** @var mixed $a */
			$a = json_decode($text, true, 32, JSON_THROW_ON_ERROR);
		} catch (\JsonException) {
			return [];
		}
		return is_array($a) ? $a : [];
	}
}
