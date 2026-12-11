<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Tests\Unit\Inhalt;

use OCA\Nis2Cockpit\Inhalt\InhaltDienst;
use OCA\Nis2Cockpit\Inhalt\Quelle;
use OCA\Nis2Cockpit\Service\Profile;
use PHPUnit\Framework\TestCase;

class QuelleTest extends TestCase {
	private const ORDNER = __DIR__ . '/../../../../../lizenz-server/src/inhalte/nis2cockpit';

	private Quelle $quelle;

	protected function setUp(): void {
		$this->quelle = new Quelle();
	}

	/** @return array<array-key, mixed> */
	private function paket(string $name): array {
		$datei = self::ORDNER . '/' . $name . '/0001.json';
		if (!is_file($datei)) {
			$this->markTestSkipped('Inhaltspakete liegen nicht neben der App (nur im vollen Repo)');
		}
		$j = json_decode((string)file_get_contents($datei), true, 32, JSON_THROW_ON_ERROR);
		$this->assertIsArray($j);
		$this->assertSame('nis2cockpit', $j['app']);
		$this->assertSame($name, $j['paket']);
		$this->assertIsArray($j['inhalt']);
		return $j['inhalt'];
	}

	public function testPaketeWieInDerServerKonfiguration(): void {
		$this->assertSame(InhaltDienst::PAKETE, $this->quelle->inhaltPakete());
	}

	public function testMitgelieferteInhaltspaketeBestehenDieSchemapruefung(): void {
		foreach (array_keys(InhaltDienst::PAKETE) as $name) {
			$inhalt = $this->paket($name);
			$this->assertTrue($this->quelle->inhaltPruefen($name, $inhalt), $name);
			$this->assertLessThan(512 * 1024, strlen(json_encode($inhalt, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: ''), $name);
		}
	}

	public function testEinFehlerhafterEintragLehntDasGanzePaketAb(): void {
		$inhalt = $this->paket('massnahmen');
		$kaputt = $inhalt;
		$kaputt['de']['massnahmen'][3]['bereich'] = 'b99';
		$this->assertFalse($this->quelle->inhaltPruefen('massnahmen', $kaputt));

		$doppelt = $inhalt;
		$doppelt['de']['massnahmen'][1]['id'] = $doppelt['de']['massnahmen'][0]['id'];
		$this->assertFalse($this->quelle->inhaltPruefen('massnahmen', $doppelt));

		$fremd = $inhalt;
		$fremd['de']['script'] = 'x';
		$this->assertFalse($this->quelle->inhaltPruefen('massnahmen', $fremd));

		$sprache = $inhalt;
		$sprache['../x'] = $inhalt['de'];
		$this->assertFalse($this->quelle->inhaltPruefen('massnahmen', $sprache));

		$this->assertFalse($this->quelle->inhaltPruefen('massnahmen', ['en' => $inhalt['de']]), 'Deutsch ist Pflicht');
		$this->assertFalse($this->quelle->inhaltPruefen('unbekannt', $inhalt));
	}

	public function testFristprofileOhneKreiseUndNurMitHttps(): void {
		$inhalt = $this->paket('fristprofile');
		$kreis = $inhalt;
		$kreis['de']['profile'][0]['schritte'][0]['bezug'] = $kreis['de']['profile'][0]['schritte'][1]['id'] ?? 'x';
		$this->assertFalse($this->quelle->inhaltPruefen('fristprofile', $kreis));

		$frist = $inhalt;
		$frist['de']['profile'][0]['schritte'][0]['frist'] = ['stunden' => -1];
		$this->assertFalse($this->quelle->inhaltPruefen('fristprofile', $frist));

		// eine Portal-Adresse ohne https wird nie angezeigt
		$p = Profile::normalisieren(['id' => 'x', 'art' => 'nis2', 'land' => 'de', 'portal' => ['titel' => 'P', 'url' => 'javascript:alert(1)'],
			'schritte' => [['id' => 'a', 'bezug' => 'kenntnis', 'frist' => ['stunden' => 24]]]], 'paket', 1);
		$this->assertNotNull($p);
		$this->assertNull($p['portal']);
	}

	/** Strenge Prüfung (Befund 5): ablehnen statt kürzen, filtern oder verwerfen. */
	public function testStrengAblehnenStattReparieren(): void {
		$inhalt = $this->paket('massnahmen');
		$fall = static function (callable $aendern) use ($inhalt): array {
			$k = $inhalt;
			$aendern($k);
			return $k;
		};
		$this->assertFalse($this->quelle->inhaltPruefen('massnahmen', $fall(function (array &$k): void {
			$k['de']['massnahmen'][0]['titel'] = str_repeat('x', 201);
		})), 'zu langer Titel wird nicht gekürzt');
		$this->assertFalse($this->quelle->inhaltPruefen('massnahmen', $fall(function (array &$k): void {
			$k['de']['massnahmen'][0]['extra'] = 'x';
		})), 'unbekannter Schlüssel im Eintrag');
		$this->assertFalse($this->quelle->inhaltPruefen('massnahmen', $fall(function (array &$k): void {
			$k['de']['massnahmen'][0]['beschreibung'] = 7;
		})), 'falscher Typ');
		$this->assertFalse($this->quelle->inhaltPruefen('massnahmen', $fall(function (array &$k): void {
			$k['de']['massnahmen'][0]['titel'] = "Zeile\nzwei";
		})), 'mehrzeiliger Titel');
		foreach (["\u{202E}", "\u{200B}", "\u{FEFF}", "\u{0085}", "\u{2028}", "\x07"] as $zeichen) {
			$this->assertFalse($this->quelle->inhaltPruefen('massnahmen', $fall(function (array &$k) use ($zeichen): void {
				$k['de']['massnahmen'][1]['nachweis'] = 'Nachweis ' . $zeichen . 'x';
			})), 'Zeichen U+' . bin2hex(mb_convert_encoding($zeichen, 'UTF-32BE')));
			$this->assertFalse($this->quelle->inhaltPruefen('massnahmen', $fall(function (array &$k) use ($zeichen): void {
				$k['de']['hinweis'] = 'Hinweis ' . $zeichen;
			})));
		}
	}

	public function testAlleSprachenMitDenselbenIds(): void {
		$inhalt = $this->paket('massnahmen');
		$en = $inhalt['de'];
		array_pop($en['massnahmen']);
		$this->assertFalse($this->quelle->inhaltPruefen('massnahmen', ['de' => $inhalt['de'], 'en' => $en]));
		$this->assertTrue($this->quelle->inhaltPruefen('massnahmen', ['de' => $inhalt['de'], 'en' => $inhalt['de']]));
	}

	public function testFristprofileStreng(): void {
		$inhalt = $this->paket('fristprofile');
		$http = $inhalt;
		$http['de']['profile'][0]['portal'] = ['titel' => 'Portal', 'url' => 'http://www.bsi.bund.de'];
		$this->assertFalse($this->quelle->inhaltPruefen('fristprofile', $http), 'vorhandene, aber ungültige Portal-Adresse');
		$benutzer = $inhalt;
		$benutzer['de']['profile'][0]['portal'] = ['titel' => 'Portal', 'url' => 'https://www.bsi.bund.de@boese.example/'];
		$this->assertFalse($this->quelle->inhaltPruefen('fristprofile', $benutzer));
		$ip = $inhalt;
		$ip['de']['profile'][0]['portal'] = ['titel' => 'Portal', 'url' => 'https://192.168.1.1/'];
		$this->assertFalse($this->quelle->inhaltPruefen('fristprofile', $ip));

		$felder = $inhalt;
		$felder['de']['profile'][0]['schritte'][0]['felder'] = array_map(static fn (int $i): array => ['id' => 'f' . $i, 'titel' => 'F', 'hilfe' => ''], range(1, 31));
		$this->assertFalse($this->quelle->inhaltPruefen('fristprofile', $felder), 'mehr als 30 Felder werden nicht abgeschnitten');

		$optional = $inhalt;
		$optional['de']['profile'][0]['schritte'][0]['optional'] = 'ja';
		$this->assertFalse($this->quelle->inhaltPruefen('fristprofile', $optional));

		// Plausibilität: Pflichtschritt ab Kenntnis mit einer Frist von einem Jahr
		$lang = $inhalt;
		$lang['de']['profile'][0]['schritte'][0]['frist'] = ['stunden' => 24 * 365];
		$lang['de']['profile'][0]['schritte'][0]['bezug'] = 'kenntnis';
		$lang['de']['profile'][0]['schritte'][0]['optional'] = false;
		$this->assertFalse($this->quelle->inhaltPruefen('fristprofile', $lang));
	}

	public function testVorlagenUndOesterreichStreng(): void {
		$vorlagen = $this->paket('notfallvorlagen');
		$fremd = $vorlagen;
		$fremd['de']['vorlagen'][0]['text'] = 'passt nicht zum Typ';
		$this->assertFalse($this->quelle->inhaltPruefen('notfallvorlagen', $fremd));
		$lang = $vorlagen;
		$lang['de']['vorlagen'][0]['titel'] = str_repeat('x', 201);
		$this->assertFalse($this->quelle->inhaltPruefen('notfallvorlagen', $lang));

		$at = $this->paket('oesterreich');
		$bidi = $at;
		$bidi['de']['gruppen'][0]['punkte'][0]['titel'] .= "\u{2066}";
		$this->assertFalse($this->quelle->inhaltPruefen('oesterreich', $bidi));
		$extra = $at;
		$extra['de']['gruppen'][0]['punkte'][0]['link'] = 'https://example.org';
		$this->assertFalse($this->quelle->inhaltPruefen('oesterreich', $extra));
	}

	public function testOesterreichPunktIdsEindeutigUeberAlleGruppen(): void {
		$inhalt = $this->paket('oesterreich');
		$this->assertGreaterThan(1, count($inhalt['de']['gruppen']));
		$doppelt = $inhalt;
		$doppelt['de']['gruppen'][1]['punkte'][0]['id'] = $doppelt['de']['gruppen'][0]['punkte'][0]['id'];
		$this->assertFalse($this->quelle->inhaltPruefen('oesterreich', $doppelt));
	}
}
