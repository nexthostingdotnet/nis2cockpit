<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Middleware;

use OCA\Nis2Cockpit\Lizenz\PlusNoetig;
use OCA\Nis2Cockpit\Service\Fehler;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Middleware;

/**
 * Fachliche Fehler als JSON mit Status (nur Kürzel und Feldname, nie Werte). Seiten bekommen bei 404 die normale
 * Fehlerseite von Nextcloud. Alles andere geht unverändert an Nextcloud.
 *
 * @psalm-api
 */
class FehlerMiddleware extends Middleware {
	#[\Override]
	public function afterException($controller, $methodName, \Exception $exception): Response {
		$seite = in_array($methodName, ['index', 'bericht', 'handbuchDruck'], true);
		if ($exception instanceof PlusNoetig) {
			return new JSONResponse(['fehler' => 'plus_noetig', 'funktion' => $exception->funktion], 403);
		}
		if ($exception instanceof Fehler) {
			if ($seite) {
				$r = new TemplateResponse('core', '404', [], TemplateResponse::RENDER_AS_GUEST);
				$r->setStatus(404);
				return $r;
			}
			$aus = ['fehler' => $exception->kuerzel];
			if ($exception->feld !== null) {
				$aus['feld'] = $exception->feld;
			}
			/** @psalm-suppress ArgumentTypeCoercion Status kommt aus den festen Fabrikmethoden von Fehler */
			return new JSONResponse($aus, $exception->status);
		}
		throw $exception;
	}
}
