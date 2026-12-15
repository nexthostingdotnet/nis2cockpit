<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Controller;

use OCA\Nis2Cockpit\AppInfo\Application;
use OCA\Nis2Cockpit\Lizenz\Gratis;
use OCA\Nis2Cockpit\Lizenz\Lizenz;
use OCA\Nis2Cockpit\Service\Eingabe;
use OCA\Nis2Cockpit\Service\Fehler;
use OCA\Nis2Cockpit\Service\Plaetze;
use OCA\Nis2Cockpit\Service\Protokoll;
use OCA\Nis2Cockpit\Service\Zugriff;
use OCA\Nis2Cockpit\Settings\AdminSettings;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Admin-Einstellungen: welche Gruppen das Cockpit bearbeiten oder nur lesen dürfen. Admins dürfen immer bearbeiten.
 * Mit Plus begrenzt die Stufe die Personen mit einer Rolle (Mitglieder der Bearbeiten-Gruppen, siehe Plaetze): mehr als
 * erlaubt lässt sich nicht neu einstellen (409 „plaetze“), eine bestehende Überschreitung sperrt nichts.
 *
 * @psalm-api
 */
class EinstellungenController extends Controller {
	public function __construct(
		IRequest $request,
		private Zugriff $zugriff,
		private IGroupManager $gruppen,
		private Protokoll $protokoll,
		private IUserSession $session,
		private Plaetze $plaetze,
		private Lizenz $lizenz,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/** @psalm-suppress InvalidArgument AdminSettings darf auch nur ISettings sein */
	#[Gratis]
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[FrontpageRoute(verb: 'GET', url: '/einstellungen')]
	public function lesen(): JSONResponse {
		$alle = [];
		foreach ($this->gruppen->search('', 500) as $g) {
			$alle[] = ['id' => $g->getGID(), 'name' => $g->getDisplayName()];
		}
		return new JSONResponse([
			'bearbeiten' => $this->zugriff->gruppen(Zugriff::BEARBEITEN),
			'lesen' => $this->zugriff->gruppen(Zugriff::LESEN),
			'gruppen' => $alle,
			'plaetze' => $this->plaetze->stand($this->lizenz->plaetze()),
		]);
	}

	/** @psalm-suppress InvalidArgument AdminSettings darf auch nur ISettings sein */
	#[Gratis]
	#[AuthorizedAdminSetting(settings: AdminSettings::class)]
	#[PasswordConfirmationRequired]
	#[FrontpageRoute(verb: 'PUT', url: '/einstellungen/gruppen')]
	public function gruppenSetzen(): JSONResponse {
		$neu = [];
		foreach ([Zugriff::BEARBEITEN => 'bearbeiten', Zugriff::LESEN => 'lesen'] as $rolle => $feld) {
			$liste = [];
			/** @var mixed $rohGid */
			foreach (Eingabe::liste($this->request->getParam($feld), $feld, 100) as $rohGid) {
				$gid = Eingabe::text($rohGid, $feld, 255, true);
				if (!$this->gruppen->groupExists($gid)) {
					throw Fehler::eingabe($feld);
				}
				$liste[] = $gid;
			}
			$neu[$rolle] = $liste;
		}
		$this->plaetze->pruefen($neu[Zugriff::BEARBEITEN], $this->lizenz->plaetze());
		foreach ($neu as $rolle => $liste) {
			$this->zugriff->gruppenSetzen($rolle, $liste);
		}
		$this->protokoll->vermerken($this->session->getUser()?->getUID() ?? '', 'einstellung', null, 'gruppen', 'bearbeiten=' . implode(',', $neu[Zugriff::BEARBEITEN]) . '; lesen=' . implode(',', $neu[Zugriff::LESEN]));
		return $this->lesen();
	}
}
