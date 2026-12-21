<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Tests\Unit\Middleware;

use OCA\Nis2Cockpit\BackgroundJob\FristJob;
use OCA\Nis2Cockpit\Controller\CockpitController;
use OCA\Nis2Cockpit\Controller\EinstellungenController;
use OCA\Nis2Cockpit\Controller\SeiteController;
use OCA\Nis2Cockpit\Middleware\FehlerMiddleware;
use OCA\Nis2Cockpit\Middleware\ZugriffMiddleware;
use OCA\Nis2Cockpit\Service\Fehler;
use OCA\Nis2Cockpit\Service\Zugriff;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

class ZugriffMiddlewareTest extends TestCase {
	private function zugriff(bool $leser): Zugriff {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(static fn (string $app, string $k): string => $k === Zugriff::LESEN ? '["leitung"]' : '[]');
		$gruppen = $this->createMock(IGroupManager::class);
		$gruppen->method('isAdmin')->willReturn(false);
		$gruppen->method('isInGroup')->willReturn($leser);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('bob');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		return new Zugriff($config, $gruppen, $session);
	}

	public function testUnbeteiligteBekommen404VorDerPlusPruefung(): void {
		$m = new ZugriffMiddleware($this->zugriff(false));
		$controller = $this->createMock(CockpitController::class);
		try {
			$m->beforeController($controller, 'katalog');
			$this->fail('kein Fehler');
		} catch (Fehler $e) {
			$this->assertSame(404, $e->status);
			// die FehlerMiddleware (vor der ZugriffMiddleware registriert) macht daraus 404 ohne Plus-Hinweis
			$antwort = (new FehlerMiddleware())->afterException($controller, 'katalog', $e);
			$this->assertInstanceOf(JSONResponse::class, $antwort);
			$this->assertSame(404, $antwort->getStatus());
			$this->assertSame(['fehler' => 'nicht_gefunden'], $antwort->getData());
		}
		// Seiten ebenso
		$this->expectExceptionObject(Fehler::nichtGefunden());
		$m->beforeController($this->createMock(SeiteController::class), 'bericht');
	}

	public function testLeserKommenDurchAdminRoutenBleibenUnberuehrt(): void {
		(new ZugriffMiddleware($this->zugriff(true)))->beforeController($this->createMock(CockpitController::class), 'katalog');
		(new ZugriffMiddleware($this->zugriff(false)))->beforeController($this->createMock(EinstellungenController::class), 'lesen');
		$this->addToAssertionCount(1);
	}

	/** Jeder Controller mit Routen für normale Nutzer steht in der Liste (fehlte beim WarnungController in 0.3.0). */
	public function testAlleControllerFuerNutzerSindErfasst(): void {
		$geprueft = 0;
		foreach (glob(__DIR__ . '/../../../lib/Controller/*Controller.php') ?: [] as $datei) {
			if (preg_match('/^\s*#\[NoAdminRequired\]/m', (string)file_get_contents($datei)) !== 1) {
				continue;
			}
			/** @var class-string $klasse */
			$klasse = 'OCA\\Nis2Cockpit\\Controller\\' . basename($datei, '.php');
			try {
				(new ZugriffMiddleware($this->zugriff(false)))->beforeController($this->createMock($klasse), 'x');
				$this->fail($klasse . ' fehlt in der ZugriffMiddleware');
			} catch (Fehler $e) {
				$this->assertSame(404, $e->status, $klasse);
			}
			$geprueft++;
		}
		$this->assertGreaterThanOrEqual(5, $geprueft);
	}

	public function testReihenfolgeDerMiddlewares(): void {
		$code = (string)file_get_contents(__DIR__ . '/../../../lib/AppInfo/Application.php');
		$fehler = strpos($code, 'registerMiddleware(FehlerMiddleware::class)');
		$zugriff = strpos($code, 'registerMiddleware(ZugriffMiddleware::class)');
		$plus = strpos($code, 'registerMiddleware(PlusMiddleware::class)');
		$this->assertNotFalse($fehler);
		$this->assertNotFalse($zugriff);
		$this->assertNotFalse($plus);
		$this->assertLessThan($zugriff, $fehler);
		$this->assertLessThan($plus, $zugriff);
	}

	public function testErinnerungenOhneFaelligkeitImSchluessel(): void {
		// ältere Schlüssel „Schritt:Stufe:Fälligkeit“ zählen als „Schritt:Stufe“; eine neue Kenntnis-Zeit erinnert nicht erneut
		$this->assertSame(
			['meldung:viertel' => 5, 'meldung:ueber' => 6, 'fruehwarnung:ueber' => 7],
			FristJob::erinnert('{"meldung:viertel:1797000000":5,"meldung:ueber:1797000000":6,"fruehwarnung:ueber":7,"kaputt":1}'),
		);
	}
}
