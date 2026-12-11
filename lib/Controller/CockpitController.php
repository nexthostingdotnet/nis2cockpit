<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Controller;

use OCA\Nis2Cockpit\AppInfo\Application;
use OCA\Nis2Cockpit\Inhalt\InhaltDienst;
use OCA\Nis2Cockpit\Lizenz\Gratis;
use OCA\Nis2Cockpit\Lizenz\Plus;
use OCA\Nis2Cockpit\Service\Eingabe;
use OCA\Nis2Cockpit\Service\Einrichtung;
use OCA\Nis2Cockpit\Service\ExportDienst;
use OCA\Nis2Cockpit\Service\LageDienst;
use OCA\Nis2Cockpit\Service\MassnahmenDienst;
use OCA\Nis2Cockpit\Service\Profile;
use OCA\Nis2Cockpit\Service\Protokoll;
use OCA\Nis2Cockpit\Service\RegisterDienst;
use OCA\Nis2Cockpit\Service\Zugriff;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IRequest;

/**
 * Übersicht, Einrichtung, Register, Maßnahmen, Protokoll, Export und Inhaltspakete. Lesen: Lese- oder
 * Bearbeiten-Gruppe (sonst 404). Schreiben: Bearbeiten-Gruppe oder Admin (sonst 403).
 *
 * @psalm-api
 */
class CockpitController extends Controller {
	public function __construct(
		IRequest $request,
		private Zugriff $zugriff,
		private LageDienst $lage,
		private Einrichtung $einrichtung,
		private RegisterDienst $register,
		private MassnahmenDienst $massnahmen,
		private Profile $profile,
		private Protokoll $protokoll,
		private ExportDienst $export,
		private InhaltDienst $inhalte,
		private ITimeFactory $zeit,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/** Alles, was die Oberfläche beim Start braucht. */
	#[NoAdminRequired]
	#[Gratis]
	#[FrontpageRoute(verb: 'GET', url: '/api/stand')]
	public function stand(): JSONResponse {
		$uid = $this->zugriff->verlangeLesen();
		$land = $this->einrichtung->land();
		return new JSONResponse([
			'lage' => $this->lage->uebersicht(),
			'darf_bearbeiten' => $this->zugriff->darfBearbeiten($uid),
			'bereiche' => $this->massnahmen->bereiche(),
			'profile' => [
				'nis2' => $this->profile->verfuegbar('nis2'),
				'datenpanne' => $this->profile->verfuegbar('datenpanne'),
			],
			'vorschlag' => [
				'nis2' => $this->profile->vorschlag('nis2', $land),
				'datenpanne' => $this->profile->vorschlag('datenpanne', $land),
			],
			'inhalte' => $this->inhalte->stand(),
		]);
	}

	#[NoAdminRequired]
	#[Gratis]
	#[FrontpageRoute(verb: 'PUT', url: '/api/einrichtung')]
	public function einrichtungSpeichern(): JSONResponse {
		$uid = $this->zugriff->verlangeBearbeiten();
		$alt = $this->einrichtung->lesen();
		$neu = $this->einrichtung->speichern($this->eingabe());
		$this->protokoll->vermerken($uid, 'einrichtung', null, 'geaendert');
		if ($neu['schulung_leitung'] !== null && $neu['schulung_leitung'] !== $alt['schulung_leitung']) {
			$this->protokoll->vermerken($uid, 'einrichtung', null, 'schulung_leitung', $neu['schulung_leitung']);
		}
		return new JSONResponse($neu);
	}

	#[NoAdminRequired]
	#[Gratis]
	#[FrontpageRoute(verb: 'GET', url: '/api/register')]
	public function registerListe(): JSONResponse {
		$this->zugriff->verlangeLesen();
		return new JSONResponse($this->register->liste());
	}

	#[NoAdminRequired]
	#[Gratis]
	#[FrontpageRoute(verb: 'POST', url: '/api/register')]
	public function registerAnlegen(): JSONResponse {
		$uid = $this->zugriff->verlangeBearbeiten();
		return new JSONResponse($this->register->anlegen($this->eingabe(), $uid), 201);
	}

	#[NoAdminRequired]
	#[Gratis]
	#[FrontpageRoute(verb: 'PUT', url: '/api/register/{id}', requirements: ['id' => '\d{1,18}'])]
	public function registerAendern(int $id): JSONResponse {
		$uid = $this->zugriff->verlangeBearbeiten();
		return new JSONResponse($this->register->aendern($id, $this->eingabe(), $uid));
	}

	#[NoAdminRequired]
	#[Gratis]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/register/{id}', requirements: ['id' => '\d{1,18}'])]
	public function registerLoeschen(int $id): JSONResponse {
		$uid = $this->zugriff->verlangeBearbeiten();
		$this->register->loeschen($id, $uid);
		return new JSONResponse(['ok' => true]);
	}

	#[NoAdminRequired]
	#[Gratis]
	#[FrontpageRoute(verb: 'GET', url: '/api/massnahmen')]
	public function massnahmenListe(): JSONResponse {
		$this->zugriff->verlangeLesen();
		return new JSONResponse($this->massnahmen->liste());
	}

	#[NoAdminRequired]
	#[Gratis]
	#[FrontpageRoute(verb: 'POST', url: '/api/massnahmen')]
	public function massnahmeAnlegen(): JSONResponse {
		$uid = $this->zugriff->verlangeBearbeiten();
		return new JSONResponse($this->massnahmen->anlegen($this->eingabe(), $uid), 201);
	}

	#[NoAdminRequired]
	#[Gratis]
	#[FrontpageRoute(verb: 'PUT', url: '/api/massnahmen/{id}', requirements: ['id' => '\d{1,18}'])]
	public function massnahmeAendern(int $id): JSONResponse {
		$uid = $this->zugriff->verlangeBearbeiten();
		return new JSONResponse($this->massnahmen->aendern($id, $this->eingabe(), $uid));
	}

	#[NoAdminRequired]
	#[Gratis]
	#[FrontpageRoute(verb: 'DELETE', url: '/api/massnahmen/{id}', requirements: ['id' => '\d{1,18}'])]
	public function massnahmeLoeschen(int $id): JSONResponse {
		$uid = $this->zugriff->verlangeBearbeiten();
		$this->massnahmen->loeschen($id, $uid);
		return new JSONResponse(['ok' => true]);
	}

	#[NoAdminRequired]
	#[Plus('katalog')]
	#[FrontpageRoute(verb: 'GET', url: '/api/katalog')]
	public function katalog(): JSONResponse {
		$this->zugriff->verlangeLesen();
		return new JSONResponse($this->massnahmen->katalog());
	}

	#[NoAdminRequired]
	#[Plus('katalog')]
	#[FrontpageRoute(verb: 'POST', url: '/api/katalog/uebernehmen')]
	public function katalogUebernehmen(): JSONResponse {
		$uid = $this->zugriff->verlangeBearbeiten();
		$ids = Eingabe::liste($this->request->getParam('ids'), 'ids', 500);
		return new JSONResponse(['neu' => $this->massnahmen->uebernehmen($ids, $uid)]);
	}

	#[NoAdminRequired]
	#[Gratis]
	#[FrontpageRoute(verb: 'GET', url: '/api/protokoll')]
	public function protokoll(): JSONResponse {
		$this->zugriff->verlangeLesen();
		// Blättern: ?vor=<ID> liefert die nächsten älteren Einträge
		/** @var mixed $vor */
		$vor = $this->request->getParam('vor');
		$vorId = $vor === null || $vor === '' ? null : Eingabe::zahl($vor, 'vor', 1, PHP_INT_MAX);
		return new JSONResponse($this->protokoll->liste(null, null, Protokoll::SEITE, $vorId));
	}

	/** Datenexport: immer kostenlos (auch nach Ende von Plus). */
	#[NoAdminRequired]
	#[Gratis]
	#[UserRateLimit(limit: 20, period: 3600)]
	#[FrontpageRoute(verb: 'GET', url: '/api/export')]
	public function export(): DataDownloadResponse {
		$uid = $this->zugriff->verlangeLesen();
		$this->protokoll->vermerken($uid, 'export', null, 'export');
		$r = new DataDownloadResponse(Eingabe::json($this->export->alles()), 'nis2-cockpit-' . gmdate('Y-m-d', $this->zeit->getTime()) . '.json', 'application/json');
		$r->addHeader('Cache-Control', 'no-store');
		return $r;
	}

	/** JSON-Körper der Anfrage ohne Routen-Parameter. @return array<string, mixed> */
	private function eingabe(): array {
		$p = $this->request->getParams();
		unset($p['id'], $p['_route']);
		/** @var array<string, mixed> $p */
		return $p;
	}
}
