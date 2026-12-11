<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Service;

use OCA\Nis2Cockpit\AppInfo\Application;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserSession;

/**
 * Rechte im Cockpit. Zwei Rollen, vom Admin über Gruppen vergeben (Einstellungen → NIS2 Cockpit):
 *  - Bearbeiten: alles lesen und ändern (Sicherheitsteam, IT, Informationssicherheit)
 *  - Lesen: alles lesen und den Bericht zur Kenntnis nehmen (POST /api/bericht/kenntnis, eigener Protokolleintrag;
 *    z. B. Geschäftsleitung)
 * Nextcloud-Admins dürfen immer bearbeiten. Alle anderen sehen weder Menüpunkt noch Daten (404).
 *
 * @psalm-api
 */
class Zugriff {
	public const BEARBEITEN = 'gruppen_bearbeiten';
	public const LESEN = 'gruppen_lesen';

	public function __construct(
		private IAppConfig $config,
		private IGroupManager $gruppen,
		private IUserSession $session,
	) {
	}

	public function uid(): string {
		return $this->session->getUser()?->getUID() ?? '';
	}

	/** @return list<string> */
	public function gruppen(string $rolle): array {
		$a = Eingabe::ausJson($this->config->getValueString(Application::APP_ID, $rolle, '[]'));
		return array_values(array_filter($a, static fn ($g): bool => is_string($g) && $g !== ''));
	}

	/** @param list<string> $gruppen */
	public function gruppenSetzen(string $rolle, array $gruppen): void {
		if (!in_array($rolle, [self::BEARBEITEN, self::LESEN], true)) {
			throw new \InvalidArgumentException('Rolle');
		}
		$this->config->setValueString(Application::APP_ID, $rolle, Eingabe::json(array_values(array_unique($gruppen))));
	}

	private function inGruppe(string $uid, string $rolle): bool {
		foreach ($this->gruppen($rolle) as $g) {
			if ($this->gruppen->isInGroup($uid, $g)) {
				return true;
			}
		}
		return false;
	}

	public function darfBearbeiten(?string $uid = null): bool {
		$uid ??= $this->uid();
		return $uid !== '' && ($this->gruppen->isAdmin($uid) || $this->inGruppe($uid, self::BEARBEITEN));
	}

	public function darfLesen(?string $uid = null): bool {
		$uid ??= $this->uid();
		return $uid !== '' && ($this->darfBearbeiten($uid) || $this->inGruppe($uid, self::LESEN));
	}

	/**
	 * Wirft 404 (nicht 403): Unbeteiligte bekommen keine Daten und keinen Hinweis auf Plus. Die ZugriffMiddleware ruft
	 * das vor der Plus-Prüfung auf. (Dass die App installiert ist, steht ohnehin in der App-Liste.)
	 */
	public function verlangeLesen(): string {
		$uid = $this->uid();
		if (!$this->darfLesen($uid)) {
			throw Fehler::nichtGefunden();
		}
		return $uid;
	}

	public function verlangeBearbeiten(): string {
		$uid = $this->verlangeLesen();
		if (!$this->darfBearbeiten($uid)) {
			throw Fehler::verboten();
		}
		return $uid;
	}

	/**
	 * Wer Fristen-Hinweise bekommt: alle Mitglieder der Bearbeiten-Gruppen; ist keine Gruppe gesetzt, die Admins.
	 *
	 * @return list<string>
	 */
	public function bearbeiter(): array {
		$uids = [];
		$gruppen = $this->gruppen(self::BEARBEITEN);
		if ($gruppen === []) {
			$gruppen = ['admin'];
		}
		foreach ($gruppen as $g) {
			foreach ($this->gruppen->get($g)?->getUsers() ?? [] as $u) {
				if ($u->isEnabled()) {
					$uids[$u->getUID()] = true;
				}
			}
		}
		return array_keys($uids);
	}
}
