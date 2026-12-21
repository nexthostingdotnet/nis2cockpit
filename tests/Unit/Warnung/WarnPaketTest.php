<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Tests\Unit\Warnung;

use OCA\Nis2Cockpit\Warnung\WarnPaket;
use PHPUnit\Framework\TestCase;

class WarnPaketTest extends TestCase {
	/** @return array<string, mixed> */
	private static function paket(array $warnungen = [], array $quellen = []): array {
		return [
			'format' => 1,
			'quellen' => $quellen ?: [
				'kev' => ['name' => 'Known Exploited Vulnerabilities', 'herausgeber' => 'CISA', 'lizenz' => 'CC0 1.0', 'url' => 'https://www.cisa.gov/known-exploited-vulnerabilities-catalog',
					'verweis' => 'https://www.cisa.gov/known-exploited-vulnerabilities-catalog?search_api_fulltext={id}', 'stand' => '2026-12-21', 'ok' => true],
			],
			'felder' => WarnPaket::FELDER,
			'warnungen' => $warnungen ?: [
				['kev', 'CVE-2026-90001', 'Fortinet FortiOS Heap-Based Buffer Overflow', [['Fortinet', 'FortiOS', '']], [], 9.8, 'kritisch', 2, '2026-12-18'],
				['bsi', 'WID-SEC-2026-0100', 'Apache HTTP Server: Schwachstelle', [['Apache Software Foundation', 'HTTP Server', '<2.4.66']], ['CVE-2026-90010', 'CVE-2026-90011'], null, 'hoch', 0, '2026-12-20'],
			],
			'aliase' => ['fortinet fortigate' => 'fortinet fortios'],
			'gekuerzt' => 0,
		];
	}

	public function testGueltigesPaket(): void {
		$p = self::paket();
		$this->assertTrue(WarnPaket::pruefen($p));
		$l = WarnPaket::lesen($p);
		$this->assertCount(2, $l['warnungen']);
		// leere CVE-Liste heißt: die ID ist die CVE
		$this->assertSame(['CVE-2026-90001'], $l['warnungen'][0]['cves']);
		$this->assertSame('kev:CVE-2026-90001', $l['warnungen'][0]['schluessel']);
		$this->assertSame(9.8, $l['warnungen'][0]['cvss']);
		$this->assertSame(['CVE-2026-90010', 'CVE-2026-90011'], $l['warnungen'][1]['cves']);
		$this->assertSame(['fortinet fortigate' => 'fortinet fortios'], $l['aliase']);
	}

	public function testLeeresPaketAusDemRepo(): void {
		// So kommt der Grundstand an: {} wird beim Lesen zu []
		$p = ['format' => 1, 'quellen' => [], 'felder' => WarnPaket::FELDER, 'warnungen' => [], 'aliase' => [], 'gekuerzt' => 0];
		$this->assertTrue(WarnPaket::pruefen($p));
	}

	public function testEinKaputterEintragLehntDasGanzePaketAb(): void {
		$kaputt = [
			// unbekanntes Feld oben
			self::paket() + ['mehr' => 1],
			['format' => 2] + self::paket(),
		];
		$basis = self::paket()['warnungen'][0];
		$varianten = [
			[2 => "Titel mit \u{202E}Bidi"],
			[2 => str_repeat('x', 201)],
			[1 => 'CVE 2026 1'],
			[3 => []],
			[3 => [['Fortinet', 'FortiOS']]],
			[4 => ['nicht-cve']],
			[5 => 11],
			[5 => '9.8'],
			[6 => 'egal'],
			[7 => 3],
			[7 => true],
			[8 => '2026-02-30'],
			[0 => 'KEV'],
		];
		foreach ($varianten as $v) {
			$w = $v + $basis;
			ksort($w);
			$kaputt[] = self::paket([$w]);
		}
		$kaputt[] = self::paket([array_slice($basis, 0, 8)]);
		foreach ($kaputt as $i => $p) {
			$this->assertFalse(WarnPaket::pruefen($p), 'Variante ' . $i);
		}
	}

	public function testQuelleStreng(): void {
		$q = self::paket()['quellen']['kev'];
		$this->assertFalse(WarnPaket::pruefen(self::paket([], ['KEV' => $q])));
		$this->assertFalse(WarnPaket::pruefen(self::paket([], ['kev' => $q + ['x' => 1]])));
		$this->assertFalse(WarnPaket::pruefen(self::paket([], ['kev' => ['ok' => 'ja'] + $q])));
		$this->assertFalse(WarnPaket::pruefen(self::paket([], ['kev' => ['stand' => 'gestern'] + $q])));
	}

	public function testLinksNurHttpsZuBekanntenHosts(): void {
		$this->assertSame('https://euvd.enisa.europa.eu/enisa/EUVD-2026-1', WarnPaket::link('https://euvd.enisa.europa.eu/enisa/{id}', 'EUVD-2026-1'));
		$this->assertNull(WarnPaket::link('https://example.com/{id}', 'CVE-2026-1'));
		$this->assertNull(WarnPaket::link('http://www.cisa.gov/{id}', 'CVE-2026-1'));
		$this->assertNull(WarnPaket::link('https://user@www.cisa.gov/{id}', 'CVE-2026-1'));
		$this->assertNull(WarnPaket::link('https://www.cisa.gov:8443/{id}', 'CVE-2026-1'));
		$this->assertNull(WarnPaket::link('https://www.cisa.gov/{id}', '../x'));
		$this->assertNull(WarnPaket::link('https://www.cisa.gov/', 'CVE-2026-1'));
		// fremdes Linkmuster im Paket: Paket gültig, aber kein Link
		$q = ['verweis' => 'https://boese.example/{id}', 'url' => 'javascript:alert(1)'] + self::paket()['quellen']['kev'];
		$p = self::paket([], ['kev' => $q]);
		$this->assertTrue(WarnPaket::pruefen($p));
		$l = WarnPaket::lesen($p);
		$this->assertNull($l['quellen']['kev']['verweis']);
		$this->assertNull($l['quellen']['kev']['url']);
	}
}
