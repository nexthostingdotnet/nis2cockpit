<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Tests\Unit\Warnung;

use OCA\Nis2Cockpit\Warnung\Abgleich;
use PHPUnit\Framework\TestCase;

class AbgleichTest extends TestCase {
	/** @param list<array{0: string, 1: string, 2: string}> $produkte */
	private static function w(array $produkte): array {
		return ['schluessel' => 'kev:CVE-2026-1', 'quelle' => 'kev', 'id' => 'CVE-2026-1', 'titel' => 'T', 'produkte' => $produkte, 'cves' => [],
			'cvss' => null, 'schwere' => null, 'ausgenutzt' => 1, 'datum' => '2026-12-01'];
	}

	public function testHerstellerOhneRechtsform(): void {
		$this->assertSame('microsoft', Abgleich::hersteller('Microsoft Corporation'));
		$this->assertSame('apache', Abgleich::hersteller('The Apache Software Foundation'));
		$this->assertTrue(Abgleich::herstellerPasst('Microsoft', 'Microsoft Corp.'));
		$this->assertTrue(Abgleich::herstellerPasst('Citrix', 'Citrix Systems, Inc.'));
		$this->assertFalse(Abgleich::herstellerPasst('Micro', 'Microsoft'));
		$this->assertFalse(Abgleich::herstellerPasst('Inc.', 'Microsoft Inc.'));
	}

	public function testAnzeigenameNenntDenHerstellerEinmal(): void {
		$this->assertSame('Fortinet FortiOS', Abgleich::name('Fortinet', 'Fortinet FortiOS'));
		$this->assertSame('WordPress', Abgleich::name('WordPress', 'WordPress'));
		$this->assertSame('Microsoft Windows', Abgleich::name('Microsoft', 'Windows'));
		$this->assertSame('Cisco', Abgleich::name('Cisco', ''));
	}

	public function testProduktUndHersteller(): void {
		// Produkt leer = alle Produkte des Herstellers
		$this->assertNotNull(Abgleich::treffer('Fortinet', '', '', self::w([['Fortinet', 'FortiOS', '']])));
		// Wörter des einen im anderen: Windows ↔ Windows Server 2022
		$this->assertNotNull(Abgleich::treffer('Microsoft', 'Windows', '', self::w([['Microsoft', 'Windows Server 2022', '']])));
		$this->assertNotNull(Abgleich::treffer('Microsoft', 'Windows Server', '', self::w([['Microsoft', 'Windows', '']])));
		// Herstellerwort im Produkt stört nicht
		$this->assertNotNull(Abgleich::treffer('Microsoft', 'Exchange Server', '', self::w([['Microsoft', 'Microsoft Exchange Server', '']])));
		// anderes Produkt, anderer Hersteller
		$this->assertNull(Abgleich::treffer('Microsoft', 'Exchange Server', '', self::w([['Microsoft', 'SharePoint', '']])));
		$this->assertNull(Abgleich::treffer('Fortinet', 'FortiOS', '', self::w([['Cisco', 'FortiOS', '']])));
		// Warnung nur mit Hersteller passt zu jedem Produkt
		$this->assertNotNull(Abgleich::treffer('Ivanti', 'Connect Secure', '', self::w([['Ivanti', '', '']])));
	}

	public function testAllgemeinerHerstellerZaehltNurDasProdukt(): void {
		$w = self::w([['Open Source', 'Graphviz', '<=16.1.3']]);
		$this->assertNotNull(Abgleich::treffer('Graphviz', '', '', $w));
		$this->assertNotNull(Abgleich::treffer('AT&T', 'Graphviz', '', $w));
		$this->assertNull(Abgleich::treffer('Open Source', 'Nextcloud', '', $w));
		$this->assertNull(Abgleich::treffer('Microsoft', '', '', $w));
	}

	public function testAlias(): void {
		$w = self::w([['Fortinet', 'FortiOS', '']]);
		$this->assertNull(Abgleich::treffer('Fortinet', 'FortiGate', '', $w));
		$aliase = ['fortinet fortigate' => 'fortinet fortios', 'microsoft 365' => 'microsoft office'];
		$this->assertNotNull(Abgleich::treffer('Fortinet', 'FortiGate', '', $w, $aliase));
		// angehängtes Modell oder Jahrgang stört nicht, ein anderes Produkt schon
		$this->assertNotNull(Abgleich::treffer('Fortinet', 'FortiGate 60F', '', $w, $aliase));
		$this->assertNull(Abgleich::treffer('Fortinet', 'FortiGate Cloud', '', $w, $aliase));
		$this->assertSame('microsoft office', Abgleich::aliasZiel('Microsoft', 'Microsoft 365', $aliase));
		$this->assertNull(Abgleich::aliasZiel('Microsoft', '365 Copilot', $aliase));
		$this->assertNull(Abgleich::aliasZiel('', '', $aliase));
	}

	public function testHerstellerDerQuelleStehtImProdukt(): void {
		$w = self::w([['VMware', 'ESXi', '']]);
		$this->assertNotNull(Abgleich::treffer('Broadcom', 'VMware ESXi', '', $w));
		$this->assertNull(Abgleich::treffer('Broadcom', 'VMware Workstation', '', $w));
		$this->assertNotNull(Abgleich::treffer('Canonical', 'Ubuntu', '', self::w([['Ubuntu', 'Ubuntu Linux', '']])));
		// nur am Anfang: ein Sicherungsprogramm für Microsoft 365 ist kein Microsoft-Produkt
		$this->assertNull(Abgleich::treffer('Veeam', 'Backup for Microsoft 365', '', self::w([['Microsoft', '365', '']])));
	}

	/** @return iterable<string, array{0: string, 1: string, 2: bool}> eigene Version, Angabe der Quelle, betroffen? */
	public static function versionen(): iterable {
		$zweige = '<8.4.17; 8.4.17; <8.3.30; 8.3.30; <8.2.37; 8.2.37';
		yield 'behobene Version im eigenen Zweig' => ['8.3.30', $zweige, false];
		yield 'ältere Version im eigenen Zweig' => ['8.3.29', $zweige, true];
		yield 'Zweig ohne eigene Grenze' => ['8.1.5', $zweige, true];
		yield 'neuer als alle Grenzen' => ['8.5.0', $zweige, false];
		yield 'zwei Grenzen im selben Zweig' => ['1.13.2', '<1.13.3; 1.13.3; <1.13.2; 1.13.2', true];
		yield 'ungenaue Angabe trifft den Bereich' => ['7.4', '7.4.2 - 7.4.9', true];
		yield 'nur die Hauptversion' => ['12', '12.0 - 12.3.2', true];
		yield 'Null am Ende' => ['7.4.0', '<7.4', false];
		yield 'Jahrgang gegen Fassungsnummer' => ['2019', '15.02.0 - 15.02.1748.39', true];
		yield 'Buchstabe am Ende' => ['1.3.9', '<1.3.9g', true];
		yield 'Buchstabe am Ende, behoben' => ['1.3.9g', '<1.3.9g', false];
		yield 'Patchstand' => ['2.4.0p44', '<2.5.0p24; 2.5.0p24; <2.4.0p44; 2.4.0p44', false];
		yield 'Patchstand älter' => ['2.4.0p43', '<2.5.0p24; 2.5.0p24; <2.4.0p44; 2.4.0p44', true];
		yield 'Build-Nummer ist kein Bereich' => ['8.0.0', '7.2.1-69057', true];
		yield 'und alle früheren' => ['10.0.6', '10.0.5 and all prior versions', false];
		yield 'Platzhalter' => ['5.2.5', '5.x <5.2.5', false];
		yield 'Produktname davor' => ['10.2.9', 'Data Center <10.2.9 (LTS)', false];
		yield 'nicht lesbarer Bereich schließt nichts aus' => ['11.0', '<=V2 R1.1.10; <9.0', true];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('versionen')]
	public function testVersionenWieInDenQuellen(string $eigen, string $angabe, bool $betroffen): void {
		$this->assertSame($betroffen, Abgleich::versionBetroffen($eigen, $angabe));
	}

	public function testVersionen(): void {
		$this->assertTrue(Abgleich::versionBetroffen('', '<2.4.66'));
		$this->assertTrue(Abgleich::versionBetroffen('2.4.62', '<2.4.66'));
		$this->assertFalse(Abgleich::versionBetroffen('2.4.66', '<2.4.66'));
		$this->assertTrue(Abgleich::versionBetroffen('2.4.66', '<=2.4.66'));
		$this->assertTrue(Abgleich::versionBetroffen('7.2.5', '7.0.0 - 7.4.5'));
		$this->assertFalse(Abgleich::versionBetroffen('7.6.0', '7.0.0 - 7.4.5'));
		$this->assertTrue(Abgleich::versionBetroffen('7.6.0', '7.0.0 - 7.4.5; 7.6.0 - 7.6.2'));
		$this->assertTrue(Abgleich::versionBetroffen('1.5', '1.0 <2.4'));
		$this->assertFalse(Abgleich::versionBetroffen('0.9', '1.0 <2.4'));
		$this->assertFalse(Abgleich::versionBetroffen('10.4', 'through 10.3'));
		$this->assertFalse(Abgleich::versionBetroffen('5.0', 'before 5.0'));
		// einzelne Version ohne Bereich und unklare Angaben schließen nichts aus
		$this->assertTrue(Abgleich::versionBetroffen('3.0', '2.1'));
		$this->assertTrue(Abgleich::versionBetroffen('3.0', 'all versions'));
		$this->assertTrue(Abgleich::versionBetroffen('neueste', '<1.0'));
		// mit Version: Treffer nur, wenn ein Bereich passt
		$w = self::w([['Apache Software Foundation', 'HTTP Server', '<2.4.66']]);
		$this->assertNotNull(Abgleich::treffer('Apache', 'HTTP Server', '2.4.58', $w));
		$this->assertNull(Abgleich::treffer('Apache', 'HTTP Server', '2.4.66', $w));
	}
}
