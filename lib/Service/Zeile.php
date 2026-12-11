<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Service;

/**
 * Werte aus Datenbankzeilen typsicher lesen (Zeilen kommen als array<string, mixed>).
 *
 * @psalm-api
 */
final class Zeile {
	/**
	 * Text oder null (null, fehlend und alles, was kein Text ist, ergibt null).
	 *
	 * @param array<array-key, mixed> $zeile
	 */
	public static function textOderNull(array $zeile, string $schluessel): ?string {
		/** @var mixed $wert */
		$wert = $zeile[$schluessel] ?? null;
		return is_string($wert) ? $wert : null;
	}
}
