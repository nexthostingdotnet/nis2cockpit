<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Tests\Unit\Warnung;

use OCA\Nis2Cockpit\Db\Tabelle;
use OCA\Nis2Cockpit\Inhalt\InhaltDienst;
use OCA\Nis2Cockpit\Service\Fehler;
use OCA\Nis2Cockpit\Service\MassnahmenDienst;
use OCA\Nis2Cockpit\Service\Personen;
use OCA\Nis2Cockpit\Service\Protokoll;
use OCA\Nis2Cockpit\Warnung\WarnDienst;
use OCA\Nis2Cockpit\Warnung\WarnPaket;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Notification\IManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\TestCase;

/** Abgleich, Sammeländerung und Softwareliste gegen eine Tabelle im Speicher. */
class WarnDienstTest extends TestCase {
	private Tabelle $tabelle;
	/** @var array<string, string> */
	private array $config = [];

	private function dienst(bool $mitPaket = true): WarnDienst {
		$this->tabelle = new class() extends Tabelle {
			/** @var array<string, array<int, array<string, mixed>>> */
			public array $t = [];
			private int $id = 0;

			public function __construct() {
			}

			#[\Override]
			public function jede(string $tabelle, array $gleich = [], string $sortiere = 'id', bool $absteigend = false, int $grenze = 5000, array $spalten = [], ?int $vorId = null): \Generator {
				$n = 0;
				foreach ($this->t[$tabelle] ?? [] as $z) {
					if (array_diff_assoc($gleich, $z) === [] && $n++ < $grenze) {
						yield $z;
					}
				}
			}

			#[\Override]
			public function finde(string $tabelle, int $id): ?array {
				return $this->t[$tabelle][$id] ?? null;
			}

			#[\Override]
			public function einfuegen(string $tabelle, array $werte): int {
				$this->id++;
				$this->t[$tabelle][$this->id] = $werte + ['id' => $this->id, 'notiz' => null, 'massnahme_id' => null];
				return $this->id;
			}

			#[\Override]
			public function aendern(string $tabelle, int $id, array $werte): void {
				$this->t[$tabelle][$id] = $werte + $this->t[$tabelle][$id];
			}

			#[\Override]
			public function loeschen(string $tabelle, int $id): void {
				unset($this->t[$tabelle][$id]);
			}

			#[\Override]
			public function zaehle(string $tabelle, array $gleich = [], ?string $ab = null, int $abWert = 0): int {
				return count(iterator_to_array($this->jede($tabelle, $gleich), false));
			}

			#[\Override]
			public function atomar(callable $f): mixed {
				return $f();
			}
		};
		$inhalte = $this->createMock(InhaltDienst::class);
		$inhalte->method('roh')->willReturn($mitPaket ? self::paket() : null);
		$inhalte->method('stand')->willReturn(['warnungen' => ['zustand' => 'aktuell', 'version' => 2, 'stand' => '2026-12-21', 'pruefen_bis' => null, 'letzter_abruf' => null]]);
		$zeit = $this->createMock(ITimeFactory::class);
		$zeit->method('getTime')->willReturn(1797886000);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(fn (string $app, string $k, string $v = ''): string => $this->config[$k] ?? $v);
		$config->method('setValueString')->willReturnCallback(function (string $app, string $k, string $v): bool {
			$this->config[$k] = $v;
			return true;
		});
		$n = $this->createMock(INotification::class);
		$n->method('setApp')->willReturnSelf();
		$n->method('setObject')->willReturnSelf();
		$hinweise = $this->createMock(IManager::class);
		$hinweise->method('createNotification')->willReturn($n);
		return new WarnDienst($this->tabelle, $inhalte, new Personen($this->createMock(IUserManager::class)), new Protokoll($this->tabelle, $zeit),
			$this->createMock(MassnahmenDienst::class), $config, $zeit, $this->createMock(IFactory::class), $hinweise);
	}

	/** @return array<string, mixed> */
	private static function paket(): array {
		$w = static fn (string $id, string $h, string $p, string $v): array => ['kev', $id, 'Titel ' . $id, [[$h, $p, $v]], [], null, 'hoch', 1, '2026-12-01'];
		return ['format' => 1, 'quellen' => [], 'felder' => WarnPaket::FELDER, 'aliase' => ['fortinet fortigate' => 'fortinet fortios'], 'gekuerzt' => 0, 'warnungen' => [
			$w('CVE-2026-0001', 'Fortinet', 'FortiOS', ''),
			$w('CVE-2026-0002', 'VMware', 'ESXi', '<8.0.3'),
			$w('CVE-2026-0003', 'Microsoft', 'Windows', ''),
			$w('CVE-2026-0004', 'Microsoft', 'Microsoft SQL Server 2022', ''),
			$w('CVE-2026-0005', 'Microsoft', 'SQL Server 2022', ''),
		]];
	}

	/** @return list<array<string, mixed>> */
	private function protokoll(): array {
		/** @phpstan-ignore-next-line Tabelle im Speicher */
		return array_values($this->tabelle->t['nis2_protokoll'] ?? []);
	}

	public function testAbgleichUndUnbekannteNamen(): void {
		$d = $this->dienst();
		$this->assertSame(1, $d->softwareAnlegen(['hersteller' => 'Fortinet', 'produkt' => 'FortiGate 60F'], 'eva')['offen']);
		$this->assertSame(1, $d->softwareAnlegen(['hersteller' => 'Broadcom', 'produkt' => 'VMware ESXi', 'version' => '8.0.2'], 'eva')['offen']);
		// Name bekannt, nur die Version nicht betroffen
		$neu = $d->softwareAnlegen(['hersteller' => 'VMware', 'produkt' => 'ESXi', 'version' => '8.0.3'], 'eva');
		$this->assertSame([0, true], [$neu['offen'], $neu['bekannt']]);
		$fremd = $d->softwareAnlegen(['hersteller' => 'Synology', 'produkt' => 'DS920+'], 'eva');
		$this->assertSame([0, false], [$fremd['offen'], $fremd['bekannt']]);
		$this->assertFalse($d->abgleichNoetig());
	}

	public function testVorschlaegeOhneWiederholtenHersteller(): void {
		$d = $this->dienst();
		$this->assertSame(['SQL Server 2022', 'Windows'], $d->vorschlaege('Microsoft'));
		$this->assertSame('Microsoft', $d->vorschlaege(null)[0]);
	}

	public function testOhnePaketKeineAussageUeberNamen(): void {
		$d = $this->dienst(false);
		$this->assertNull($d->softwareAnlegen(['hersteller' => 'Synology'], 'eva')['bekannt']);
		$this->assertFalse($d->abgleichNoetig());
	}

	public function testGleicheSoftwareNurEinmalJeSystem(): void {
		$d = $this->dienst();
		$id = $d->softwareAnlegen(['hersteller' => 'Microsoft', 'produkt' => 'Windows'], 'eva')['id'];
		// Speichern ohne Änderung bleibt möglich
		$d->softwareAendern($id, ['hersteller' => 'Microsoft', 'produkt' => 'Windows'], 'eva');
		try {
			$d->softwareAnlegen(['hersteller' => 'MICROSOFT ', 'produkt' => 'windows'], 'eva');
			$this->fail('kein Fehler');
		} catch (Fehler $e) {
			$this->assertSame(['doppelt', 409], [$e->kuerzel, $e->status]);
		}
		$d->softwareLoeschen($id, 'eva');
		$this->assertSame([], $d->softwareListe());
		$this->assertSame([], $d->trefferListe());
		// Das Protokoll nennt, was gelöscht wurde
		$p = $this->protokoll();
		$this->assertSame(['geloescht', 'Microsoft Windows'], [end($p)['aktion'], end($p)['notiz']]);
	}

	public function testMehrereAufEinmal(): void {
		$d = $this->dienst();
		$d->softwareAnlegen(['hersteller' => 'Microsoft', 'produkt' => 'Windows 11'], 'eva');
		$d->softwareAnlegen(['hersteller' => 'Microsoft', 'produkt' => 'Windows Server'], 'eva');
		$ids = array_column($d->trefferListe(), 'id');
		$this->assertCount(2, $ids);
		$d->trefferAendern($ids[0], ['notiz' => 'alt'], 'eva');
		$this->assertSame(2, $d->trefferViele(['ids' => [...$ids, 999], 'status' => 'erledigt', 'notiz' => 'Update vom 12.12.'], 'eva'));
		$this->assertSame(["alt\nUpdate vom 12.12.", 'Update vom 12.12.'], array_column($d->trefferListe(), 'notiz'));
		$this->assertSame(['erledigt', 'erledigt'], array_column($d->trefferListe(), 'status'));
		$p = $this->protokoll();
		$this->assertSame('erledigt: ' . implode(', ', $ids), end($p)['notiz']);
		// nichts mehr zu ändern: kein weiterer Eintrag im Protokoll
		$n = count($this->protokoll());
		$this->assertSame(0, $d->trefferViele(['ids' => $ids, 'status' => 'erledigt'], 'eva'));
		$this->assertCount($n, $this->protokoll());
	}

	public function testMehrereAufEinmalPrueftDieEingabe(): void {
		$d = $this->dienst();
		foreach ([['ids' => [1], 'status' => 'weg'], ['ids' => 'alle', 'status' => 'offen'], ['ids' => ['1 OR 1'], 'status' => 'offen'], ['ids' => range(1, WarnDienst::MAX_VIELE + 1), 'status' => 'offen']] as $falsch) {
			try {
				$d->trefferViele($falsch, 'eva');
				$this->fail('kein Fehler');
			} catch (Fehler $e) {
				$this->assertSame(400, $e->status);
			}
		}
	}
}
