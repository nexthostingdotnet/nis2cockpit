<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Service;

use OCP\IUserManager;

/**
 * Verantwortliche Personen: nur vorhandene Nextcloud-Konten; Anzeigenamen für Listen und Bericht.
 *
 * @psalm-api
 */
class Personen {
	/** @var array<string, string> */
	private array $namen = [];

	public function __construct(
		private IUserManager $nutzer,
	) {
	}

	public function pruefen(mixed $wert, string $feld): ?string {
		$uid = Eingabe::uid($wert, $feld);
		if ($uid !== null && !$this->nutzer->userExists($uid)) {
			throw Fehler::eingabe($feld);
		}
		return $uid;
	}

	public function name(?string $uid): ?string {
		if ($uid === null || $uid === '') {
			return null;
		}
		return $this->namen[$uid] ??= ($this->nutzer->getDisplayName($uid) ?? $uid);
	}
}
