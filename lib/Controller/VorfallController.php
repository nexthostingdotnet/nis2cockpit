<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Controller;

use OCA\Nis2Cockpit\AppInfo\Application;
use OCA\Nis2Cockpit\Lizenz\Gratis;
use OCA\Nis2Cockpit\Service\Fehler;
use OCA\Nis2Cockpit\Service\VorfallDienst;
use OCA\Nis2Cockpit\Service\Zugriff;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Vorfall-Uhr. Anlegen einer Datenpanne braucht Plus „datenpanne“ (geprüft im Dienst, weil es von der Art abhängt);
 * alles andere ist kostenlos, damit laufende Fristen nie an einer Lizenz hängen. Die Liste liefert nur kurze Zeilen,
 * Einzelheiten kommen über GET /api/vorfaelle/{id}. Löschen verlangt die Kennwortbestätigung.
 *
 * @psalm-api
 */
class VorfallController extends Controller {
	public function __construct(
		IRequest $request,
		private Zugriff $zugriff,
		private VorfallDienst $vorfaelle,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[Gratis]
	#[FrontpageRoute(verb: 'GET', url: '/api/vorfaelle')]
	public function liste(): JSONResponse {
		$this->zugriff->verlangeLesen();
		return new JSONResponse($this->vorfaelle->liste());
	}

	#[NoAdminRequired]
	#[Gratis]
	#[FrontpageRoute(verb: 'GET', url: '/api/vorfaelle/{id}', requirements: ['id' => '\d{1,18}'])]
	public function holen(int $id): JSONResponse {
		$this->zugriff->verlangeLesen();
		return new JSONResponse($this->vorfaelle->holen($id));
	}

	#[NoAdminRequired]
	#[Gratis]
	#[FrontpageRoute(verb: 'POST', url: '/api/vorfaelle')]
	public function anlegen(): JSONResponse {
		$uid = $this->zugriff->verlangeBearbeiten();
		return new JSONResponse($this->vorfaelle->anlegen($this->eingabe(), $uid), 201);
	}

	#[NoAdminRequired]
	#[Gratis]
	#[FrontpageRoute(verb: 'PUT', url: '/api/vorfaelle/{id}', requirements: ['id' => '\d{1,18}'])]
	public function aendern(int $id): JSONResponse {
		$uid = $this->zugriff->verlangeBearbeiten();
		return new JSONResponse($this->vorfaelle->aendern($id, $this->eingabe(), $uid));
	}

	#[NoAdminRequired]
	#[Gratis]
	#[FrontpageRoute(verb: 'PUT', url: '/api/vorfaelle/{id}/schritte/{schritt}', requirements: ['id' => '\d{1,18}', 'schritt' => '[a-z][a-z0-9-]{0,40}'])]
	public function schritt(int $id, string $schritt): JSONResponse {
		$uid = $this->zugriff->verlangeBearbeiten();
		if (preg_match('/^[a-z][a-z0-9-]{0,40}$/D', $schritt) !== 1) {
			throw Fehler::nichtGefunden();
		}
		$d = $this->eingabe();
		unset($d['schritt']);
		return new JSONResponse($this->vorfaelle->schritt($id, $schritt, $d, $uid));
	}

	#[NoAdminRequired]
	#[Gratis]
	#[PasswordConfirmationRequired]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/vorfaelle/{id}', requirements: ['id' => '\d{1,18}'])]
	public function loeschen(int $id): JSONResponse {
		$uid = $this->zugriff->verlangeBearbeiten();
		$this->vorfaelle->loeschen($id, $uid);
		return new JSONResponse(['ok' => true]);
	}

	/** @return array<string, mixed> */
	private function eingabe(): array {
		$p = $this->request->getParams();
		unset($p['id'], $p['_route']);
		/** @var array<string, mixed> $p */
		return $p;
	}
}
