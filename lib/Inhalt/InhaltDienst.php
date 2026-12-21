<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Inhalt;

use OCA\Nis2Cockpit\Lizenz\Inhalte;

/**
 * Gepflegte Inhaltspakete (Plus) aus Sicht der App: Fristprofile, Maßnahmenkatalog, Notfallvorlagen, Prüfpunkte
 * Österreich. Abruf, Signatur, Bindung und Ablage erledigt das Lizenzpaket (Inhalte, SCHNITTSTELLE 3.15); hier wird nur
 * der passende Sprachteil gewählt. Jedes Paket ist {"de": {…}, "en": {…}, …}.
 *
 * Ohne gültige Lieferung oder ohne Plus liefert inSprache() null, dann gilt der eingebaute Grundstand der App. Was einmal
 * aus einem Paket übernommen wurde (Maßnahmen, Handbuchabschnitte, das Profil eines Vorfalls), bleibt gespeichert.
 *
 * @psalm-api
 */
class InhaltDienst {
	/** Paket => Plus-Funktion (gleich wie lizenz-server/src/config/lizenz.php → apps.nis2cockpit.inhalte) */
	public const PAKETE = [
		'fristprofile' => 'fristprofile',
		'massnahmen' => 'katalog',
		'notfallvorlagen' => 'notfallhandbuch',
		'oesterreich' => 'at_modul',
		// Sicherheitswarnungen: ohne Sprachteile, Abgleich nur in dieser Nextcloud (Warnung\WarnDienst)
		'warnungen' => 'warnungen',
	];

	/** @var array<string, array<array-key, mixed>|null> */
	private array $cache = [];

	public function __construct(
		private Inhalte $inhalte,
	) {
	}

	/**
	 * Ganzer Inhalt eines nutzbaren Pakets (für Pakete ohne Sprachteile wie „warnungen“), sonst null.
	 *
	 * @return array<array-key, mixed>|null
	 */
	public function roh(string $paket): ?array {
		return $this->aktuell($paket);
	}

	/** @return array<array-key, mixed>|null */
	private function aktuell(string $paket): ?array {
		if (!array_key_exists($paket, $this->cache)) {
			$this->cache[$paket] = array_key_exists($paket, self::PAKETE) ? $this->inhalte->aktuell($paket) : null;
		}
		return $this->cache[$paket];
	}

	/**
	 * Version und Stand eines nutzbaren Pakets, sonst null.
	 *
	 * @return array{version: int, stand: string}|null
	 */
	public function paket(string $paket): ?array {
		if ($this->aktuell($paket) === null) {
			return null;
		}
		$s = $this->inhalte->stand($paket);
		return ['version' => $s['version'] ?? 0, 'stand' => $s['stand'] ?? ''];
	}

	/**
	 * Teil eines Pakets in der passenden Sprache (de_DE → de, sonst Englisch, sonst Deutsch).
	 *
	 * @return array<array-key, mixed>|null
	 */
	public function inSprache(string $paket, string $sprache): ?array {
		$p = $this->aktuell($paket);
		if ($p === null) {
			return null;
		}
		foreach ([$sprache, strtolower(substr($sprache, 0, 2)), 'en', 'de'] as $s) {
			if (isset($p[$s]) && is_array($p[$s])) {
				return $p[$s];
			}
		}
		return null;
	}

	/**
	 * Stand je Paket für die Einrichtungsseite und die Diagnose (zustand: aktuell, veraltet, abgelaufen, ohne_plus, keins,
	 * ungueltig).
	 *
	 * @return array<string, array{zustand: string, version: ?int, stand: ?string, pruefen_bis: ?string, letzter_abruf: ?string}>
	 */
	public function stand(): array {
		$aus = [];
		foreach (array_keys(self::PAKETE) as $paket) {
			$s = $this->inhalte->stand($paket);
			$aus[$paket] = ['zustand' => $s['zustand'], 'version' => $s['version'], 'stand' => $s['stand'], 'pruefen_bis' => $s['pruefen_bis'], 'letzter_abruf' => $s['letzter_abruf']];
		}
		return $aus;
	}
}
