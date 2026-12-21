<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Controller;

use OCA\Nis2Cockpit\AppInfo\Application;
use OCA\Nis2Cockpit\Lizenz\Gratis;
use OCA\Nis2Cockpit\Lizenz\Lizenz;
use OCA\Nis2Cockpit\Lizenz\Plus;
use OCA\Nis2Cockpit\Service\Eingabe;
use OCA\Nis2Cockpit\Service\Fehler;
use OCA\Nis2Cockpit\Service\HandbuchDienst;
use OCA\Nis2Cockpit\Service\OesterreichDienst;
use OCA\Nis2Cockpit\Service\Protokoll;
use OCA\Nis2Cockpit\Service\Zugriff;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Notfallhandbuch, Österreich-Modul und Kenntnisnahme des Berichts. Vorhandenes lesen, ändern, löschen und ordnen
 * ist kostenlos; Neues anlegen, Vorlagen, Prüfnachweise und Österreich-Stände brauchen Plus.
 *
 * @psalm-api
 */
class HandbuchController extends Controller {
	public function __construct(
		IRequest $request,
		private Zugriff $zugriff,
		private HandbuchDienst $handbuch,
		private OesterreichDienst $oesterreich,
		private Protokoll $protokoll,
		private Lizenz $lizenz,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[Gratis]
	#[FrontpageRoute(verb: 'GET', url: '/api/handbuch')]
	public function liste(): JSONResponse {
		$this->zugriff->verlangeLesen();
		$vorlagen = $this->lizenz->hat('notfallhandbuch') ? $this->handbuch->vorlagen() : ['hinweis' => '', 'vorlagen' => []];
		return new JSONResponse([
			'abschnitte' => $this->handbuch->liste(),
			'vorlagen' => $vorlagen,
			'pruefungen' => $this->protokoll->nachweise('pruefung_handbuch', 10),
		]);
	}

	#[NoAdminRequired]
	#[Plus('notfallhandbuch')]
	#[FrontpageRoute(verb: 'POST', url: '/api/handbuch')]
	public function anlegen(): JSONResponse {
		$uid = $this->zugriff->verlangeBearbeiten();
		return new JSONResponse($this->handbuch->anlegen($this->eingabe(), $uid), 201);
	}

	#[NoAdminRequired]
	#[Gratis]
	#[FrontpageRoute(verb: 'PUT', url: '/api/handbuch/{id}', requirements: ['id' => '\d{1,18}'])]
	public function aendern(int $id): JSONResponse {
		$uid = $this->zugriff->verlangeBearbeiten();
		return new JSONResponse($this->handbuch->aendern($id, $this->eingabe(), $uid));
	}

	#[NoAdminRequired]
	#[Gratis]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/handbuch/{id}', requirements: ['id' => '\d{1,18}'])]
	public function loeschen(int $id): JSONResponse {
		$uid = $this->zugriff->verlangeBearbeiten();
		$this->handbuch->loeschen($id, $uid);
		return new JSONResponse(['ok' => true]);
	}

	#[NoAdminRequired]
	#[Gratis]
	#[FrontpageRoute(verb: 'POST', url: '/api/handbuch/reihenfolge')]
	public function reihenfolge(): JSONResponse {
		$uid = $this->zugriff->verlangeBearbeiten();
		$this->handbuch->reihenfolge(Eingabe::liste($this->request->getParam('ids'), 'ids', HandbuchDienst::MAX), $uid);
		return new JSONResponse($this->handbuch->liste());
	}

	#[NoAdminRequired]
	#[Plus('notfallhandbuch')]
	#[FrontpageRoute(verb: 'POST', url: '/api/handbuch/pruefung')]
	public function pruefung(): JSONResponse {
		$uid = $this->zugriff->verlangeBearbeiten();
		$this->handbuch->geprueft($uid, Eingabe::text($this->request->getParam('notiz', ''), 'notiz', 2000, false, true));
		return new JSONResponse(['pruefungen' => $this->protokoll->nachweise('pruefung_handbuch', 10)]);
	}

	#[NoAdminRequired]
	#[Gratis]
	#[FrontpageRoute(verb: 'GET', url: '/api/oesterreich')]
	public function oesterreich(): JSONResponse {
		$this->zugriff->verlangeLesen();
		return new JSONResponse($this->oesterreich->liste());
	}

	#[NoAdminRequired]
	#[Plus('at_modul')]
	#[FrontpageRoute(verb: 'PUT', url: '/api/oesterreich/{punkt}', requirements: ['punkt' => '[a-z0-9-]{1,64}'])]
	public function oesterreichSetzen(string $punkt): JSONResponse {
		$uid = $this->zugriff->verlangeBearbeiten();
		if (preg_match('/^[a-z0-9-]{1,64}$/D', $punkt) !== 1) {
			throw Fehler::nichtGefunden();
		}
		$this->oesterreich->setzen($punkt, ['status' => $this->request->getParam('status'), 'notiz' => $this->request->getParam('notiz', '')], $uid);
		return new JSONResponse($this->oesterreich->liste());
	}

	/**
	 * Die Geschäftsleitung hat den Bericht zur Kenntnis genommen (Nachweis im Protokoll). Erlaubt mit Leserecht, damit
	 * die Lese-Gruppe (z. B. Geschäftsleitung) die Kenntnisnahme selbst und unter eigener Kennung festhält; Personen
	 * ohne Zugriff bekommen 404. Die Route schreibt nur diesen einen Protokolleintrag.
	 */
	#[NoAdminRequired]
	#[Plus('bericht')]
	#[UserRateLimit(limit: 20, period: 3600)]
	#[FrontpageRoute(verb: 'POST', url: '/api/bericht/kenntnis')]
	public function berichtKenntnis(): JSONResponse {
		$uid = $this->zugriff->verlangeLesen();
		$notiz = Eingabe::text($this->request->getParam('notiz'), 'notiz', 500, true);
		$this->protokoll->vermerken($uid, 'bericht', null, 'kenntnis_bericht', $notiz);
		return new JSONResponse(['nachweise' => $this->protokoll->nachweise('kenntnis_bericht', 10)]);
	}

	/** @return array<string, mixed> */
	private function eingabe(): array {
		$p = $this->request->getParams();
		unset($p['id'], $p['_route']);
		/** @var array<string, mixed> $p */
		return $p;
	}
}
