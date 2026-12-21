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
use OCP\IL10N;
use OCP\L10N\IFactory;

/**
 * Maßnahmen (kostenlos), gegliedert nach den zehn Bereichen von Art. 21 Abs. 2 NIS2-Richtlinie (b1 … b10).
 * Plus „katalog“: Maßnahmen aus dem gepflegten Katalog übernehmen (Kopie; danach frei änderbar).
 *
 * @psalm-api
 * @psalm-type Massnahme = array{id: int, titel: string, beschreibung: string, bereich: string, status: string, verantwortlich: string|null, verantwortlich_name: string|null, faellig: string|null, nachweis: string, katalog_id: string|null, katalog_version: int|null, geaendert: int, geaendert_von: string|null}
 * @psalm-type KatalogEintrag = array{id: string, bereich: string, titel: string, beschreibung: string, nachweis: string, norm: string}
 * @psalm-type KatalogZeile = array{id: string, bereich: string, titel: string, beschreibung: string, nachweis: string, norm: string, uebernommen: bool}
 */
class MassnahmenDienst {
	public const BEREICHE = ['b1', 'b2', 'b3', 'b4', 'b5', 'b6', 'b7', 'b8', 'b9', 'b10'];
	public const STATUS = ['offen', 'in_arbeit', 'umgesetzt', 'nicht_anwendbar'];
	public const MAX = 2000;

	public function __construct(
		private Tabelle $tabelle,
		private Personen $personen,
		private Protokoll $protokoll,
		private InhaltDienst $inhalte,
		private Lizenz $lizenz,
		private IFactory $l10n,
		private ITimeFactory $zeit,
	) {
	}

	/** @return array<string, string> Bereich => Bezeichnung */
	public function bereiche(?IL10N $l = null): array {
		$l ??= $this->l10n->get(Application::APP_ID);
		return [
			'b1' => $l->t('Risk analysis and security policies'),
			'b2' => $l->t('Handling of security incidents'),
			'b3' => $l->t('Business continuity, backups and crisis management'),
			'b4' => $l->t('Supply chain security'),
			'b5' => $l->t('Security in acquisition, development and maintenance'),
			'b6' => $l->t('Assessing the effectiveness of measures'),
			'b7' => $l->t('Cyber hygiene and training'),
			'b8' => $l->t('Cryptography and encryption'),
			'b9' => $l->t('Human resources security, access control and asset management'),
			'b10' => $l->t('Multi-factor authentication and secure communication'),
		];
	}

	/** @return list<Massnahme> */
	public function liste(): array {
		return array_map($this->aus(...), $this->tabelle->alle('nis2_massnahme', [], 'id'));
	}

	/**
	 * Kennzahlen fürs Lagebild und den Fristen-Job, Zeile für Zeile und nur mit den nötigen Spalten (ohne Texte).
	 * „ueberfaellig“ enthält höchstens $grenze Einträge, „ueberfaellig_anzahl“ zählt alle.
	 *
	 * @return array{gesamt: int, status: array<string, int>, bereiche: array<string, array<string, int>>, ueberfaellig: list<array{id: int, titel: string, faellig: string, verantwortlich_name: string|null}>, ueberfaellig_anzahl: int}
	 */
	public function kennzahlen(string $heute, int $grenze = 50): array {
		/** @var array<string, int> $status */
		$status = array_fill_keys(self::STATUS, 0);
		/** @var array<string, array<string, int>> $bereiche */
		$bereiche = [];
		$ueberfaellig = [];
		$anzahl = 0;
		$gesamt = 0;
		foreach ($this->tabelle->jede('nis2_massnahme', [], 'id', false, self::MAX, ['id', 'titel', 'bereich', 'status', 'faellig', 'verantwortlich']) as $z) {
			$gesamt++;
			$s = (string)$z['status'];
			$b = (string)$z['bereich'];
			$status[$s] = ($status[$s] ?? 0) + 1;
			$bereiche[$b] ??= array_fill_keys(self::STATUS, 0);
			$bereiche[$b][$s] = ($bereiche[$b][$s] ?? 0) + 1;
			$faellig = Zeile::textOderNull($z, 'faellig');
			if ($faellig !== null && $faellig < $heute && in_array($s, ['offen', 'in_arbeit'], true)) {
				$anzahl++;
				if (count($ueberfaellig) < $grenze) {
					$ueberfaellig[] = ['id' => (int)$z['id'], 'titel' => (string)$z['titel'], 'faellig' => $faellig, 'verantwortlich_name' => $this->personen->name(Zeile::textOderNull($z, 'verantwortlich'))];
				}
			}
		}
		return ['gesamt' => $gesamt, 'status' => $status, 'bereiche' => $bereiche, 'ueberfaellig' => $ueberfaellig, 'ueberfaellig_anzahl' => $anzahl];
	}

	/**
	 * @param array<array-key, mixed> $d
	 * @return Massnahme
	 */
	public function anlegen(array $d, string $uid): array {
		$this->platz(1);
		$jetzt = $this->zeit->getTime();
		$id = $this->tabelle->einfuegen('nis2_massnahme', $this->werte($d) + ['erstellt' => $jetzt, 'geaendert' => $jetzt, 'geaendert_von' => $uid]);
		$this->protokoll->vermerken($uid, 'massnahme', $id, 'angelegt');
		return $this->holen($id);
	}

	/**
	 * @param array<array-key, mixed> $d
	 * @return Massnahme
	 */
	public function aendern(int $id, array $d, string $uid): array {
		$alt = $this->zeile($id);
		$neu = $this->werte($d);
		$this->tabelle->aendern('nis2_massnahme', $id, $neu + ['geaendert' => $this->zeit->getTime(), 'geaendert_von' => $uid]);
		$notiz = $alt['status'] !== $neu['status'] ? (string)$alt['status'] . ' → ' . $neu['status'] : null;
		$this->protokoll->vermerken($uid, 'massnahme', $id, $notiz === null ? 'geaendert' : 'status', $notiz);
		return $this->holen($id);
	}

	public function loeschen(int $id, string $uid): void {
		$alt = $this->zeile($id);
		$this->tabelle->loeschen('nis2_massnahme', $id);
		$this->protokoll->vermerken($uid, 'massnahme', $id, 'geloescht', (string)$alt['titel']);
	}

	/** @return Massnahme */
	public function holen(int $id): array {
		return $this->aus($this->zeile($id));
	}

	/**
	 * Gepflegter Katalog (Plus „katalog“) in der Sprache der Person, mit Kennzeichen „übernommen“.
	 *
	 * @return array{hinweis: string, version: int|null, stand: string|null, massnahmen: list<KatalogZeile>}
	 */
	public function katalog(): array {
		$this->lizenz->verlange('katalog');
		$l = $this->l10n->get(Application::APP_ID);
		$p = $this->inhalte->paket('massnahmen');
		$k = $this->inhalte->inSprache('massnahmen', $l->getLanguageCode()) ?? [];
		$uebernommen = [];
		foreach ($this->tabelle->alle('nis2_massnahme') as $z) {
			$katalogId = Zeile::textOderNull($z, 'katalog_id');
			if ($katalogId !== null) {
				$uebernommen[$katalogId] = true;
			}
		}
		$liste = [];
		/** @var mixed $roheMassnahmen */
		$roheMassnahmen = $k['massnahmen'] ?? null;
		/** @var mixed $m */
		foreach (is_array($roheMassnahmen) ? $roheMassnahmen : [] as $m) {
			$n = self::katalogEintrag($m);
			if ($n !== null) {
				$n['uebernommen'] = isset($uebernommen[$n['id']]);
				$liste[] = $n;
			}
		}
		/** @var mixed $hinweis */
		$hinweis = $k['hinweis'] ?? null;
		return [
			'hinweis' => is_string($hinweis) ? mb_substr(Eingabe::zeichenEntfernen($hinweis, true), 0, 3000) : '',
			'version' => $p['version'] ?? null,
			'stand' => $p['stand'] ?? null,
			'massnahmen' => $liste,
		];
	}

	/**
	 * Übernimmt Katalogeinträge als eigene Maßnahmen (Status „offen“). Schon übernommene werden übersprungen.
	 *
	 * @param list<mixed> $ids
	 * @return int Anzahl neu angelegter Maßnahmen
	 */
	public function uebernehmen(array $ids, string $uid): int {
		$katalog = $this->katalog();
		$wahl = [];
		/** @var mixed $i */
		foreach (Eingabe::liste($ids, 'ids', 500) as $i) {
			$wahl[Eingabe::text($i, 'ids', 64, true)] = true;
		}
		$neu = array_values(array_filter($katalog['massnahmen'], static fn (array $m): bool => isset($wahl[$m['id']]) && !$m['uebernommen']));
		$this->platz(count($neu));
		$jetzt = $this->zeit->getTime();
		return (int)$this->tabelle->atomar(function () use ($neu, $katalog, $uid, $jetzt): int {
			foreach ($neu as $m) {
				$beschreibung = $m['beschreibung'] . ($m['norm'] !== '' ? "\n\n" . $m['norm'] : '');
				$id = $this->tabelle->einfuegen('nis2_massnahme', [
					'titel' => mb_substr($m['titel'], 0, 200),
					'beschreibung' => mb_substr($beschreibung, 0, 10000),
					'bereich' => $m['bereich'],
					'status' => 'offen',
					'verantwortlich' => null,
					'faellig' => null,
					'nachweis' => mb_substr($m['nachweis'], 0, 10000),
					'katalog_id' => $m['id'],
					'katalog_version' => $katalog['version'],
					'erstellt' => $jetzt,
					'geaendert' => $jetzt,
					'geaendert_von' => $uid,
				]);
				$this->protokoll->vermerken($uid, 'massnahme', $id, 'uebernommen', $m['id']);
			}
			return count($neu);
		});
	}

	/** @return KatalogEintrag|null */
	public static function katalogEintrag(mixed $m): ?array {
		if (!is_array($m)) {
			return null;
		}
		/** @var mixed $id */
		$id = $m['id'] ?? null;
		if (!is_string($id) || preg_match('/^[a-z0-9-]{1,64}$/D', $id) !== 1
			|| !in_array($m['bereich'] ?? null, self::BEREICHE, true) || !is_string($m['titel'] ?? null)) {
			return null;
		}
		// nachsichtiges Lesen (zweite Schicht); Pakete prüft Quelle vorher streng
		$t = static fn (mixed $v, int $max): string => is_string($v) ? mb_substr(Eingabe::zeichenEntfernen($v, true), 0, $max) : '';
		return [
			'id' => $id,
			'bereich' => (string)$m['bereich'],
			'titel' => $t($m['titel'], 200),
			'beschreibung' => $t($m['beschreibung'] ?? null, 5000),
			'nachweis' => $t($m['nachweis'] ?? null, 2000),
			'norm' => $t($m['norm'] ?? null, 300),
		];
	}

	private function platz(int $neu): void {
		if ($this->tabelle->zaehle('nis2_massnahme') + $neu > self::MAX) {
			throw Fehler::zustand('zu_viele');
		}
	}

	/** @return array<string, mixed> */
	private function zeile(int $id): array {
		$z = $this->tabelle->finde('nis2_massnahme', $id);
		if ($z === null) {
			throw Fehler::nichtGefunden();
		}
		return $z;
	}

	/**
	 * @param array<array-key, mixed> $d
	 * @return array{titel: string, beschreibung: string, bereich: string, status: string, verantwortlich: ?string, faellig: ?string, nachweis: string}
	 */
	private function werte(array $d): array {
		return [
			'titel' => Eingabe::text($d['titel'] ?? null, 'titel', 200, true),
			'beschreibung' => Eingabe::text($d['beschreibung'] ?? '', 'beschreibung', 10000, false, true),
			'bereich' => Eingabe::wahl($d['bereich'] ?? null, 'bereich', self::BEREICHE),
			'status' => Eingabe::wahl($d['status'] ?? 'offen', 'status', self::STATUS),
			'verantwortlich' => $this->personen->pruefen($d['verantwortlich'] ?? null, 'verantwortlich'),
			'faellig' => Eingabe::datum($d['faellig'] ?? null, 'faellig'),
			'nachweis' => Eingabe::text($d['nachweis'] ?? '', 'nachweis', 10000, false, true),
		];
	}

	/**
	 * @param array<string, mixed> $z
	 * @return Massnahme
	 */
	private function aus(array $z): array {
		$verantwortlich = Zeile::textOderNull($z, 'verantwortlich');
		return [
			'id' => (int)$z['id'],
			'titel' => (string)$z['titel'],
			'beschreibung' => (string)($z['beschreibung'] ?? ''),
			'bereich' => (string)$z['bereich'],
			'status' => (string)$z['status'],
			'verantwortlich' => $verantwortlich,
			'verantwortlich_name' => $this->personen->name($verantwortlich),
			'faellig' => Zeile::textOderNull($z, 'faellig'),
			'nachweis' => (string)($z['nachweis'] ?? ''),
			'katalog_id' => Zeile::textOderNull($z, 'katalog_id'),
			'katalog_version' => isset($z['katalog_version']) ? (int)$z['katalog_version'] : null,
			'geaendert' => (int)$z['geaendert'],
			'geaendert_von' => $this->personen->name(Zeile::textOderNull($z, 'geaendert_von')),
		];
	}
}
