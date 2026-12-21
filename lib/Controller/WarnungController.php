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
use OCA\Nis2Cockpit\Service\Zugriff;
use OCA\Nis2Cockpit\Warnung\WarnDienst;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Sicherheitswarnungen für die eigenen Systeme. Softwareliste und vorhandene Treffer: kostenlos (Lesen: Lese- oder
 * Bearbeiten-Gruppe, Schreiben: Bearbeiten-Gruppe). Neue Treffer entstehen nur mit Plus („warnungen“), weil es die
 * Warnliste nur mit Plus gibt; „Jetzt abgleichen“ und die Vorschläge aus der Liste sind deshalb Plus.
 *
 * @psalm-api
 */
class WarnungController extends Controller {
	public function __construct(
		IRequest $request,
		private Zugriff $zugriff,
		private WarnDienst $warnungen,
		private Lizenz $lizenz,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[Gratis]
	#[FrontpageRoute(verb: 'GET', url: '/api/warnungen')]
	public function liste(): JSONResponse {
		$this->zugriff->verlangeLesen();
		return new JSONResponse([
			'paket' => $this->warnungen->paketStand(),
			'software' => $this->warnungen->softwareListe(),
			'treffer' => $this->warnungen->trefferListe(),
			'plus' => $this->lizenz->hat('warnungen'),
			// Neue Liste oder geänderte Software, aber noch nicht abgeglichen (sonst macht es der Job stündlich)
			'abgleich_noetig' => $this->warnungen->abgleichNoetig(),
		]);
	}

	#[NoAdminRequired]
	#[Plus('warnungen')]
	#[FrontpageRoute(verb: 'GET', url: '/api/warnungen/vorschlaege')]
	public function vorschlaege(): JSONResponse {
		$this->zugriff->verlangeLesen();
		/** @var mixed $h */
		$h = $this->request->getParam('hersteller');
		$hersteller = $h === null || $h === '' ? null : Eingabe::text($h, 'hersteller', 80, true);
		return new JSONResponse(['vorschlaege' => $this->warnungen->vorschlaege($hersteller)]);
	}

	#[NoAdminRequired]
	#[Plus('warnungen')]
	#[UserRateLimit(limit: 10, period: 600)]
	#[FrontpageRoute(verb: 'POST', url: '/api/warnungen/abgleichen')]
	public function abgleichen(): JSONResponse {
		$this->zugriff->verlangeBearbeiten();
		return new JSONResponse(['ergebnis' => $this->warnungen->abgleichen()]);
	}

	/** Mehrere Treffer auf einmal einstufen (ids, status, notiz). */
	#[NoAdminRequired]
	#[Gratis]
	#[UserRateLimit(limit: 60, period: 600)]
	#[FrontpageRoute(verb: 'PUT', url: '/api/warnungen')]
	public function viele(): JSONResponse {
		$uid = $this->zugriff->verlangeBearbeiten();
		return new JSONResponse(['geaendert' => $this->warnungen->trefferViele($this->eingabe(), $uid)]);
	}

	#[NoAdminRequired]
	#[Gratis]
	#[FrontpageRoute(verb: 'PUT', url: '/api/warnungen/{id}', requirements: ['id' => '\d{1,18}'])]
	public function aendern(int $id): JSONResponse {
		$uid = $this->zugriff->verlangeBearbeiten();
		return new JSONResponse($this->warnungen->trefferAendern($id, $this->eingabe(), $uid));
	}

	#[NoAdminRequired]
	#[Gratis]
	#[FrontpageRoute(verb: 'POST', url: '/api/warnungen/{id}/massnahme', requirements: ['id' => '\d{1,18}'])]
	public function massnahme(int $id): JSONResponse {
		$uid = $this->zugriff->verlangeBearbeiten();
		return new JSONResponse($this->warnungen->massnahmeAnlegen($id, $uid), 201);
	}

	#[NoAdminRequired]
	#[Gratis]
	#[FrontpageRoute(verb: 'POST', url: '/api/software')]
	public function softwareAnlegen(): JSONResponse {
		$uid = $this->zugriff->verlangeBearbeiten();
		return new JSONResponse($this->warnungen->softwareAnlegen($this->eingabe(), $uid), 201);
	}

	#[NoAdminRequired]
	#[Gratis]
	#[FrontpageRoute(verb: 'PUT', url: '/api/software/{id}', requirements: ['id' => '\d{1,18}'])]
	public function softwareAendern(int $id): JSONResponse {
		$uid = $this->zugriff->verlangeBearbeiten();
		return new JSONResponse($this->warnungen->softwareAendern($id, $this->eingabe(), $uid));
	}

	#[NoAdminRequired]
	#[Gratis]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/software/{id}', requirements: ['id' => '\d{1,18}'])]
	public function softwareLoeschen(int $id): JSONResponse {
		$uid = $this->zugriff->verlangeBearbeiten();
		$this->warnungen->softwareLoeschen($id, $uid);
		return new JSONResponse(['ok' => true]);
	}

	/**
	 * JSON-Körper der Anfrage ohne Routen-Parameter.
	 *
	 * @return array<string, mixed>
	 */
	private function eingabe(): array {
		$p = $this->request->getParams();
		unset($p['id'], $p['_route']);
		/** @var array<string, mixed> $p */
		return $p;
	}
}
