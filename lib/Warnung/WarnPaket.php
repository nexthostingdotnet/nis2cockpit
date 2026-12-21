<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Warnung;

use OCA\Nis2Cockpit\Service\Eingabe;

/**
 * Inhaltspaket „warnungen“ (Plus): die ganze Liste aktueller Sicherheitswarnungen, die der Lizenzserver täglich aus
 * öffentlichen Quellen zusammenstellt (CISA KEV, ENISA EUVD, BSI CERT-Bund). Welche davon diese Organisation betrifft,
 * rechnet nur diese Nextcloud aus (Abgleich); die Liste der eigenen Systeme verlässt sie nie.
 *
 * Format 1: {"format":1,"quellen":{q:{name,herausgeber,lizenz,url,verweis,stand,ok}},"felder":[…],
 * "warnungen":[[quelle,id,titel,[[hersteller,produkt,versionen]],[cves],cvss|null,schwere|null,ausgenutzt 0-2,datum]],
 * "aliase":{"hersteller produkt":"hersteller produkt"},"gekuerzt":n}
 *
 * pruefen() ist streng (SCHNITTSTELLE 3.15, Punkt 4): ein einziger kaputter Eintrag lehnt das ganze Paket ab.
 * Links baut die App selbst aus dem Muster der Quelle, und nur zu den bekannten Hosts der Quellen.
 *
 * @psalm-api
 * @psalm-type Warnung = array{schluessel: string, quelle: string, id: string, titel: string, produkte: list<array{0: string, 1: string, 2: string}>, cves: list<string>, cvss: float|null, schwere: string|null, ausgenutzt: int, datum: string}
 * @psalm-type QuelleInfo = array{name: string, herausgeber: string, lizenz: string, url: string|null, verweis: string|null, stand: string|null, ok: bool}
 */
final class WarnPaket {
	public const FELDER = ['quelle', 'id', 'titel', 'produkte', 'cves', 'cvss', 'schwere', 'ausgenutzt', 'datum'];
	public const SCHWERE = ['kritisch', 'hoch', 'mittel', 'niedrig'];
	public const MAX_WARNUNGEN = 20000;
	/** Hosts, zu denen die App Links baut (Muster „verweis“ der Quelle bzw. ihre Startseite) */
	public const HOSTS = ['www.cisa.gov', 'euvd.enisa.europa.eu', 'wid.cert-bund.de'];

	/** Strenge Schemaprüfung des ganzen Pakets. @param array<array-key, mixed> $p */
	public static function pruefen(array $p): bool {
		$erlaubt = ['format', 'quellen', 'felder', 'warnungen', 'aliase', 'gekuerzt'];
		foreach (array_keys($p) as $k) {
			if (!in_array($k, $erlaubt, true)) {
				return false;
			}
		}
		if (($p['format'] ?? null) !== 1 || ($p['felder'] ?? null) !== self::FELDER || !is_int($p['gekuerzt'] ?? null) || $p['gekuerzt'] < 0) {
			return false;
		}
		/** @var mixed $quellen */
		$quellen = $p['quellen'] ?? null;
		if (!is_array($quellen) || count($quellen) > 10) {
			return false;
		}
		/** @var mixed $q */
		foreach ($quellen as $name => $q) {
			if (!is_string($name) || preg_match('/^[a-z]{2,10}$/D', $name) !== 1 || self::quelle($q) === null) {
				return false;
			}
		}
		/** @var mixed $aliase */
		$aliase = $p['aliase'] ?? null;
		if (!is_array($aliase) || count($aliase) > 500) {
			return false;
		}
		/** @var mixed $nach */
		foreach ($aliase as $von => $nach) {
			if (!is_string($von) || self::text($von, 80, true) === null || self::text($nach, 80, true) === null) {
				return false;
			}
		}
		/** @var mixed $liste */
		$liste = $p['warnungen'] ?? null;
		if (!is_array($liste) || !array_is_list($liste) || count($liste) > self::MAX_WARNUNGEN) {
			return false;
		}
		/** @var mixed $w */
		foreach ($liste as $w) {
			if (self::warnung($w) === null) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Geprüftes Paket in Arbeitsform. Einträge, die (zweite Schicht) nicht passen, fallen weg.
	 *
	 * @param array<array-key, mixed> $p
	 * @return array{warnungen: list<Warnung>, quellen: array<string, QuelleInfo>, aliase: array<string, string>, gekuerzt: int}
	 */
	public static function lesen(array $p): array {
		$warnungen = [];
		/** @var mixed $w */
		foreach (is_array($p['warnungen'] ?? null) ? $p['warnungen'] : [] as $w) {
			$x = self::warnung($w);
			if ($x !== null) {
				$warnungen[] = $x;
			}
		}
		$quellen = [];
		/** @var array<array-key, mixed> $roh */
		$roh = is_array($p['quellen'] ?? null) ? $p['quellen'] : [];
		foreach (array_keys($roh) as $name) {
			$x = is_string($name) ? self::quelle($roh[$name]) : null;
			if (is_string($name) && $x !== null) {
				$quellen[$name] = $x;
			}
		}
		$aliase = [];
		/** @var array<array-key, mixed> $roh */
		$roh = is_array($p['aliase'] ?? null) ? $p['aliase'] : [];
		foreach (array_keys($roh) as $von) {
			/** @var mixed $nach */
			$nach = $roh[$von];
			if (is_string($von) && is_string($nach)) {
				$aliase[Abgleich::norm($von)] = Abgleich::norm($nach);
			}
		}
		/** @var mixed $gekuerzt */
		$gekuerzt = $p['gekuerzt'] ?? null;
		return ['warnungen' => $warnungen, 'quellen' => $quellen, 'aliase' => $aliase, 'gekuerzt' => is_int($gekuerzt) ? $gekuerzt : 0];
	}

	/** Link zu einer Warnung aus dem Muster der Quelle, nur https und nur zu bekannten Hosts; sonst null. */
	public static function link(?string $muster, string $id): ?string {
		if ($muster === null) {
			return null;
		}
		if (!str_contains($muster, '{id}') || preg_match('/^[A-Za-z0-9-]{3,40}$/D', $id) !== 1) {
			return null;
		}
		return self::sichereUrl(str_replace('{id}', rawurlencode($id), $muster));
	}

	public static function sichereUrl(mixed $url): ?string {
		if (!is_string($url) || strlen($url) > 300) {
			return null;
		}
		$t = parse_url($url);
		if (!is_array($t) || ($t['scheme'] ?? '') !== 'https' || isset($t['user']) || isset($t['pass']) || isset($t['port'])
			|| !in_array($t['host'] ?? '', self::HOSTS, true) || preg_match('/[\s"\'<>\\\\]/', $url) === 1) {
			return null;
		}
		return $url;
	}

	/** @return QuelleInfo|null */
	private static function quelle(mixed $q): ?array {
		if (!is_array($q)) {
			return null;
		}
		foreach (array_keys($q) as $k) {
			if (!in_array($k, ['name', 'herausgeber', 'lizenz', 'url', 'verweis', 'stand', 'ok'], true)) {
				return null;
			}
		}
		/** @var mixed $stand */
		$stand = $q['stand'] ?? null;
		if (self::text($q['name'] ?? null, 120, true) === null || self::text($q['herausgeber'] ?? null, 160, true) === null || self::text($q['lizenz'] ?? null, 160, true) === null
			|| !is_bool($q['ok'] ?? null) || ($stand !== null && self::datum($stand) === null)
			|| !is_string($q['url'] ?? null) || !is_string($q['verweis'] ?? null) || strlen((string)$q['url']) > 300 || strlen((string)$q['verweis']) > 300) {
			return null;
		}
		/** @var string $name */
		$name = $q['name'];
		/** @var string $herausgeber */
		$herausgeber = $q['herausgeber'];
		/** @var string $lizenz */
		$lizenz = $q['lizenz'];
		$verweis = (string)$q['verweis'];
		return [
			'name' => $name, 'herausgeber' => $herausgeber, 'lizenz' => $lizenz,
			'url' => self::sichereUrl($q['url']),
			// Muster nur, wenn es mit {id} eingesetzt eine sichere Adresse ergibt
			'verweis' => self::link($verweis, 'CVE-2026-0001') !== null ? $verweis : null,
			'stand' => is_string($stand) ? $stand : null, 'ok' => (bool)$q['ok'],
		];
	}

	/** @return Warnung|null */
	private static function warnung(mixed $w): ?array {
		if (!is_array($w) || !array_is_list($w) || count($w) !== 9) {
			return null;
		}
		/** @var mixed $quelle */
		$quelle = $w[0];
		/** @var mixed $id */
		$id = $w[1];
		$titel = self::text($w[2], 200, true);
		/** @var mixed $produkte */
		$produkte = $w[3];
		/** @var mixed $cves */
		$cves = $w[4];
		/** @var mixed $cvss */
		$cvss = $w[5];
		/** @var mixed $schwere */
		$schwere = $w[6];
		/** @var mixed $ausgenutzt */
		$ausgenutzt = $w[7];
		$datum = self::datum($w[8]);
		if (!is_string($quelle) || preg_match('/^[a-z]{2,10}$/D', $quelle) !== 1 || !is_string($id) || preg_match('/^[A-Za-z0-9-]{3,40}$/D', $id) !== 1
			|| $titel === null || !is_array($produkte) || !array_is_list($produkte) || $produkte === [] || count($produkte) > 12
			|| !is_array($cves) || !array_is_list($cves) || count($cves) > 30
			|| !($cvss === null || ((is_float($cvss) || is_int($cvss)) && $cvss >= 0 && $cvss <= 10))
			|| !($schwere === null || (is_string($schwere) && in_array($schwere, self::SCHWERE, true)))
			|| !is_int($ausgenutzt) || $ausgenutzt < 0 || $ausgenutzt > 2 || $datum === null) {
			return null;
		}
		$p = [];
		/** @var mixed $e */
		foreach ($produkte as $e) {
			if (!is_array($e) || !array_is_list($e) || count($e) !== 3) {
				return null;
			}
			$h = self::text($e[0], 80, true);
			$pr = self::text($e[1], 80, false);
			$v = self::text($e[2], 120, false);
			if ($h === null || $pr === null || $v === null) {
				return null;
			}
			$p[] = [$h, $pr, $v];
		}
		$c = [];
		/** @var mixed $cve */
		foreach ($cves as $cve) {
			if (!is_string($cve) || preg_match('/^CVE-\d{4}-\d{4,9}$/D', $cve) !== 1) {
				return null;
			}
			$c[] = $cve;
		}
		// Leere Liste heißt: die ID ist selbst die CVE (KEV, spart Platz im Paket)
		if ($c === [] && preg_match('/^CVE-\d{4}-\d{4,9}$/D', $id) === 1) {
			$c = [$id];
		}
		return [
			'schluessel' => $quelle . ':' . $id, 'quelle' => $quelle, 'id' => $id, 'titel' => $titel, 'produkte' => $p, 'cves' => $c,
			'cvss' => $cvss === null ? null : (float)$cvss, 'schwere' => $schwere, 'ausgenutzt' => $ausgenutzt, 'datum' => $datum,
		];
	}

	/** Der Text, wenn er passt (Länge, Pflicht, keine Steuer- oder unsichtbaren Zeichen), sonst null. */
	private static function text(mixed $s, int $max, bool $pflicht): ?string {
		return is_string($s) && mb_strlen($s) <= $max && (!$pflicht || trim($s) !== '') && Eingabe::zeichenOk($s, false) ? $s : null;
	}

	/** Gültiges Datum JJJJ-MM-TT oder null. */
	private static function datum(mixed $s): ?string {
		if (!is_string($s) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $s, $m) !== 1) {
			return null;
		}
		return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $s : null;
	}
}
