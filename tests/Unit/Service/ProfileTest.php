<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Tests\Unit\Service;

use OCA\Nis2Cockpit\Inhalt\InhaltDienst;
use OCA\Nis2Cockpit\Lizenz\Lizenz;
use OCA\Nis2Cockpit\Service\Profile;
use OCP\IL10N;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;

class ProfileTest extends TestCase {
	/** @param list<array<string, mixed>> $paketProfile */
	private function profile(array $paketProfile): Profile {
		$l = $this->createMock(IL10N::class);
		$l->method('t')->willReturnArgument(0);
		$l->method('getLanguageCode')->willReturn('de');
		$f = $this->createMock(IFactory::class);
		$f->method('get')->willReturn($l);
		$lizenz = $this->createMock(Lizenz::class);
		$lizenz->method('hat')->willReturn(true);
		$inhalte = $this->createMock(InhaltDienst::class);
		$inhalte->method('inSprache')->willReturn(['profile' => $paketProfile]);
		$inhalte->method('paket')->willReturn(['version' => 3, 'stand' => '2026-12-01']);
		return new Profile($f, $lizenz, $inhalte);
	}

	public function testPaketprofileErsetzenKeineEingebauten(): void {
		$p = $this->profile([
			['id' => 'eu-nis2', 'art' => 'nis2', 'land' => 'eu', 'titel' => 'Fremd', 'portal' => ['titel' => 'X', 'url' => 'https://boese.example'],
				'schritte' => [['id' => 'a', 'bezug' => 'kenntnis', 'frist' => ['stunden' => 24 * 30]]]],
			['id' => 'de-land', 'art' => 'nis2', 'land' => 'de', 'titel' => 'Deutschland',
				'schritte' => [['id' => 'a', 'bezug' => 'kenntnis', 'frist' => ['stunden' => 24]]]],
		]);
		$liste = $p->verfuegbar('nis2');
		$this->assertSame(['eu-nis2', 'de-land'], array_column($liste, 'id'));
		$eu = $p->profil('nis2', 'eu-nis2');
		$this->assertNotNull($eu);
		$this->assertSame('eingebaut', $eu['quelle']);
		$this->assertNull($eu['portal']);
		$this->assertSame('paket', $p->profil('nis2', 'de-land')['quelle'] ?? null);
	}

	public function testGespeicherteKopieEingebautenProfilsWirdInAktuellerSpracheAngezeigt(): void {
		$p = $this->profile([
			['id' => 'de-land', 'art' => 'nis2', 'land' => 'de', 'titel' => 'Deutschland',
				'schritte' => [['id' => 'a', 'titel' => 'Schritt', 'bezug' => 'kenntnis', 'frist' => ['stunden' => 24]]]],
		]);
		$kopie = $p->profil('nis2', 'eu-nis2');
		$this->assertNotNull($kopie);
		// so liegt sie nach dem Anlegen in einer anderen Sprache in der Datenbank
		$kopie['titel'] = 'Alt';
		$kopie['schritte'][0]['titel'] = 'Alt';
		$kopie['schritte'][0]['felder'][0]['hilfe'] = 'Alt';
		$kopie['schritte'][0]['frist'] = ['stunden' => 12];
		$neu = $p->lokalisiert($kopie);
		$this->assertNotNull($neu);
		$this->assertSame('EU: NIS2 Directive, Article 23 (general)', $neu['titel']);
		$this->assertSame('Early warning', $neu['schritte'][0]['titel']);
		$this->assertSame('Yes, no or unclear, with one sentence of reasoning.', $neu['schritte'][0]['felder'][0]['hilfe']);
		$this->assertSame(['stunden' => 12], $neu['schritte'][0]['frist'], 'Fristen bleiben aus der gespeicherten Kopie');
		$paket = $p->profil('nis2', 'de-land');
		$this->assertSame($paket, $p->lokalisiert($paket));
		$this->assertNull($p->lokalisiert(null));
	}

	public function testPlausibilitaetNurFuerPaketprofile(): void {
		$roh = ['id' => 'x', 'art' => 'nis2', 'land' => 'de', 'schritte' => [
			['id' => 'a', 'bezug' => 'kenntnis', 'frist' => ['stunden' => (Profile::PAKET_MAX_TAGE_AB_KENNTNIS + 1) * 24]],
		]];
		$this->assertNull(Profile::normalisieren($roh, 'paket', 1));
		$this->assertNotNull(Profile::normalisieren($roh, 'eingebaut', 0));
		// optionale Schritte und Schritte mit Bezug auf einen anderen Schritt sind nicht betroffen
		$roh['schritte'][0]['optional'] = true;
		$this->assertNotNull(Profile::normalisieren($roh, 'paket', 1));
		$monat = ['id' => 'x', 'art' => 'nis2', 'land' => 'de', 'schritte' => [['id' => 'a', 'bezug' => 'kenntnis', 'frist' => ['monate' => 2]]]];
		$this->assertNull(Profile::normalisieren($monat, 'paket', 1));
	}

	public function testPortalNurHttpsMitDomainname(): void {
		$mit = static fn (string $url): ?array => Profile::normalisieren(['id' => 'x', 'art' => 'nis2', 'land' => 'de', 'portal' => ['titel' => 'P', 'url' => $url],
			'schritte' => [['id' => 'a', 'bezug' => 'kenntnis', 'frist' => ['stunden' => 24]]]], 'paket', 1)['portal'] ?? null;
		$this->assertSame('https://www.bsi.bund.de/meldung?x=1', $mit('https://www.bsi.bund.de/meldung?x=1')['url'] ?? null);
		foreach (['http://www.bsi.bund.de', 'https://user@www.bsi.bund.de', 'https://www.bsi.bund.de:8443/', 'https://10.0.0.1/', 'https://localhost/', 'javascript:alert(1)', 'https://a.de/"><x'] as $falsch) {
			$this->assertNull($mit($falsch), $falsch);
		}
	}
}
