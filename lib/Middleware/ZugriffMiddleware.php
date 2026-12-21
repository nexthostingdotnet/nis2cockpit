<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Middleware;

use OCA\Nis2Cockpit\Controller\CockpitController;
use OCA\Nis2Cockpit\Controller\HandbuchController;
use OCA\Nis2Cockpit\Controller\SeiteController;
use OCA\Nis2Cockpit\Controller\VorfallController;
use OCA\Nis2Cockpit\Controller\WarnungController;
use OCA\Nis2Cockpit\Service\Zugriff;
use OCP\AppFramework\Middleware;

/**
 * Zugriffsprüfung VOR der Plus-Prüfung: Wer weder Lese- noch Bearbeitungsrecht hat, bekommt bei allen Routen des
 * Cockpits 404 – auch bei Plus-Routen, also keinen Hinweis „plus_noetig“. Die Controller prüfen danach selbst noch
 * einmal (Lesen oder Bearbeiten). Einstellungs-, Lizenz- und Diagnose-Routen sind Admin-Routen und hier nicht betroffen.
 * Registrierung in Application::register() vor der PlusMiddleware.
 *
 * @psalm-api
 */
class ZugriffMiddleware extends Middleware {
	private const CONTROLLER = [CockpitController::class, HandbuchController::class, VorfallController::class, SeiteController::class, WarnungController::class];

	public function __construct(
		private Zugriff $zugriff,
	) {
	}

	#[\Override]
	public function beforeController($controller, $methodName): void {
		foreach (self::CONTROLLER as $klasse) {
			if ($controller instanceof $klasse) {
				$this->zugriff->verlangeLesen();
				return;
			}
		}
	}
}
