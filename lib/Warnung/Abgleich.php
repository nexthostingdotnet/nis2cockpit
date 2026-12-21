<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Warnung;

/**
 * Abgleich der eigenen Software mit der Warnliste – nur hier, in dieser Nextcloud.
 *
 * Regeln (bewusst eher zu viel als zu wenig, die Liste ist ein Hinweis, keine Prüfung):
 *  - Hersteller: gleich nach Normalisierung (klein, ohne Satzzeichen und Rechtsform wie „Inc.“, „GmbH“, „Corporation“)
 *    oder einer als ganze Wortfolge im anderen. Allgemeine Herstellerangaben der Quellen („Open Source“, „n/a“) zählen
 *    nicht; dann entscheidet das Produkt allein.
 *  - Produkt: leer = alle Produkte des Herstellers. Sonst passt es, wenn die Wörter des einen (ohne Herstellerwörter)
 *    alle im anderen stehen („Windows“ ↔ „Windows Server“). Warnungen nur mit Hersteller passen zu jedem Produkt.
 *  - Steht der Hersteller der Quelle am Anfang des eigenen Produkts, zählt das auch („Broadcom / VMware ESXi“).
 *  - Aliase aus dem Paket („fortinet fortigate“ → „fortinet fortios“) gelten zusätzlich, auch mit angehängtem Modell
 *    oder Jahrgang („FortiGate 60F“): Der Rest darf nur aus Wörtern mit Ziffern bestehen.
 *  - Version: nur wenn angegeben und die Quelle Bereiche nennt („<1.3.9g“, „7.0.0 - 7.4.5“, „1.0 <2.4“, „through 10.3“).
 *    Liegt die Version sicher außerhalb aller Bereiche, ist es kein Treffer. Einzelne Versionsnummern ohne Bereich
 *    (oft die behobene Version) und unklare Angaben schließen nichts aus. Ungenaue eigene Angaben („7.4“) stehen für
 *    alle Fassungen darunter. Nennt die Quelle je Zweig eine behobene Version („<8.4.17; <8.3.30“), zählt der eigene
 *    Zweig. Jahreszahlen („Exchange 2019“) lassen sich nicht mit Fassungsnummern vergleichen und schließen nichts aus.
 *
 * @psalm-api
 * @psalm-import-type Warnung from WarnPaket
 */
final class Abgleich {
	private const RECHTSFORMEN = ['inc', 'incorporated', 'corp', 'corporation', 'co', 'company', 'ltd', 'limited', 'llc', 'gmbh', 'ag',
		'se', 'sa', 'sas', 'bv', 'nv', 'plc', 'kg', 'the', 'project', 'foundation', 'technologies', 'technology', 'software', 'group',
		'international', 'holdings', 'systems', 'networks', 'labs', 'org', 'com', 'net', 'io'];
	/** Eine Versionsnummer (klein geschrieben): „7.4.9“, „1.3.9g“, „2.4.0p44“, „18.5.0-rc-1“, „7.2.1-69057“ */
	private const NUMMER = 'v?(\d+(?:\.\d+){0,5}(?:-?(?:rc|beta|alpha|b|p)[-.]?\d+|[a-z])?(?:-\d+){0,3})(?![\w.])';
	private const ALLGEMEIN = ['', 'open source', 'opensource', 'n a', 'na', 'unknown', 'various', 'multiple vendors', 'freie software'];

	/** Klein, nur Buchstaben/Ziffern/Leerzeichen, Leerraum zusammengefasst. */
	public static function norm(string $s): string {
		$s = mb_strtolower($s, 'UTF-8');
		$s = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $s) ?? '';
		return trim($s);
	}

	/** Anzeigename: der Hersteller nur einmal, auch wenn er im Produkt noch einmal steht („Fortinet FortiOS“, „WordPress“). */
	public static function name(string $h, string $p): string {
		$doppelt = self::norm($h) !== '' && str_starts_with(self::norm($p) . ' ', self::norm($h) . ' ');
		return trim($doppelt ? $p : $h . ' ' . $p);
	}

	/** Hersteller ohne Rechtsform. */
	public static function hersteller(string $s): string {
		$w = array_values(array_filter(explode(' ', self::norm($s)), static fn (string $x): bool => $x !== '' && !in_array($x, self::RECHTSFORMEN, true)));
		return implode(' ', $w);
	}

	/** @return list<string> */
	private static function woerter(string $s): array {
		return array_values(array_unique(array_filter(explode(' ', self::norm($s)), static fn (string $x): bool => $x !== '')));
	}

	private static function enthaelt(string $gross, string $klein): bool {
		return $klein !== '' && str_contains(' ' . $gross . ' ', ' ' . $klein . ' ');
	}

	public static function herstellerPasst(string $eigen, string $quelle): bool {
		$a = self::hersteller($eigen);
		$b = self::hersteller($quelle);
		if ($a === '' || $b === '') {
			return false;
		}
		return $a === $b || self::enthaelt($a, $b) || self::enthaelt($b, $a);
	}

	/** Beginnt das eigene Produkt mit dem Hersteller der Quelle („VMware ESXi“ unter „Broadcom“)? */
	public static function herstellerImProdukt(string $eigenP, string $quelle): bool {
		$b = self::hersteller($quelle);
		return $b !== '' && str_starts_with(self::hersteller($eigenP) . ' ', $b . ' ');
	}

	public static function allgemein(string $hersteller): bool {
		return in_array(self::norm($hersteller), self::ALLGEMEIN, true);
	}

	/**
	 * Passt ein Produkt der Quelle zu einem eigenen Eintrag? (Version wird getrennt geprüft.)
	 */
	public static function produktPasst(string $eigenH, string $eigenP, string $qH, string $qP): bool {
		$herstellerWoerter = array_merge(self::woerter($eigenH), self::woerter($qH));
		$up = array_values(array_diff(self::woerter($eigenP), $herstellerWoerter));
		$qp = array_values(array_diff(self::woerter($qP), $herstellerWoerter));
		if (self::allgemein($qH)) {
			// „Open Source / ProFTPD“: das Produkt der Quelle muss zum eigenen Hersteller oder Produkt passen
			$qpAllein = array_values(array_diff(self::woerter($qP), self::woerter($qH)));
			if ($qpAllein === []) {
				return false;
			}
			$eigen = array_merge(self::woerter($eigenH), self::woerter($eigenP));
			return array_diff($qpAllein, $eigen) === [] || ($up !== [] && array_diff($up, $qpAllein) === []);
		}
		if (!self::herstellerPasst($eigenH, $qH) && !self::herstellerImProdukt($eigenP, $qH)) {
			return false;
		}
		if ($up === [] || $qp === []) {
			return true;
		}
		return array_diff($up, $qp) === [] || array_diff($qp, $up) === [];
	}

	/**
	 * Treffer einer Warnung für einen eigenen Eintrag: das passende Produkt der Quelle (Hersteller, Produkt, Versionen)
	 * oder null.
	 *
	 * @param Warnung $w
	 * @param array<string, string> $aliase
	 * @return array{0: string, 1: string, 2: string}|null
	 */
	public static function treffer(string $h, string $p, string $version, array $w, array $aliase = []): ?array {
		$ziel = self::aliasZiel($h, $p, $aliase);
		$alias = $ziel !== null ? self::teilen($ziel, $h) : null;
		foreach ($w['produkte'] as $qp) {
			$passt = self::produktPasst($h, $p, $qp[0], $qp[1]) || ($alias !== null && self::produktPasst($alias[0], $alias[1], $qp[0], $qp[1]));
			if ($passt && self::versionBetroffen($version, $qp[2])) {
				return $qp;
			}
		}
		return null;
	}

	/**
	 * Ziel des passenden Alias: genau der eigene Eintrag oder sein Anfang, wenn der Rest nur Modell oder Jahrgang ist
	 * („fortigate 60f“, nicht „365 copilot“). Der Hersteller darf im Produkt noch einmal stehen („Microsoft / Microsoft 365“).
	 *
	 * @param array<string, string> $aliase
	 */
	public static function aliasZiel(string $h, string $p, array $aliase): ?string {
		$hn = self::norm($h);
		$pn = self::norm($p);
		if ($hn !== '' && str_starts_with($pn . ' ', $hn . ' ')) {
			$pn = trim(substr($pn, strlen($hn)));
		}
		$w = explode(' ', trim($hn . ' ' . $pn));
		for ($n = count($w); $n > 0; $n--) {
			$ziel = $aliase[implode(' ', array_slice($w, 0, $n))] ?? null;
			if ($ziel !== null) {
				return $ziel;
			}
			if (preg_match('/\d/', $w[$n - 1]) !== 1) {
				return null;
			}
		}
		return null;
	}

	/**
	 * Alias-Ziel „fortinet fortios“ in Hersteller und Produkt teilen (Hersteller wie beim eigenen Eintrag).
	 *
	 * @return array{0: string, 1: string}
	 */
	private static function teilen(string $ziel, string $eigenH): array {
		$h = self::norm($eigenH);
		if ($h !== '' && str_starts_with($ziel . ' ', $h . ' ')) {
			return [$eigenH, trim(substr($ziel, strlen($h)))];
		}
		$teile = explode(' ', $ziel, 2);
		return [$teile[0], $teile[1] ?? ''];
	}

	/**
	 * Ist die eigene Version laut Angabe der Quelle betroffen? Ohne eigene Version, ohne auswertbare Bereiche oder bei
	 * Zweifel: ja.
	 */
	public static function versionBetroffen(string $version, string $angabe): bool {
		$v = self::version($version);
		if ($v === null || trim($angabe) === '') {
			return true;
		}
		$teile = array_map(trim(...), explode(';', strtolower($angabe)));
		$unklar = false;
		$bereiche = 0;
		$obergrenzen = [];
		foreach ($teile as $teil) {
			$b = self::bereich($teil);
			if ($b === null) {
				$unklar = $unklar || self::nenntBereich($teil, $teile);
				continue;
			}
			[$von, $bis, $bisInkl] = $b;
			if (($von !== null && !self::gleicheArt($v, $von)) || ($bis !== null && !self::gleicheArt($v, $bis))) {
				$unklar = true;
				continue;
			}
			$bereiche++;
			if ($von === null && $bis !== null) {
				$obergrenzen[] = [$bis, $bisInkl];
			} elseif (($von === null || self::ab($v, $von)) && ($bis === null || self::bis($v, $bis, $bisInkl))) {
				return true;
			}
		}
		// „<8.4.17; <8.3.30“: Je Zweig ist eine andere Version die behobene. Nur die Grenzen mit der längsten
		// Übereinstimmung zählen; stimmt schon die erste Stelle nirgends, zählen alle.
		$naechste = 0;
		foreach ($obergrenzen as [$bis]) {
			$naechste = max($naechste, self::gemeinsam($v, $bis));
		}
		foreach ($obergrenzen as [$bis, $bisInkl]) {
			if (self::gemeinsam($v, $bis) === $naechste && self::bis($v, $bis, $bisInkl)) {
				return true;
			}
		}
		// Bereiche genannt und keiner trifft: nicht betroffen. Keine oder nicht lesbare Bereiche: unklar, also betroffen.
		return $bereiche === 0 || $unklar;
	}

	/** Versionsnummer am Anfang („v7.2.1“, „7.2 build 1234“) oder null. */
	public static function version(string $s): ?string {
		return preg_match('/^\s*' . self::NUMMER . '/', strtolower($s), $m) === 1 ? self::einheitlich($m[1]) : null;
	}

	/** „1.3.9g“ → „1.3.9.7“ und „7.2.1-69057“ → „7.2.1.69057“, damit version_compare() die Reihenfolge kennt. */
	private static function einheitlich(string $n): string {
		$n = preg_replace('/-(?=\d)/', '.', $n) ?? $n;
		return preg_replace_callback('/(?<=\d)([a-z])$/', static fn (array $m): string => '.' . (string)(ord($m[1]) - 96), $n) ?? $n;
	}

	/** Beide Jahreszahlen oder beide keine („2019“ gegenüber „15.2.1748“ sagt nichts aus). */
	private static function gleicheArt(string $a, string $b): bool {
		$jahr = static fn (string $x): bool => (int)$x >= 1990 && (int)$x <= 2100;
		return $jahr($a) === $jahr($b);
	}

	/** Zahl der gleichen Stellen von vorn, ohne die letzte eigene („1.13.2“ gehört zum Zweig 1.13, auch bei „<1.13.3; <1.13.2“). */
	private static function gemeinsam(string $a, string $b): int {
		$x = array_slice(explode('.', $a), 0, -1);
		$y = explode('.', $b);
		$n = 0;
		while (isset($x[$n], $y[$n]) && $x[$n] === $y[$n]) {
			$n++;
		}
		return $n;
	}

	/** Vergleich ohne Rücksicht auf Nullen am Ende („7.4“ = „7.4.0“). */
	private static function vergleich(string $a, string $b): int {
		$kurz = static fn (string $x): string => preg_replace('/(?:\.0+)+$/', '', $x) ?? $x;
		return version_compare($kurz($a), $kurz($b));
	}

	/** Ab $von? Eine ungenaue eigene Angabe („7.4“ bei „7.4.2“) zählt als ja. */
	private static function ab(string $v, string $von): bool {
		return self::vergleich($v, $von) >= 0 || str_starts_with($von, $v . '.');
	}

	/** Bis $bis? Eine ungenaue Grenze einschließlich („bis 10.3“) gilt auch für 10.3.5. */
	private static function bis(string $v, string $bis, bool $inklusive): bool {
		$c = self::vergleich($v, $bis);
		return $c < 0 || ($inklusive && ($c === 0 || str_starts_with($v, $bis . '.')));
	}

	/**
	 * Klingt eine nicht lesbare Angabe nach einem Bereich („all versions“, „<=V2 R1.1“)? Eine einzelne Nummer und die
	 * Wiederholung einer Grenze („<9.1.2; 9.1.2“) sind keiner.
	 *
	 * @param list<string> $teile
	 */
	private static function nenntBereich(string $t, array $teile): bool {
		foreach ($teile as $x) {
			if (preg_match('/^(.*?)<=?\s*(.+)$/', $x, $m) === 1 && trim($m[1] . $m[2]) === $t) {
				return false;
			}
		}
		return preg_match('/[<>≤≥]|\b(?:all|alle|through|before|prior|earlier|older|up to|until|bis|vor)\b|\d\.x\b/u', $t) === 1;
	}

	/**
	 * Ein Bereich aus der Angabe der Quelle (klein geschrieben): [von (einschließlich), bis, bis einschließlich] oder null
	 * (kein Bereich). Davor darf ein Produktname ohne Ziffern stehen („Data Center <10.2.9 (LTS)“).
	 *
	 * @return array{0: ?string, 1: ?string, 2: bool}|null
	 */
	private static function bereich(string $t): ?array {
		$n = self::NUMMER;
		$t = preg_replace('/\s*\([^()]*\)$/', '', $t) ?? $t;
		$t = preg_replace('/^[^\d<>=≤≥]*\s(?=[<>≤≥])/u', '', $t) ?? $t;
		if (preg_match('/^(<=|≤|<)\s*(?:[a-z]+-)?' . $n . '$/u', $t, $m) === 1) {
			return [null, self::einheitlich($m[2]), $m[1] !== '<'];
		}
		if (preg_match('/^(?:>=|≥)\s*' . $n . '$/u', $t, $m) === 1) {
			return [self::einheitlich($m[1]), null, false];
		}
		if (preg_match('/^(?:through|up to|bis|until)\s+' . $n . '$/', $t, $m) === 1
			|| preg_match('/^' . $n . '\s+(?:and|und)\s+(?:all\s+)?(?:prior|earlier|older|below|älter|früher)\b/u', $t, $m) === 1) {
			return [null, self::einheitlich($m[1]), true];
		}
		if (preg_match('/^(?:before|prior to|vor)\s+' . $n . '$/', $t, $m) === 1) {
			return [null, self::einheitlich($m[1]), false];
		}
		if (preg_match('/^' . $n . '(\s*(?:-|–|to|bis)\s*)' . $n . '$/u', $t, $m) === 1) {
			$von = self::einheitlich($m[1]);
			$bis = self::einheitlich($m[3]);
			// „7.2.1-69057“ ist eine Fassung mit Build-Nummer, kein Bereich
			if (($m[2] === '-' && str_contains($m[1], '.') && !str_contains($m[3], '.')) || self::vergleich($von, $bis) > 0) {
				return null;
			}
			return [$von, $bis, true];
		}
		if (preg_match('/^(?:>=|≥)?\s*' . $n . '\s*,?\s*(<=|≤|<)\s*' . $n . '$/u', preg_replace('/(?<=\d)\.x(?=\s)/', '', $t) ?? $t, $m) === 1) {
			return [self::einheitlich($m[1]), self::einheitlich($m[3]), $m[2] !== '<'];
		}
		return null;
	}
}
