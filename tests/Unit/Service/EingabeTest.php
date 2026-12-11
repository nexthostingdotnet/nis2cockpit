<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Tests\Unit\Service;

use OCA\Nis2Cockpit\Service\Eingabe;
use OCA\Nis2Cockpit\Service\Fehler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EingabeTest extends TestCase {
	/** @return array<string, array{string}> */
	public static function unsichtbar(): array {
		return [
			'C0' => ["a\x07b"],
			'DEL' => ["a\x7Fb"],
			'C1 (NEL)' => ["a\u{0085}b"],
			'arabische Richtungsmarke' => ["a\u{061C}b"],
			'Null-Breite-Leerzeichen' => ["a\u{200B}b"],
			'Null-Breite-Verbinder' => ["a\u{200D}b"],
			'Richtungsmarke' => ["a\u{200F}b"],
			'Zeilentrenner' => ["a\u{2028}b"],
			'Absatztrenner' => ["a\u{2029}b"],
			'Bidi-Überschreibung' => ["a\u{202E}b"],
			'Bidi-Isolierung' => ["a\u{2066}b"],
			'Wortverbinder' => ["a\u{2060}b"],
			'BOM' => ["\u{FEFF}ab"],
		];
	}

	#[DataProvider('unsichtbar')]
	public function testTextLehntSteuerBidiUndUnsichtbareZeichenAb(string $wert): void {
		$this->assertFalse(Eingabe::zeichenOk($wert, true));
		try {
			Eingabe::text($wert, 'titel', 200, false, true);
			$this->fail('nicht abgelehnt');
		} catch (Fehler $e) {
			$this->assertSame('eingabe', $e->kuerzel);
			$this->assertSame('titel', $e->feld);
		}
		$this->assertSame('ab', Eingabe::zeichenEntfernen($wert, true));
	}

	public function testZeilenumbruchNurMehrzeilig(): void {
		$this->assertSame("Zeile 1\nZeile 2", Eingabe::text("Zeile 1\r\nZeile 2", 'notiz', 100, false, true));
		$this->assertTrue(Eingabe::zeichenOk("a\tb\nc", true));
		$this->assertFalse(Eingabe::zeichenOk("a\nb", false));
		$this->expectException(Fehler::class);
		Eingabe::text("a\nb", 'titel', 100);
	}

	public function testNormaleTexteMitUmlautenUndEmojiBleiben(): void {
		$this->assertSame('Größe – „Test“ ✓ 😀', Eingabe::text('  Größe – „Test“ ✓ 😀 ', 'titel', 200));
		$this->assertFalse(Eingabe::zeichenOk("\xC3\x28", true), 'ungültiges UTF-8');
	}
}
