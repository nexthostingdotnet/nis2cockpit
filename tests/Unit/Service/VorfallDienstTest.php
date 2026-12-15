<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Tests\Unit\Service;

use OCA\Nis2Cockpit\Db\Tabelle;
use OCA\Nis2Cockpit\Lizenz\Lizenz;
use OCA\Nis2Cockpit\Service\Eingabe;
use OCA\Nis2Cockpit\Service\Fehler;
use OCA\Nis2Cockpit\Service\Profile;
use OCA\Nis2Cockpit\Service\Protokoll;
use OCA\Nis2Cockpit\Service\VorfallDienst;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Notification\IManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class VorfallDienstTest extends TestCase {
	private const JETZT = 1797000000;
	private const KENNTNIS = self::JETZT - 30 * 3600;

	/** @var array<string, mixed> */
	private array $zeile;
	/** @var list<array{aktion: string, notiz: ?string}> */
	private array $protokoll = [];
	/** @var list<string> */
	private array $zurueckgezogen = [];
	private Tabelle&MockObject $tabelle;
	private VorfallDienst $dienst;

	protected function setUp(): void {
		// Profil mit zwei Schritten (Werte kommen aus dem Test, nicht aus dem Code)
		$profil = Profile::normalisieren([
			'id' => 'test', 'art' => 'nis2', 'land' => 'eu', 'titel' => 'Test',
			'schritte' => [
				['id' => 'fruehwarnung', 'titel' => 'Frühwarnung', 'frist' => ['stunden' => 24], 'bezug' => 'kenntnis',
					'felder' => [['id' => 'boeswillig', 'titel' => 'Böswillig?']]],
				['id' => 'meldung', 'titel' => 'Meldung', 'frist' => ['stunden' => 72], 'bezug' => 'kenntnis'],
			],
		], 'eingebaut', 0);
		$this->zeile = [
			'id' => 7, 'art' => 'nis2', 'titel' => 'Ausfall Mailserver', 'beschreibung' => 'intern', 'kenntnis' => self::KENNTNIS,
			'einschaetzung' => 'ja', 'status' => 'offen', 'profil' => Eingabe::json($profil), 'schritte' => '{}', 'erinnert' => '{}',
			'erstellt' => self::KENNTNIS, 'geaendert' => self::KENNTNIS,
		];

		$this->tabelle = $this->createMock(Tabelle::class);
		$this->tabelle->method('finde')->willReturnCallback(fn (): array => $this->zeile);
		$this->tabelle->method('summeLaenge')->willReturn(0);
		$this->tabelle->method('aendern')->willReturnCallback(function (string $t, int $id, array $werte): void {
			$this->zeile = $werte + $this->zeile;
		});

		$protokoll = $this->createMock(Protokoll::class);
		$protokoll->method('vermerken')->willReturnCallback(function (string $uid, string $objekt, ?int $objektId, string $aktion, ?string $notiz = null): void {
			$this->assertSame('alice', $uid);
			$this->assertSame('vorfall', $objekt);
			$this->assertSame(7, $objektId);
			$this->protokoll[] = ['aktion' => $aktion, 'notiz' => $notiz];
		});

		$zeit = $this->createMock(ITimeFactory::class);
		$zeit->method('getTime')->willReturn(self::JETZT);

		$hinweise = $this->createMock(IManager::class);
		$hinweise->method('createNotification')->willReturnCallback(function (): INotification {
			$n = $this->createMock(INotification::class);
			$n->method('setApp')->willReturnSelf();
			$n->method('setObject')->willReturnCallback(function (string $typ, string $id) use ($n): INotification {
				$this->zurueckgezogen[] = $typ . '/' . $id;
				return $n;
			});
			return $n;
		});

		$profile = $this->createMock(Profile::class);
		$profile->method('lokalisiert')->willReturnArgument(0);
		$this->dienst = new VorfallDienst($this->tabelle, $profile, $protokoll, $this->createMock(Lizenz::class), $zeit, $hinweise);
	}

	public function testErledigtWirdMitZeitpunktProtokolliertUndHinweisZurueckgezogen(): void {
		$this->dienst->schritt(7, 'fruehwarnung', ['erledigt' => true], 'alice');
		$this->assertSame([['aktion' => 'schritt_erledigt', 'notiz' => 'fruehwarnung: ' . gmdate('Y-m-d H:i:s', self::JETZT) . ' UTC']], $this->protokoll);
		$this->assertContains('vorfall/7:fruehwarnung', $this->zurueckgezogen);
	}

	public function testNachtraeglichVorverlegterZeitpunktStehtAltUndNeuImProtokoll(): void {
		// Angriffsweg aus der Prüfung: erst normal erledigt, dann auf einen Zeitpunkt vor Fristende zurückdatiert
		$this->dienst->schritt(7, 'fruehwarnung', ['erledigt' => true], 'alice');
		$this->protokoll = [];
		$frueh = self::KENNTNIS + 3600;
		$v = $this->dienst->schritt(7, 'fruehwarnung', ['erledigt' => true, 'erledigt_am' => $frueh], 'alice');

		$this->assertSame($frueh, ((array)$v['fristen'])['fruehwarnung']['erledigt']);
		$this->assertCount(1, $this->protokoll);
		$this->assertSame('schritt_zeit', $this->protokoll[0]['aktion']);
		$this->assertSame('fruehwarnung: ' . gmdate('Y-m-d H:i:s', self::JETZT) . ' UTC → ' . gmdate('Y-m-d H:i:s', $frueh) . ' UTC (nachgetragen)', $this->protokoll[0]['notiz']);
	}

	public function testErledigtAmNichtInDerZukunftUndNichtVorDerKenntnis(): void {
		foreach ([self::JETZT + 1, self::KENNTNIS - 1] as $falsch) {
			try {
				$this->dienst->schritt(7, 'fruehwarnung', ['erledigt' => true, 'erledigt_am' => $falsch], 'alice');
				$this->fail('angenommen: ' . $falsch);
			} catch (Fehler $e) {
				$this->assertSame('erledigt_am', $e->feld);
			}
		}
		$this->assertSame([], $this->protokoll);
		$this->dienst->schritt(7, 'fruehwarnung', ['erledigt' => true, 'erledigt_am' => self::KENNTNIS], 'alice');
		$this->assertSame('schritt_erledigt', $this->protokoll[0]['aktion']);
	}

	public function testTextaenderungenNurMitFeldnamenOhneInhalt(): void {
		$this->dienst->schritt(7, 'fruehwarnung', ['erledigt' => false, 'referenz' => 'AZ-4711', 'notiz' => 'geheim', 'werte' => ['boeswillig' => 'unklar']], 'alice');
		$this->assertSame([['aktion' => 'schritt_geaendert', 'notiz' => 'fruehwarnung: referenz, notiz, werte.boeswillig']], $this->protokoll);
		$this->assertStringNotContainsString('AZ-4711', (string)$this->protokoll[0]['notiz']);

		// unveränderter Stand: kein Eintrag
		$this->protokoll = [];
		$this->dienst->schritt(7, 'fruehwarnung', ['erledigt' => false, 'referenz' => 'AZ-4711', 'notiz' => 'geheim', 'werte' => ['boeswillig' => 'unklar']], 'alice');
		$this->assertSame([], $this->protokoll);

		// Wert geleert
		$this->dienst->schritt(7, 'fruehwarnung', ['erledigt' => false, 'referenz' => 'AZ-4711', 'notiz' => 'geheim'], 'alice');
		$this->assertSame([['aktion' => 'schritt_geaendert', 'notiz' => 'fruehwarnung: werte.boeswillig']], $this->protokoll);
	}

	public function testZuruecksetzenAufOffenWirdProtokolliert(): void {
		$this->dienst->schritt(7, 'meldung', ['erledigt' => true], 'alice');
		$this->protokoll = [];
		$this->dienst->schritt(7, 'meldung', ['erledigt' => false], 'alice');
		$this->assertSame([['aktion' => 'schritt_offen', 'notiz' => 'meldung: ' . gmdate('Y-m-d H:i:s', self::JETZT) . ' UTC → –']], $this->protokoll);
	}

	public function testSchrittstandHatEineObergrenze(): void {
		$this->expectExceptionObject(Fehler::zustand('zu_gross'));
		$viel = str_repeat('x', 10000);
		// jedes Feld ist für sich erlaubt, die Summe im Schrittstand des Vorfalls nicht
		$this->zeile['schritte'] = Eingabe::json(['meldung' => ['erledigt' => null, 'referenz' => '', 'notiz' => str_repeat('y', VorfallDienst::MAX_SCHRITTE_BYTES), 'werte' => (object)[]]]);
		$this->dienst->schritt(7, 'fruehwarnung', ['erledigt' => false, 'notiz' => $viel], 'alice');
	}

	public function testLoeschenBehaeltTitelKenntnisUndErledigteSchritteImProtokoll(): void {
		$this->dienst->schritt(7, 'fruehwarnung', ['erledigt' => true], 'alice');
		$this->protokoll = [];
		$this->zurueckgezogen = [];
		$this->tabelle->expects($this->once())->method('loeschen')->with('nis2_vorfall', 7);
		$this->dienst->loeschen(7, 'alice');
		$this->assertSame('geloescht', $this->protokoll[0]['aktion']);
		$notiz = (string)$this->protokoll[0]['notiz'];
		$this->assertStringContainsString('Ausfall Mailserver', $notiz);
		$this->assertStringContainsString('kenntnis: ' . gmdate('Y-m-d H:i:s', self::KENNTNIS) . ' UTC', $notiz);
		$this->assertStringContainsString('fruehwarnung ' . gmdate('Y-m-d H:i:s', self::JETZT) . ' UTC', $notiz);
		$this->assertStringNotContainsString('intern', $notiz, 'keine Beschreibung');
		$this->assertContains('vorfall/7:meldung', $this->zurueckgezogen);
		$this->assertContains('vorfall/7', $this->zurueckgezogen);
	}
}
