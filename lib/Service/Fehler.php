<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Service;

/**
 * Fachlicher Fehler mit festem Kürzel und HTTP-Status. Die FehlerMiddleware macht daraus {"fehler": "<kuerzel>"}
 * (bei Eingabefehlern zusätzlich {"feld": "<name>"}). Nie Nutzereingaben im Kürzel.
 *
 * @psalm-api
 */
final class Fehler extends \Exception {
	private function __construct(
		public readonly string $kuerzel,
		public readonly int $status,
		public readonly ?string $feld = null,
	) {
		parent::__construct($kuerzel);
	}

	public static function eingabe(string $feld): self {
		return new self('eingabe', 400, $feld);
	}

	public static function nichtGefunden(): self {
		return new self('nicht_gefunden', 404);
	}

	public static function verboten(): self {
		return new self('verboten', 403);
	}

	public static function zustand(string $kuerzel): self {
		return new self($kuerzel, 409);
	}

	public static function dienst(string $kuerzel): self {
		return new self($kuerzel, 502);
	}
}
