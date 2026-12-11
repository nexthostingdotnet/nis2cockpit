<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Service;

use OCA\Nis2Cockpit\AppInfo\Application;
use OCA\Nis2Cockpit\Db\Tabelle;
use OCA\Nis2Cockpit\Inhalt\InhaltDienst;
use OCA\Nis2Cockpit\Lizenz\Lizenz;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\L10N\IFactory;

/**
 * Österreich (Plus „at_modul“): Prüfpunkte zur Vorbereitung der Selbstdeklaration nach NISG 2026 aus dem gepflegten
 * Paket „at“. Je Punkt ein Stand und eine Notiz. Die Selbstdeklaration selbst gibt die Einrichtung bei der Behörde ab.
 * Gespeicherte Stände bleiben ohne Plus lesbar.
 *
 * @psalm-api
 * @psalm-type Punkt = array{id: string, titel: string, hilfe: string, status: string, notiz: string, geaendert: int}
 * @psalm-type Gruppe = array{id: string, titel: string, punkte: list<Punkt>}
 */
class OesterreichDienst {
	public const MODUL = 'at';
	public const STATUS = ['offen', 'ja', 'teilweise', 'nein', 'nicht_anwendbar'];

	public function __construct(
		private Tabelle $tabelle,
		private InhaltDienst $inhalte,
		private Lizenz $lizenz,
		private Protokoll $protokoll,
		private IFactory $l10n,
		private ITimeFactory $zeit,
	) {
	}

	/** @return array{hinweis: string, version: int|null, stand: string|null, gruppen: list<Gruppe>, plus: bool} */
	public function liste(): array {
		$p = $this->inhalte->paket('oesterreich');
		$k = $this->inhalte->inSprache('oesterreich', $this->l10n->get(Application::APP_ID)->getLanguageCode()) ?? [];
		/** @var array<string, array{status: string, notiz: string, geaendert: int}> $staende */
		$staende = [];
		foreach ($this->tabelle->alle('nis2_punkt', ['modul' => self::MODUL], 'id', false, 2000) as $z) {
			$staende[(string)$z['punkt']] = ['status' => (string)$z['status'], 'notiz' => (string)($z['notiz'] ?? ''), 'geaendert' => (int)$z['geaendert']];
		}
		$gruppen = [];
		/** @var mixed $roheGruppen */
		$roheGruppen = $k['gruppen'] ?? null;
		/** @var mixed $g */
		foreach (is_array($roheGruppen) ? array_slice($roheGruppen, 0, 50) : [] as $g) {
			if (!is_array($g)) {
				continue;
			}
			/** @var mixed $gruppenId */
			$gruppenId = $g['id'] ?? null;
			/** @var mixed $rohePunkte */
			$rohePunkte = $g['punkte'] ?? null;
			if (!is_string($gruppenId) || !is_array($rohePunkte)) {
				continue;
			}
			$punkte = [];
			/** @var mixed $pt */
			foreach (array_slice($rohePunkte, 0, 200) as $pt) {
				if (!is_array($pt)) {
					continue;
				}
				/** @var mixed $punktId */
				$punktId = $pt['id'] ?? null;
				if (!is_string($punktId) || preg_match('/^[a-z0-9-]{1,64}$/D', $punktId) !== 1) {
					continue;
				}
				/** @var mixed $punktTitel */
				$punktTitel = $pt['titel'] ?? null;
				/** @var mixed $punktHilfe */
				$punktHilfe = $pt['hilfe'] ?? null;
				$punkte[] = [
					'id' => $punktId,
					'titel' => is_string($punktTitel) ? mb_substr(Eingabe::zeichenEntfernen($punktTitel, false), 0, 500) : '',
					'hilfe' => is_string($punktHilfe) ? mb_substr(Eingabe::zeichenEntfernen($punktHilfe, true), 0, 2000) : '',
				] + ($staende[$punktId] ?? ['status' => 'offen', 'notiz' => '', 'geaendert' => 0]);
			}
			/** @var mixed $gruppenTitel */
			$gruppenTitel = $g['titel'] ?? null;
			$gruppen[] = ['id' => mb_substr($gruppenId, 0, 64), 'titel' => is_string($gruppenTitel) ? mb_substr(Eingabe::zeichenEntfernen($gruppenTitel, false), 0, 200) : '', 'punkte' => $punkte];
		}
		/** @var mixed $hinweis */
		$hinweis = $k['hinweis'] ?? null;
		return [
			'hinweis' => is_string($hinweis) ? mb_substr(Eingabe::zeichenEntfernen($hinweis, true), 0, 3000) : '',
			'version' => $p['version'] ?? null,
			'stand' => $p['stand'] ?? null,
			'gruppen' => $gruppen,
			'plus' => $this->lizenz->hat('at_modul'),
		];
	}

	/** @param array<array-key, mixed> $d */
	public function setzen(string $punkt, array $d, string $uid): void {
		$this->lizenz->verlange('at_modul');
		$bekannt = false;
		foreach ($this->liste()['gruppen'] as $g) {
			foreach ($g['punkte'] as $p) {
				$bekannt = $bekannt || $p['id'] === $punkt;
			}
		}
		if (!$bekannt) {
			throw Fehler::nichtGefunden();
		}
		$werte = [
			'status' => Eingabe::wahl($d['status'] ?? null, 'status', self::STATUS),
			'notiz' => Eingabe::text($d['notiz'] ?? '', 'notiz', 5000, false, true),
			'geaendert' => $this->zeit->getTime(),
			'geaendert_von' => $uid,
		];
		$this->tabelle->atomar(function () use ($punkt, $werte): void {
			$z = $this->tabelle->alle('nis2_punkt', ['modul' => self::MODUL, 'punkt' => $punkt], 'id', false, 1)[0] ?? null;
			if ($z === null) {
				$this->tabelle->einfuegen('nis2_punkt', ['modul' => self::MODUL, 'punkt' => $punkt] + $werte);
			} else {
				$this->tabelle->aendern('nis2_punkt', (int)$z['id'], $werte);
			}
		});
		$this->protokoll->vermerken($uid, 'punkt', null, 'at_' . $werte['status'], $punkt);
	}
}
