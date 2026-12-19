<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Controller;

use OCA\Nis2Cockpit\AppInfo\Application;
use OCA\Nis2Cockpit\Lizenz\Gratis;
use OCA\Nis2Cockpit\Lizenz\Hinweise;
use OCA\Nis2Cockpit\Lizenz\Plus;
use OCA\Nis2Cockpit\Lizenz\Uebersicht;
use OCA\Nis2Cockpit\Service\Einrichtung;
use OCA\Nis2Cockpit\Service\HandbuchDienst;
use OCA\Nis2Cockpit\Service\LageDienst;
use OCA\Nis2Cockpit\Service\MassnahmenDienst;
use OCA\Nis2Cockpit\Service\Protokoll;
use OCA\Nis2Cockpit\Service\Zugriff;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IDateTimeFormatter;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\Util;

/**
 * Seiten: Oberfläche, druckbarer Bericht für die Geschäftsleitung (Plus) und Druckfassung des Notfallhandbuchs.
 * Nur für Personen mit Lesezugriff; alle anderen bekommen 404.
 *
 * @psalm-api
 */
class SeiteController extends Controller {
	public function __construct(
		IRequest $request,
		private Zugriff $zugriff,
		private IInitialState $initialState,
		private Uebersicht $uebersicht,
		private Hinweise $hinweise,
		private LageDienst $lage,
		private MassnahmenDienst $massnahmen,
		private HandbuchDienst $handbuch,
		private Einrichtung $einrichtung,
		private Protokoll $protokoll,
		private IGroupManager $gruppen,
		private IDateTimeFormatter $datum,
		private IL10N $l,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[Gratis]
	#[FrontpageRoute(verb: 'GET', url: '/')]
	public function index(): TemplateResponse {
		$uid = $this->zugriff->verlangeLesen();
		$this->uebersicht->bereitstellen($this->initialState);
		// Test- oder Bewertungskarte (nur Admins, höchstens eine je Aufruf; Beschluss Reichweite 19.12.)
		$this->hinweise->bereitstellen($this->initialState);
		$this->initialState->provideInitialState('start', [
			'nutzer' => $uid,
			'admin' => $this->gruppen->isAdmin($uid),
			'darf_bearbeiten' => $this->zugriff->darfBearbeiten($uid),
		]);
		Util::addScript(Application::APP_ID, Application::APP_ID . '-main');
		Util::addStyle(Application::APP_ID, Application::APP_ID . '-main');
		$r = new TemplateResponse(Application::APP_ID, 'main');
		$r->addHeader('Cache-Control', 'no-store');
		$r->addHeader('Referrer-Policy', 'no-referrer');
		return $r;
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[Plus('bericht')]
	#[FrontpageRoute(verb: 'GET', url: '/bericht')]
	public function bericht(): TemplateResponse {
		$this->zugriff->verlangeLesen();
		$lage = $this->lage->uebersicht();
		$massnahmen = $this->massnahmen->liste();
		return $this->druck('bericht', [
			'lage' => $lage,
			'bereiche' => $this->massnahmen->bereiche(),
			'offeneMassnahmen' => array_values(array_filter($massnahmen, static fn (array $m): bool => in_array($m['status'], ['offen', 'in_arbeit'], true))),
			'nachweise' => $this->protokoll->nachweise('kenntnis_bericht', 5),
			'schulungen' => $this->protokoll->nachweise('schulung_leitung', 5),
		]);
	}

	#[NoAdminRequired]
	#[NoCSRFRequired]
	#[Gratis]
	#[FrontpageRoute(verb: 'GET', url: '/handbuch/druck')]
	public function handbuchDruck(): TemplateResponse {
		$this->zugriff->verlangeLesen();
		return $this->druck('handbuch', [
			'abschnitte' => $this->handbuch->liste(),
			'geprueft' => $this->handbuch->letztePruefung(),
			'einrichtung' => $this->einrichtung->lesen(),
		]);
	}

	/** Eigenständige Druckseite ohne Nextcloud-Rahmen, ohne Skripte; Werte nur über p() ausgegeben. */
	private function druck(string $vorlage, array $werte): TemplateResponse {
		$werte['l'] = $this->l;
		$werte['datum'] = fn (?int $t, string $art = 'long'): string => $t === null ? '–' : $this->datum->formatDateTime($t, $art, 'short', null, $this->l);
		$werte['tag'] = fn (?int $t): string => $t === null ? '–' : $this->datum->formatDate($t, 'long', null, $this->l);
		$werte['jetzt'] = time();
		$r = new TemplateResponse(Application::APP_ID, $vorlage, $werte, TemplateResponse::RENDER_AS_BLANK);
		$csp = new ContentSecurityPolicy();
		$csp->allowInlineStyle(true);
		$r->setContentSecurityPolicy($csp);
		$r->addHeader('Cache-Control', 'no-store');
		$r->addHeader('Referrer-Policy', 'no-referrer');
		$r->addHeader('X-Robots-Tag', 'noindex, nofollow');
		return $r;
	}
}
