<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\AppInfo;

use OCA\Nis2Cockpit\Diagnose\AppDiagnose;
use OCA\Nis2Cockpit\Inhalt\Quelle;
use OCA\Nis2Cockpit\Lizenz\DiagnoseQuelle;
use OCA\Nis2Cockpit\Lizenz\FunktionenQuelle;
use OCA\Nis2Cockpit\Lizenz\HinweisQuelle;
use OCA\Nis2Cockpit\Lizenz\InhaltQuelle;
use OCA\Nis2Cockpit\Lizenz\Notifier;
use OCA\Nis2Cockpit\Lizenz\PlusMiddleware;
use OCA\Nis2Cockpit\Middleware\FehlerMiddleware;
use OCA\Nis2Cockpit\Middleware\ZugriffMiddleware;
use OCA\Nis2Cockpit\Notification\Hinweise;
use OCA\Nis2Cockpit\Plus\Funktionen;
use OCA\Nis2Cockpit\Plus\Hinweise as KartenHinweise;
use OCA\Nis2Cockpit\Service\Zugriff;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\INavigationManager;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\L10N\IFactory;

/** @psalm-api */
class Application extends App implements IBootstrap {
	public const APP_ID = 'nis2cockpit';

	public function __construct(array $urlParams = []) {
		parent::__construct(self::APP_ID, $urlParams);
	}

	#[\Override]
	public function register(IRegistrationContext $context): void {
		// Lizenzpaket (lib/Lizenz, erzeugt aus pakete/lizenz): Plus-Funktionen der App und Benachrichtigungen
		$context->registerServiceAlias(FunktionenQuelle::class, Funktionen::class);
		$context->registerServiceAlias(HinweisQuelle::class, KartenHinweise::class);
		// Diagnosebericht und anonyme Nutzungsstatistik (Opt-in): Beitrag der App
		$context->registerServiceAlias(DiagnoseQuelle::class, AppDiagnose::class);
		$context->registerServiceAlias(InhaltQuelle::class, Quelle::class);
		$context->registerNotifierService(Notifier::class);
		$context->registerNotifierService(Hinweise::class);
		// Reihenfolge wichtig: beforeController läuft in dieser Reihenfolge, afterException rückwärts und nur für
		// Middlewares, deren beforeController schon dran war.
		//  1. FehlerMiddleware zuerst: ihr afterException sieht so jede Ausnahme, auch die der ZugriffMiddleware.
		//  2. ZugriffMiddleware: Unbeteiligte bekommen 404, bevor die Plus-Prüfung etwas verrät (Befund 10).
		//  3. PlusMiddleware setzt #[Plus('…')] an Controller-Methoden serverseitig durch (403 {"fehler":"plus_noetig"}).
		$context->registerMiddleware(FehlerMiddleware::class);
		$context->registerMiddleware(ZugriffMiddleware::class);
		$context->registerMiddleware(PlusMiddleware::class);
	}

	#[\Override]
	public function boot(IBootContext $context): void {
		$context->injectFn(function (INavigationManager $nav, IUserSession $session, Zugriff $zugriff, IURLGenerator $url, IFactory $l10n): void {
			$user = $session->getUser();
			// Menüpunkt nur für Personen mit Lese- oder Bearbeitungsrecht
			if ($user === null || !$zugriff->darfLesen($user->getUID())) {
				return;
			}
			$nav->add(function () use ($url, $l10n): array {
				return [
					'id' => self::APP_ID,
					'order' => 62,
					'href' => $url->linkToRoute(self::APP_ID . '.seite.index'),
					'icon' => $url->imagePath(self::APP_ID, 'app.svg'),
					'name' => $l10n->get(self::APP_ID)->t('NIS2 Cockpit'),
				];
			});
		});
	}
}
