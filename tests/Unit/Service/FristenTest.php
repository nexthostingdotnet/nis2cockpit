<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Tests\Unit\Service;

use OCA\Nis2Cockpit\Service\Fristen;
use PHPUnit\Framework\TestCase;

class FristenTest extends TestCase {
	private const H = 3600;

	/** 24 h / 72 h / 1 Monat wie im EU-Profil; die Werte kommen im Test von außen, nicht aus dem Code */
	private const SCHRITTE = [
		['id' => 'fruehwarnung', 'frist' => ['stunden' => 24], 'bezug' => 'kenntnis'],
		['id' => 'meldung', 'frist' => ['stunden' => 72], 'bezug' => 'kenntnis'],
		['id' => 'abschluss', 'frist' => ['monate' => 1], 'bezug' => 'meldung'],
		['id' => 'frei', 'frist' => null, 'bezug' => 'kenntnis'],
	];

	public function testFristenAbKenntnis(): void {
		$k = gmmktime(10, 15, 0, 12, 11, 2026);
		$f = Fristen::berechnen(self::SCHRITTE, $k, []);
		$this->assertSame($k + 24 * self::H, $f['fruehwarnung']['faellig']);
		$this->assertSame($k + 72 * self::H, $f['meldung']['faellig']);
		$this->assertFalse($f['meldung']['vorlaeufig']);
		$this->assertNull($f['frei']['faellig']);
	}

	public function testFolgeschrittVorlaeufigBisVorgaengerErledigt(): void {
		$k = gmmktime(10, 0, 0, 12, 11, 2026);
		$f = Fristen::berechnen(self::SCHRITTE, $k, []);
		// ohne Erledigung: einen Monat nach der FRIST der Meldung, vorläufig
		$this->assertSame(gmmktime(10, 0, 0, 1, 14, 2027), $f['abschluss']['faellig']);
		$this->assertTrue($f['abschluss']['vorlaeufig']);

		$erledigt = gmmktime(9, 0, 0, 12, 12, 2026);
		$f = Fristen::berechnen(self::SCHRITTE, $k, ['meldung' => $erledigt]);
		$this->assertSame(gmmktime(9, 0, 0, 1, 12, 2027), $f['abschluss']['faellig']);
		$this->assertFalse($f['abschluss']['vorlaeufig']);
	}

	public function testMonateAmMonatsendeGekappt(): void {
		$this->assertSame(gmmktime(8, 0, 0, 2, 28, 2027), Fristen::plus(gmmktime(8, 0, 0, 1, 31, 2027), ['monate' => 1]));
		$this->assertSame(gmmktime(8, 0, 0, 2, 29, 2028), Fristen::plus(gmmktime(8, 0, 0, 1, 31, 2028), ['monate' => 1]));
		$this->assertSame(gmmktime(8, 0, 0, 1, 15, 2028), Fristen::plus(gmmktime(8, 0, 0, 11, 15, 2027), ['monate' => 2]));
		$this->assertSame(gmmktime(8, 0, 0, 12, 15, 2028), Fristen::plus(gmmktime(8, 0, 0, 12, 15, 2026), ['monate' => 24]));
	}

	public function testStufe(): void {
		$this->assertNull(Fristen::stufe(0, null, 100));
		$this->assertSame('ueber', Fristen::stufe(0, 24 * self::H, 24 * self::H));
		$this->assertNull(Fristen::stufe(0, 24 * self::H, 17 * self::H));
		$this->assertSame('viertel', Fristen::stufe(0, 24 * self::H, 18 * self::H));
		$monat = 30 * 24 * self::H;
		$this->assertNull(Fristen::stufe(0, $monat, $monat - 8 * 24 * self::H));
		$this->assertSame('viertel', Fristen::stufe(0, $monat, $monat - 7 * 24 * self::H));
	}

	public function testFristAngabeStreng(): void {
		$this->assertNull(Fristen::frist(null));
		$this->assertSame(['stunden' => 24], Fristen::frist(['stunden' => 24]));
		$this->assertSame(['monate' => 1], Fristen::frist(['monate' => 1]));
		foreach ([['stunden' => 0], ['stunden' => '24'], ['stunden' => 24 * 367], ['monate' => 25], ['stunden' => 1, 'monate' => 1], ['tage' => 3], 'x', []] as $falsch) {
			$this->assertFalse(Fristen::frist($falsch), json_encode($falsch) ?: '');
		}
	}
}
