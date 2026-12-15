<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Tests\Unit\Service;

use OCA\Nis2Cockpit\Plus\Funktionen;
use OCA\Nis2Cockpit\Service\Fehler;
use OCA\Nis2Cockpit\Service\Plaetze;
use OCA\Nis2Cockpit\Service\Zugriff;
use OCP\IAppConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Personen mit einer Rolle: Mitglieder der Bearbeiten-Gruppen ohne Doppelte; Leser zählen nicht. Grenze greift nur beim
 * Einstellen und nur, wenn es mehr werden.
 */
class PlaetzeTest extends TestCase {
	/** Gruppen und ihre Mitglieder (uid => aktiv) */
	private const MITGLIEDER = [
		'it' => ['anna' => true, 'ben' => true, 'alt' => false],
		'sicherheit' => ['ben' => true, 'cem' => true],
		'leitung' => ['dora' => true, 'emil' => true, 'finn' => true],
		'extern' => ['gina' => true, 'hans' => true],
	];

	/** @param list<string> $bearbeiten */
	private function plaetze(array $bearbeiten, array $lesen = ['leitung']): Plaetze {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(static fn (string $app, string $k): string => (string)json_encode($k === Zugriff::BEARBEITEN ? $bearbeiten : $lesen));
		$gruppen = $this->createMock(IGroupManager::class);
		$gruppen->method('get')->willReturnCallback(function (string $gid): ?IGroup {
			if (!isset(self::MITGLIEDER[$gid])) {
				return null;
			}
			$nutzer = [];
			foreach (self::MITGLIEDER[$gid] as $uid => $aktiv) {
				$u = $this->createMock(IUser::class);
				$u->method('getUID')->willReturn($uid);
				$u->method('isEnabled')->willReturn($aktiv);
				$nutzer[] = $u;
			}
			$g = $this->createMock(IGroup::class);
			$g->method('getUsers')->willReturn($nutzer);
			return $g;
		});
		$zugriff = new Zugriff($config, $gruppen, $this->createMock(IUserSession::class));
		return new Plaetze($zugriff, $gruppen);
	}

	public function testZaehltMitgliederDerBearbeitenGruppenOhneDoppelteUndOhneLeser(): void {
		$p = $this->plaetze(['it', 'sicherheit']);
		// anna, ben, cem – ben in beiden Gruppen einmal, „alt“ deaktiviert, Leitung (nur lesen) zählt nicht
		$this->assertSame(3, $p->genutzt());
		$this->assertSame(['anna', 'ben', 'cem'], array_keys($p->personen(['it', 'sicherheit'])));
		$this->assertSame(0, $this->plaetze([])->genutzt());
		$this->assertSame(0, $this->plaetze(['gibts_nicht'])->genutzt());
	}

	public function testErlaubt(): void {
		// ohne Plus (null) und unbegrenzt (0): immer
		$this->assertTrue(Plaetze::erlaubt(0, 500, null));
		$this->assertTrue(Plaetze::erlaubt(0, 500, 0));
		// bis zur Grenze
		$this->assertTrue(Plaetze::erlaubt(0, 3, 3));
		$this->assertFalse(Plaetze::erlaubt(3, 4, 3));
		// bestehende Überschreitung darf bleiben oder kleiner werden, aber nicht wachsen
		$this->assertTrue(Plaetze::erlaubt(6, 6, 3));
		$this->assertTrue(Plaetze::erlaubt(6, 5, 3));
		$this->assertFalse(Plaetze::erlaubt(6, 7, 3));
	}

	public function testPruefenWirft409UeberDerGrenze(): void {
		$p = $this->plaetze(['it']); // anna, ben
		$p->pruefen(['it', 'sicherheit'], 3); // 3 von 3
		$p->pruefen(['it', 'leitung'], null); // ohne Plus keine Grenze
		$p->pruefen(['it', 'leitung'], 0);    // unbegrenzt
		try {
			$p->pruefen(['it', 'leitung'], 3); // 5 von 3
			$this->fail('kein Fehler');
		} catch (Fehler $e) {
			$this->assertSame('plaetze', $e->kuerzel);
			$this->assertSame(409, $e->status);
		}
	}

	public function testBestehendeUeberschreitungSperrtNichts(): void {
		$p = $this->plaetze(['it', 'leitung']); // 5 Personen bei Grenze 3 (z. B. nach einem Wechsel auf eine kleinere Stufe)
		$this->assertTrue($p->ueberschritten(3));
		$this->assertSame(['genutzt' => 5, 'grenze' => 3, 'ueberschritten' => true], $p->stand(3));
		$p->pruefen(['it', 'leitung'], 3);  // gleich bleiben (z. B. nur Lesegruppen geändert)
		$p->pruefen(['it', 'extern'], 3);   // kleiner werden (4)
		$this->assertFalse($p->ueberschritten(null));
		$this->assertFalse($p->ueberschritten(0));
		$this->assertSame(['genutzt' => 5, 'grenze' => null, 'ueberschritten' => false], $p->stand(null));
		$this->expectExceptionObject(Fehler::zustand('plaetze'));
		$p->pruefen(['it', 'leitung', 'sicherheit'], 3); // 6: wächst weiter
	}

	public function testStufenUndAnzeigeInDenFunktionen(): void {
		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnArgument(0);
		$f = new Funktionen($l, $this->plaetze(['it', 'sicherheit']));
		$this->assertSame(3, $f->plaetzeAusStufe('n1'));
		$this->assertSame(10, $f->plaetzeAusStufe('n2'));
		$this->assertSame(0, $f->plaetzeAusStufe('n3'));
		$this->assertSame(3, $f->plaetzeAusStufe('test'));
		$this->assertNull($f->plaetzeAusStufe('x'));
		$this->assertSame(3, $f->plaetzeGenutzt());
		$this->assertSame('People with a role', $f->plaetzeBezeichnung());
	}
}
