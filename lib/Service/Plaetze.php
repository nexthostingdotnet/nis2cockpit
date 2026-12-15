<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Service;

use OCP\IGroupManager;

/**
 * Plätze = Personen mit einer Rolle im Cockpit: die unterschiedlichen, aktiven Mitglieder der Gruppen mit
 * Bearbeitungsrecht. Leser (Gruppen „nur lesen“) zählen nicht, ebenso wenig Nextcloud-Admins, die keiner dieser Gruppen
 * angehören (wie bei E-Rechnung). Grenze = Lizenz::plaetze(): null = Plus aus (keine Grenze, die Gratisfunktionen
 * sind unbegrenzt), 0 = unbegrenzt.
 *
 * Mitglieder kommen auch ohne die App in Gruppen dazu. Eine harte Sperre ist deshalb unmöglich: geprüft wird nur beim
 * Einstellen der Gruppen, eine bestehende Überschreitung sperrt nichts und wird in der Verwaltung angezeigt.
 *
 * @psalm-api
 */
class Plaetze {
	public function __construct(
		private Zugriff $zugriff,
		private IGroupManager $gruppen,
	) {
	}

	/**
	 * @param list<string> $gruppen
	 * @return array<string, true> UID => true (ohne Doppelte, ohne deaktivierte Konten)
	 */
	public function personen(array $gruppen): array {
		$aus = [];
		foreach ($gruppen as $g) {
			foreach ($this->gruppen->get($g)?->getUsers() ?? [] as $u) {
				if ($u->isEnabled()) {
					$aus[$u->getUID()] = true;
				}
			}
		}
		return $aus;
	}

	public function genutzt(): int {
		return count($this->personen($this->zugriff->gruppen(Zugriff::BEARBEITEN)));
	}

	public function ueberschritten(?int $grenze): bool {
		return $grenze !== null && $grenze > 0 && $this->genutzt() > $grenze;
	}

	/**
	 * Darf die Vergabe von $vorher auf $nachher Personen gehen? Ohne Grenze immer; über der Grenze nur, wenn es nicht
	 * mehr werden (eine bestehende Überschreitung darf bleiben oder kleiner werden).
	 */
	public static function erlaubt(int $vorher, int $nachher, ?int $grenze): bool {
		if ($grenze === null || $grenze <= 0) {
			return true;
		}
		return $nachher <= $grenze || $nachher <= $vorher;
	}

	/**
	 * Wirft Fehler „plaetze“ (409), wenn die neuen Bearbeiten-Gruppen mehr Personen ergeben, als die Lizenz erlaubt.
	 *
	 * @param list<string> $neueGruppen
	 */
	public function pruefen(array $neueGruppen, ?int $grenze): void {
		if ($grenze === null || $grenze <= 0) {
			return;
		}
		$nachher = count($this->personen($neueGruppen));
		if (!self::erlaubt($this->genutzt(), $nachher, $grenze)) {
			throw Fehler::zustand('plaetze');
		}
	}

	/** @return array{genutzt: int, grenze: ?int, ueberschritten: bool} */
	public function stand(?int $grenze): array {
		$genutzt = $this->genutzt();
		return ['genutzt' => $genutzt, 'grenze' => $grenze, 'ueberschritten' => $grenze !== null && $grenze > 0 && $genutzt > $grenze];
	}
}
