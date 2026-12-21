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
 * Notfallhandbuch (Plus „notfallhandbuch“): Abschnitte vom Typ kontakte, text oder checkliste – leer oder aus den
 * gepflegten Vorlagen. Lesen, Drucken und Export bleiben ohne Plus möglich; vorhandene Abschnitte bleiben änderbar.
 * Die jährliche Prüfung wird im Protokoll festgehalten (Nachweis „pruefung_handbuch“).
 *
 * @psalm-api
 * @psalm-type Abschnitt = array{id: int, typ: string, titel: string, inhalt: object, reihenfolge: int, vorlage: string|null, geaendert: int}
 * @psalm-type Vorlage = array{id: string, typ: string, titel: string, beschreibung: string, inhalt: array<string, mixed>}
 */
class HandbuchDienst {
	public const TYPEN = ['kontakte', 'text', 'checkliste'];
	public const MAX = 100;
	public const KONTAKT_FELDER = ['rolle', 'name', 'vertretung', 'erreichbar', 'alternativ'];

	public function __construct(
		private Tabelle $tabelle,
		private Protokoll $protokoll,
		private InhaltDienst $inhalte,
		private Lizenz $lizenz,
		private IFactory $l10n,
		private ITimeFactory $zeit,
	) {
	}

	/** @return list<Abschnitt> */
	public function liste(): array {
		$z = $this->tabelle->alle('nis2_handbuch', [], 'reihenfolge', false, self::MAX);
		return array_map(self::aus(...), $z);
	}

	/** @return array{hinweis: string, vorlagen: list<Vorlage>} */
	public function vorlagen(): array {
		$this->lizenz->verlange('notfallhandbuch');
		$p = $this->inhalte->inSprache('notfallvorlagen', $this->l10n->get(Application::APP_ID)->getLanguageCode()) ?? [];
		$aus = [];
		/** @var mixed $roheVorlagen */
		$roheVorlagen = $p['vorlagen'] ?? null;
		/** @var mixed $v */
		foreach (is_array($roheVorlagen) ? $roheVorlagen : [] as $v) {
			$n = self::vorlage($v);
			if ($n !== null) {
				$aus[] = $n;
			}
		}
		/** @var mixed $hinweis */
		$hinweis = $p['hinweis'] ?? null;
		return ['hinweis' => is_string($hinweis) ? mb_substr(Eingabe::zeichenEntfernen($hinweis, true), 0, 3000) : '', 'vorlagen' => $aus];
	}

	/**
	 * Neuer Abschnitt, leer (typ + titel) oder aus einer Vorlage (vorlage).
	 *
	 * @param array<array-key, mixed> $d
	 * @return Abschnitt
	 */
	public function anlegen(array $d, string $uid): array {
		$this->lizenz->verlange('notfallhandbuch');
		if ($this->tabelle->zaehle('nis2_handbuch') >= self::MAX) {
			throw Fehler::zustand('zu_viele');
		}
		if (isset($d['vorlage'])) {
			$vid = Eingabe::text($d['vorlage'], 'vorlage', 64, true);
			$v = null;
			foreach ($this->vorlagen()['vorlagen'] as $x) {
				if ($x['id'] === $vid) {
					$v = $x;
				}
			}
			if ($v === null) {
				throw Fehler::eingabe('vorlage');
			}
			$typ = $v['typ'];
			$titel = $v['titel'];
			$inhalt = $v['inhalt'];
		} else {
			$typ = Eingabe::wahl($d['typ'] ?? null, 'typ', self::TYPEN);
			$titel = Eingabe::text($d['titel'] ?? null, 'titel', 200, true);
			$inhalt = self::inhalt($typ, null);
			$vid = null;
		}
		$id = $this->tabelle->einfuegen('nis2_handbuch', [
			'typ' => $typ,
			'titel' => $titel,
			'inhalt' => Eingabe::json($inhalt),
			'reihenfolge' => $this->tabelle->zaehle('nis2_handbuch') + 1,
			'vorlage' => $vid,
			'geaendert' => $this->zeit->getTime(),
			'geaendert_von' => $uid,
		]);
		$this->protokoll->vermerken($uid, 'handbuch', $id, 'angelegt', $vid);
		return self::aus($this->zeile($id));
	}

	/**
	 * @param array<array-key, mixed> $d
	 * @return Abschnitt
	 */
	public function aendern(int $id, array $d, string $uid): array {
		$z = $this->zeile($id);
		$this->tabelle->aendern('nis2_handbuch', $id, [
			'titel' => Eingabe::text($d['titel'] ?? null, 'titel', 200, true),
			'inhalt' => Eingabe::json(self::inhalt((string)$z['typ'], $d['inhalt'] ?? null)),
			'geaendert' => $this->zeit->getTime(),
			'geaendert_von' => $uid,
		]);
		$this->protokoll->vermerken($uid, 'handbuch', $id, 'geaendert');
		return self::aus($this->zeile($id));
	}

	public function loeschen(int $id, string $uid): void {
		$alt = $this->zeile($id);
		$this->tabelle->loeschen('nis2_handbuch', $id);
		$this->protokoll->vermerken($uid, 'handbuch', $id, 'geloescht', (string)$alt['titel']);
	}

	/** @param list<mixed> $ids neue Reihenfolge (alle IDs) */
	public function reihenfolge(array $ids, string $uid): void {
		$ids = array_map(static fn (mixed $i): int => Eingabe::zahl($i, 'ids', 1, PHP_INT_MAX), Eingabe::liste($ids, 'ids', self::MAX));
		$vorhanden = array_map(static fn (array $z): int => (int)$z['id'], $this->tabelle->alle('nis2_handbuch', [], 'id', false, self::MAX));
		$a = $ids;
		$b = $vorhanden;
		sort($a);
		sort($b);
		if ($a !== $b) {
			throw Fehler::eingabe('ids');
		}
		$this->tabelle->atomar(function () use ($ids): void {
			foreach ($ids as $i => $id) {
				$this->tabelle->aendern('nis2_handbuch', $id, ['reihenfolge' => $i + 1]);
			}
		});
		$this->protokoll->vermerken($uid, 'handbuch', null, 'reihenfolge');
	}

	/** Jährliche Prüfung festhalten (Plus). */
	public function geprueft(string $uid, string $notiz): void {
		$this->lizenz->verlange('notfallhandbuch');
		$this->protokoll->vermerken($uid, 'handbuch', null, 'pruefung_handbuch', Eingabe::text($notiz, 'notiz', 2000, false, true));
	}

	public function letztePruefung(): ?int {
		return $this->protokoll->nachweise('pruefung_handbuch', 1)[0]['zeit'] ?? null;
	}

	/**
	 * Inhalt je Typ streng prüfen; null ergibt einen leeren Inhalt.
	 *
	 * @return array<string, mixed>
	 */
	public static function inhalt(string $typ, mixed $d): array {
		$d = $d === null ? [] : Eingabe::objekt($d, 'inhalt');
		if ($typ === 'text') {
			return ['text' => Eingabe::text($d['text'] ?? '', 'inhalt.text', 50000, false, true)];
		}
		if ($typ === 'kontakte') {
			$aus = [];
			/** @var mixed $rohEintrag */
			foreach (Eingabe::liste($d['eintraege'] ?? null, 'inhalt.eintraege', 60) as $rohEintrag) {
				$e = Eingabe::objekt($rohEintrag, 'inhalt.eintraege');
				$zeile = [];
				foreach (self::KONTAKT_FELDER as $f) {
					$zeile[$f] = Eingabe::text($e[$f] ?? '', 'inhalt.eintraege', 500, false, true);
				}
				$aus[] = $zeile;
			}
			return ['eintraege' => $aus];
		}
		$gruppen = [];
		/** @var mixed $rohGruppe */
		foreach (Eingabe::liste($d['gruppen'] ?? null, 'inhalt.gruppen', 30) as $rohGruppe) {
			$g = Eingabe::objekt($rohGruppe, 'inhalt.gruppen');
			$punkte = [];
			/** @var mixed $p */
			foreach (Eingabe::liste($g['punkte'] ?? null, 'inhalt.punkte', 80) as $p) {
				$punkte[] = Eingabe::text($p, 'inhalt.punkte', 1000, false, true);
			}
			$gruppen[] = ['titel' => Eingabe::text($g['titel'] ?? '', 'inhalt.gruppen', 200), 'punkte' => $punkte];
		}
		return ['gruppen' => $gruppen];
	}

	/**
	 * Vorlage aus dem Paket in die Form eines Abschnitts bringen; Unbrauchbares wird übersprungen.
	 *
	 * @return Vorlage|null
	 */
	public static function vorlage(mixed $v): ?array {
		if (!is_array($v)) {
			return null;
		}
		/** @var mixed $id */
		$id = $v['id'] ?? null;
		/** @var mixed $typ */
		$typ = $v['typ'] ?? null;
		/** @var mixed $vorlagenTitel */
		$vorlagenTitel = $v['titel'] ?? null;
		if (!is_string($id) || preg_match('/^[a-z0-9-]{1,64}$/D', $id) !== 1
			|| !is_string($typ) || !in_array($typ, self::TYPEN, true) || !is_string($vorlagenTitel)) {
			return null;
		}
		$t = static fn (mixed $x, int $max): string => is_string($x) ? mb_substr(Eingabe::zeichenEntfernen($x, true), 0, $max) : '';
		if ($typ === 'text') {
			$inhalt = ['text' => $t($v['text'] ?? null, 50000)];
		} elseif ($typ === 'kontakte') {
			/** @var mixed $rohRollen */
			$rohRollen = $v['rollen'] ?? null;
			$rollen = is_array($rohRollen) ? array_slice($rohRollen, 0, 60) : [];
			$inhalt = ['eintraege' => array_values(array_map(static fn (mixed $r): array => ['rolle' => $t($r, 500), 'name' => '', 'vertretung' => '', 'erreichbar' => '', 'alternativ' => ''], $rollen))];
		} else {
			$gruppen = [];
			/** @var mixed $rohGruppen */
			$rohGruppen = $v['gruppen'] ?? null;
			/** @var mixed $g */
			foreach (is_array($rohGruppen) ? array_slice($rohGruppen, 0, 30) : [] as $g) {
				if (is_array($g)) {
					/** @var mixed $rohPunkte */
					$rohPunkte = $g['punkte'] ?? null;
					$punkte = is_array($rohPunkte) ? array_slice($rohPunkte, 0, 80) : [];
					$gruppen[] = ['titel' => $t($g['titel'] ?? null, 200), 'punkte' => array_values(array_map(static fn (mixed $p): string => $t($p, 1000), $punkte))];
				}
			}
			$inhalt = ['gruppen' => $gruppen];
		}
		try {
			// gleiche Prüfung wie bei Eingaben (Steuerzeichen, Längen)
			$inhalt = self::inhalt($typ, $inhalt);
		} catch (Fehler) {
			return null;
		}
		return ['id' => $id, 'typ' => $typ, 'titel' => $t($vorlagenTitel, 200), 'beschreibung' => $t($v['beschreibung'] ?? null, 2000), 'inhalt' => $inhalt];
	}

	/** @return array<string, mixed> */
	private function zeile(int $id): array {
		$z = $this->tabelle->finde('nis2_handbuch', $id);
		if ($z === null) {
			throw Fehler::nichtGefunden();
		}
		return $z;
	}

	/**
	 * @param array<string, mixed> $z
	 * @return Abschnitt
	 */
	private static function aus(array $z): array {
		return [
			'id' => (int)$z['id'],
			'typ' => (string)$z['typ'],
			'titel' => (string)$z['titel'],
			'inhalt' => (object)Eingabe::ausJson($z['inhalt'] ?? null),
			'reihenfolge' => (int)$z['reihenfolge'],
			'vorlage' => Zeile::textOderNull($z, 'vorlage'),
			'geaendert' => (int)$z['geaendert'],
		];
	}
}
