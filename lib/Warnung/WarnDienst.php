<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Warnung;

use OCA\Nis2Cockpit\AppInfo\Application;
use OCA\Nis2Cockpit\Db\Tabelle;
use OCA\Nis2Cockpit\Inhalt\InhaltDienst;
use OCA\Nis2Cockpit\Service\Eingabe;
use OCA\Nis2Cockpit\Service\Fehler;
use OCA\Nis2Cockpit\Service\MassnahmenDienst;
use OCA\Nis2Cockpit\Service\Personen;
use OCA\Nis2Cockpit\Service\Protokoll;
use OCA\Nis2Cockpit\Service\Zeile;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\Exception as DbException;
use OCP\IAppConfig;
use OCP\L10N\IFactory;
use OCP\Notification\IManager;

/**
 * Sicherheitswarnungen für die eigenen Systeme (Plus „warnungen“).
 *
 * Die Softwareliste (Hersteller, Produkt, Version) pflegt die Organisation hier; sie bleibt in dieser Nextcloud und
 * geht nie an Nexthosting – auch nicht in Diagnose oder Statistik (dort höchstens Anzahlen als Bereich). Der Abgleich
 * mit der Warnliste aus dem Inhaltspaket läuft nur hier (Abgleich). Treffer behalten eine Kopie der Angaben und ihren
 * Status, auch wenn die Warnung später aus der Liste fällt.
 *
 * Kostenlos: Softwareliste pflegen, vorhandene Treffer lesen und bearbeiten. Plus: neue Treffer (das Paket gibt es nur
 * mit Plus) und die Hinweise dazu.
 *
 * @psalm-api
 * @psalm-import-type Warnung from WarnPaket
 * @psalm-type Software = array{id: int, hersteller: string, produkt: string, version: string, eintrag_id: int|null, eintrag_name: string|null, verantwortlich: string|null, verantwortlich_name: string|null, offen: int, bekannt: bool|null, geaendert: int}
 * @psalm-type Treffer = array{id: int, software_id: int, software: string, quelle: string, wid: string, titel: string, produkt: string, versionen: string, cves: list<string>, cvss: float|null, schwere: string|null, ausgenutzt: int, datum: string, im_paket: bool, status: string, notiz: string, massnahme_id: int|null, massnahme_titel: string|null, link: string|null, geaendert: int, geaendert_von: string|null}
 */
class WarnDienst {
	public const STATUS = ['offen', 'nicht_betroffen', 'erledigt'];
	public const MAX_SOFTWARE = 500;
	public const MAX_TREFFER = 5000;
	/** Ersatz, wenn kein Paket nutzbar ist (z. B. nach Ende von Plus): Links zu vorhandenen Treffern bleiben */
	public const VERWEISE = [
		'kev' => 'https://www.cisa.gov/known-exploited-vulnerabilities-catalog?search_api_fulltext={id}',
		'euvd' => 'https://euvd.enisa.europa.eu/enisa/{id}',
		'bsi' => 'https://wid.cert-bund.de/portal/wid/securityadvisory?name={id}',
	];
	/** Treffer je Sammeländerung */
	public const MAX_VIELE = 1000;
	private const MARKE = 'warnungen_abgleich';
	/** IDs der Software, deren Name beim letzten Abgleich in keiner Warnung vorkam (JSON) */
	private const UNBEKANNT = 'warnungen_unbekannt';

	/** @var array{warnungen: list<Warnung>, quellen: array<string, mixed>, aliase: array<string, string>, gekuerzt: int}|false|null */
	private array|false|null $paket = null;

	public function __construct(
		private Tabelle $tabelle,
		private InhaltDienst $inhalte,
		private Personen $personen,
		private Protokoll $protokoll,
		private MassnahmenDienst $massnahmen,
		private IAppConfig $config,
		private ITimeFactory $zeit,
		private IFactory $l10n,
		private IManager $hinweise,
	) {
	}

	/**
	 * Geprüftes, nutzbares Paket (nur mit Plus) oder null.
	 *
	 * @return array{warnungen: list<Warnung>, quellen: array<string, mixed>, aliase: array<string, string>, gekuerzt: int}|null
	 */
	public function paket(): ?array {
		if ($this->paket === null) {
			$roh = $this->inhalte->roh('warnungen');
			// streng geprüft hat schon Inhalt\Quelle (jedes Lesen); lesen() prüft jeden Eintrag noch einmal
			$this->paket = $roh !== null ? WarnPaket::lesen($roh) : false;
		}
		return $this->paket === false ? null : $this->paket;
	}

	/**
	 * Stand für die Seite: Zustand des Pakets, Quellen mit Stand und Link, Anzahl der Warnungen.
	 *
	 * @return array{zustand: string, version: int|null, stand: string|null, anzahl: int, gekuerzt: int, quellen: list<array{id: string, name: string, herausgeber: string, lizenz: string, url: string|null, stand: string|null, ok: bool}>}
	 */
	public function paketStand(): array {
		$s = $this->inhalte->stand()['warnungen'] ?? ['zustand' => 'keins', 'version' => null, 'stand' => null];
		$p = $this->paket();
		$quellen = [];
		/** @var array{name: string, herausgeber: string, lizenz: string, url: string|null, stand: string|null, ok: bool} $q */
		foreach ($p['quellen'] ?? [] as $id => $q) {
			$quellen[] = ['id' => $id, 'name' => $q['name'], 'herausgeber' => $q['herausgeber'], 'lizenz' => $q['lizenz'],
				'url' => $q['url'], 'stand' => $q['stand'], 'ok' => $q['ok']];
		}
		return [
			'zustand' => $s['zustand'], 'version' => $s['version'], 'stand' => $s['stand'],
			'anzahl' => $p === null ? 0 : count($p['warnungen']), 'gekuerzt' => $p['gekuerzt'] ?? 0, 'quellen' => $quellen,
		];
	}

	// ---- Softwareliste ----------------------------------------------------------------------------------------------

	/** @return list<Software> */
	public function softwareListe(): array {
		$offen = [];
		foreach ($this->tabelle->jede('nis2_warnung', ['status' => 'offen'], 'id', false, self::MAX_TREFFER, ['software_id']) as $z) {
			$sid = (int)$z['software_id'];
			$offen[$sid] = ($offen[$sid] ?? 0) + 1;
		}
		$namen = $this->eintragNamen();
		$aus = [];
		foreach ($this->tabelle->alle('nis2_software', [], 'hersteller', false, self::MAX_SOFTWARE) as $z) {
			$aus[] = $this->softwareAus($z, $namen, $offen);
		}
		return $aus;
	}

	/**
	 * @param array<array-key, mixed> $d
	 * @return Software
	 */
	public function softwareAnlegen(array $d, string $uid): array {
		if ($this->tabelle->zaehle('nis2_software') >= self::MAX_SOFTWARE) {
			throw Fehler::zustand('zu_viele');
		}
		$jetzt = $this->zeit->getTime();
		$werte = $this->softwareWerte($d);
		$this->nichtDoppelt($werte, null);
		$id = $this->tabelle->einfuegen('nis2_software', $werte + ['erstellt' => $jetzt, 'geaendert' => $jetzt, 'geaendert_von' => $uid]);
		$this->protokoll->vermerken($uid, 'software', $id, 'angelegt', self::softwareText($werte));
		$this->abgleichen();
		return $this->softwareHolen($id);
	}

	/**
	 * @param array<array-key, mixed> $d
	 * @return Software
	 */
	public function softwareAendern(int $id, array $d, string $uid): array {
		$this->softwareZeile($id);
		$werte = $this->softwareWerte($d);
		$this->nichtDoppelt($werte, $id);
		$this->tabelle->aendern('nis2_software', $id, $werte + ['geaendert' => $this->zeit->getTime(), 'geaendert_von' => $uid]);
		$this->protokoll->vermerken($uid, 'software', $id, 'geaendert', self::softwareText($werte));
		$this->abgleichen();
		return $this->softwareHolen($id);
	}

	/**
	 * Dieselbe Angabe für dasselbe System nur einmal, sonst käme jede Warnung doppelt. Für verschiedene Systeme aus dem
	 * Register ist sie erlaubt.
	 *
	 * @param array<string, string|int|null> $werte
	 */
	private function nichtDoppelt(array $werte, ?int $ausser): void {
		$gleich = static fn (array $z): string => Abgleich::norm((string)$z['hersteller']) . '|' . Abgleich::norm((string)($z['produkt'] ?? ''))
			. '|' . Abgleich::norm((string)($z['version'] ?? '')) . '|' . (string)($z['eintrag_id'] ?? '');
		$neu = $gleich($werte);
		foreach ($this->tabelle->jede('nis2_software', [], 'id', false, self::MAX_SOFTWARE, ['id', 'hersteller', 'produkt', 'version', 'eintrag_id']) as $z) {
			if ((int)$z['id'] !== $ausser && $gleich($z) === $neu) {
				throw Fehler::zustand('doppelt');
			}
		}
	}

	public function softwareLoeschen(int $id, string $uid): void {
		$alt = $this->softwareZeile($id);
		$this->tabelle->atomar(function () use ($id): void {
			foreach ($this->tabelle->alle('nis2_warnung', ['software_id' => $id], 'id', false, self::MAX_TREFFER) as $z) {
				$this->hinweisWeg((int)$z['id']);
				$this->tabelle->loeschen('nis2_warnung', (int)$z['id']);
			}
			$this->tabelle->loeschen('nis2_software', $id);
		});
		$this->protokoll->vermerken($uid, 'software', $id, 'geloescht', self::softwareText($alt));
	}

	/** @return Software */
	public function softwareHolen(int $id): array {
		$offen = $this->tabelle->zaehle('nis2_warnung', ['software_id' => $id, 'status' => 'offen']);
		return $this->softwareAus($this->softwareZeile($id), $this->eintragNamen(), [$id => $offen]);
	}

	/** @return array<string, mixed> */
	private function softwareZeile(int $id): array {
		$z = $this->tabelle->finde('nis2_software', $id);
		if ($z === null) {
			throw Fehler::nichtGefunden();
		}
		return $z;
	}

	/**
	 * @param array<array-key, mixed> $d
	 * @return array<string, string|int|null>
	 */
	private function softwareWerte(array $d): array {
		/** @var mixed $eintrag */
		$eintrag = $d['eintrag_id'] ?? null;
		$eintragId = $eintrag === null || $eintrag === '' ? null : Eingabe::zahl($eintrag, 'eintrag_id', 1, PHP_INT_MAX);
		if ($eintragId !== null) {
			$e = $this->tabelle->finde('nis2_eintrag', $eintragId);
			if ($e === null || $e['typ'] !== 'system') {
				throw Fehler::eingabe('eintrag_id');
			}
		}
		$produkt = Eingabe::text($d['produkt'] ?? '', 'produkt', 80);
		$version = Eingabe::text($d['version'] ?? '', 'version', 60);
		return [
			'hersteller' => Eingabe::text($d['hersteller'] ?? null, 'hersteller', 80, true),
			'produkt' => $produkt === '' ? null : $produkt,
			'version' => $version === '' ? null : $version,
			'eintrag_id' => $eintragId,
			'verantwortlich' => $this->personen->pruefen($d['verantwortlich'] ?? null, 'verantwortlich'),
		];
	}

	/**
	 * @param array<string, mixed> $z
	 * @param array<int, string> $namen
	 * @param array<int, int> $offen
	 * @return Software
	 */
	private function softwareAus(array $z, array $namen, array $offen): array {
		$id = (int)$z['id'];
		$eintrag = isset($z['eintrag_id']) && $z['eintrag_id'] !== null ? (int)$z['eintrag_id'] : null;
		$verantwortlich = Zeile::textOderNull($z, 'verantwortlich');
		return [
			'id' => $id,
			'hersteller' => (string)$z['hersteller'],
			'produkt' => (string)($z['produkt'] ?? ''),
			'version' => (string)($z['version'] ?? ''),
			'eintrag_id' => $eintrag,
			'eintrag_name' => $eintrag !== null ? ($namen[$eintrag] ?? null) : null,
			'verantwortlich' => $verantwortlich,
			'verantwortlich_name' => $this->personen->name($verantwortlich),
			'offen' => $offen[$id] ?? 0,
			'bekannt' => $this->bekannt($id),
			'geaendert' => (int)$z['geaendert'],
		];
	}

	/** Kam der Name beim letzten Abgleich in der Warnliste vor? null ohne nutzbares Paket. */
	private function bekannt(int $id): ?bool {
		return $this->paket() === null ? null : !in_array($id, Eingabe::ausJson($this->config->getValueString(Application::APP_ID, self::UNBEKANNT, '[]', lazy: true)), true);
	}

	/** @return array<int, string> Register-Systeme: ID => Name */
	private function eintragNamen(): array {
		$aus = [];
		foreach ($this->tabelle->jede('nis2_eintrag', ['typ' => 'system'], 'id', false, 5000, ['id', 'name']) as $z) {
			$aus[(int)$z['id']] = (string)$z['name'];
		}
		return $aus;
	}

	private static function softwareText(array $z): string {
		return trim(Abgleich::name((string)$z['hersteller'], (string)($z['produkt'] ?? '')) . ' ' . (string)($z['version'] ?? ''));
	}

	// ---- Treffer ----------------------------------------------------------------------------------------------------

	/** @return list<Treffer> */
	public function trefferListe(): array {
		$software = [];
		foreach ($this->tabelle->alle('nis2_software', [], 'id', false, self::MAX_SOFTWARE) as $z) {
			$software[(int)$z['id']] = self::softwareText($z);
		}
		$massnahmen = [];
		foreach ($this->tabelle->jede('nis2_massnahme', [], 'id', false, MassnahmenDienst::MAX, ['id', 'titel']) as $z) {
			$massnahmen[(int)$z['id']] = (string)$z['titel'];
		}
		$verweise = $this->verweise();
		$aus = [];
		foreach ($this->tabelle->jede('nis2_warnung', [], 'id', true, self::MAX_TREFFER) as $z) {
			$aus[] = $this->trefferAus($z, $software, $massnahmen, $verweise);
		}
		return $aus;
	}

	/** @return Treffer */
	public function trefferHolen(int $id): array {
		$z = $this->trefferZeile($id);
		$s = $this->tabelle->finde('nis2_software', (int)$z['software_id']);
		$mid = isset($z['massnahme_id']) && $z['massnahme_id'] !== null ? (int)$z['massnahme_id'] : null;
		$m = $mid !== null ? $this->tabelle->finde('nis2_massnahme', $mid) : null;
		return $this->trefferAus($z, $s !== null ? [(int)$s['id'] => self::softwareText($s)] : [], $m !== null ? [(int)$m['id'] => (string)$m['titel']] : [], $this->verweise());
	}

	/**
	 * Status, Notiz und verknüpfte Maßnahme ändern (kostenlos: vorhandene Daten bleiben bearbeitbar).
	 *
	 * @param array<array-key, mixed> $d
	 * @return Treffer
	 */
	public function trefferAendern(int $id, array $d, string $uid): array {
		$alt = $this->trefferZeile($id);
		$werte = [];
		if (array_key_exists('status', $d)) {
			$werte['status'] = Eingabe::wahl($d['status'], 'status', self::STATUS);
		}
		if (array_key_exists('notiz', $d)) {
			$werte['notiz'] = Eingabe::text($d['notiz'], 'notiz', 2000, false, true);
		}
		if (array_key_exists('massnahme_id', $d)) {
			/** @var mixed $m */
			$m = $d['massnahme_id'];
			$mid = $m === null || $m === '' ? null : Eingabe::zahl($m, 'massnahme_id', 1, PHP_INT_MAX);
			if ($mid !== null && $this->tabelle->finde('nis2_massnahme', $mid) === null) {
				throw Fehler::eingabe('massnahme_id');
			}
			$werte['massnahme_id'] = $mid;
		}
		$this->tabelle->aendern('nis2_warnung', $id, $werte + ['geaendert' => $this->zeit->getTime(), 'geaendert_von' => $uid]);
		if (isset($werte['status']) && $werte['status'] !== $alt['status']) {
			$this->protokoll->vermerken($uid, 'warnung', $id, 'status', $werte['status']);
			if ($werte['status'] !== 'offen') {
				$this->hinweisWeg($id);
			}
		} elseif ($werte !== []) {
			$this->protokoll->vermerken($uid, 'warnung', $id, 'geaendert');
		}
		return $this->trefferHolen($id);
	}

	/**
	 * Mehrere Treffer auf einmal einstufen, zum Beispiel alle älteren Warnungen eines Systems auf aktuellem Stand. Eine
	 * Notiz wird an vorhandene angehängt. Im Protokoll steht ein Eintrag mit allen Nummern.
	 *
	 * @param array<array-key, mixed> $d ids, status, notiz
	 * @return int Zahl der geänderten Treffer
	 */
	public function trefferViele(array $d, string $uid): int {
		$status = Eingabe::wahl($d['status'] ?? null, 'status', self::STATUS);
		$notiz = Eingabe::text($d['notiz'] ?? '', 'notiz', 500, false, true);
		$ids = [];
		/** @var mixed $i */
		foreach (Eingabe::liste($d['ids'] ?? null, 'ids', self::MAX_VIELE) as $i) {
			$ids[Eingabe::zahl($i, 'ids', 1, PHP_INT_MAX)] = true;
		}
		$jetzt = $this->zeit->getTime();
		/** @var list<int> $geaendert */
		$geaendert = $this->tabelle->atomar(function () use ($ids, $status, $notiz, $jetzt, $uid): array {
			$aus = [];
			foreach (array_keys($ids) as $id) {
				$z = $this->tabelle->finde('nis2_warnung', $id);
				if ($z === null) {
					continue;
				}
				$alt = (string)($z['notiz'] ?? '');
				$neu = $notiz === '' ? $alt : mb_substr(trim($alt . "\n" . $notiz), 0, 2000);
				if ($z['status'] === $status && $neu === $alt) {
					continue;
				}
				$this->tabelle->aendern('nis2_warnung', $id, ['status' => $status, 'notiz' => $neu, 'geaendert' => $jetzt, 'geaendert_von' => $uid]);
				$aus[] = $id;
			}
			return $aus;
		});
		if ($geaendert !== []) {
			$this->protokoll->vermerken($uid, 'warnung', null, 'status', $status . ': ' . implode(', ', $geaendert));
			if ($status !== 'offen') {
				foreach ($geaendert as $id) {
					$this->hinweisWeg($id);
				}
			}
		}
		return count($geaendert);
	}

	/**
	 * Aus einem Treffer eine Maßnahme anlegen (Bereich „Sicherheit bei Erwerb, Entwicklung und Wartung“) und verknüpfen.
	 *
	 * @return Treffer
	 */
	public function massnahmeAnlegen(int $id, string $uid): array {
		$z = $this->trefferZeile($id);
		if ($z['massnahme_id'] !== null && $this->tabelle->finde('nis2_massnahme', (int)$z['massnahme_id']) !== null) {
			throw Fehler::zustand('schon_verknuepft');
		}
		$s = $this->tabelle->finde('nis2_software', (int)$z['software_id']);
		$l = $this->l10n->get(Application::APP_ID);
		$system = $s !== null ? self::softwareText($s) : (string)($z['produkt'] ?? '');
		$titel = mb_substr($l->t('Close vulnerability: %1$s (%2$s)', [$system, (string)$z['wid']]), 0, 200);
		$link = WarnPaket::link($this->verweise()[(string)$z['quelle']] ?? null, (string)$z['wid']);
		$cves = self::cvesAus($z['cves'] ?? null);
		$beschreibung = (string)$z['titel'] . "\n"
			. ($cves !== [] ? "\n" . implode(', ', $cves) : '')
			. ($link !== null ? "\n" . $link : '');
		$m = $this->massnahmen->anlegen([
			'titel' => $titel, 'beschreibung' => trim($beschreibung), 'bereich' => 'b5', 'status' => 'offen',
			'verantwortlich' => $s !== null ? Zeile::textOderNull($s, 'verantwortlich') : null,
		], $uid);
		$this->tabelle->aendern('nis2_warnung', $id, ['massnahme_id' => $m['id'], 'geaendert' => $this->zeit->getTime(), 'geaendert_von' => $uid]);
		$this->protokoll->vermerken($uid, 'warnung', $id, 'massnahme', (string)$m['id']);
		return $this->trefferHolen($id);
	}

	/** @return array<string, mixed> */
	private function trefferZeile(int $id): array {
		$z = $this->tabelle->finde('nis2_warnung', $id);
		if ($z === null) {
			throw Fehler::nichtGefunden();
		}
		return $z;
	}

	/** @return array<string, string> Quelle => Linkmuster (aus dem Paket, sonst eingebaut) */
	private function verweise(): array {
		$v = self::VERWEISE;
		/** @var array{verweis: string|null} $q */
		foreach ($this->paket()['quellen'] ?? [] as $id => $q) {
			if ($q['verweis'] !== null) {
				$v[$id] = $q['verweis'];
			}
		}
		return $v;
	}

	/** @return list<string> */
	private static function cvesAus(mixed $json): array {
		$aus = [];
		/** @var mixed $c */
		foreach (Eingabe::ausJson($json) as $c) {
			if (is_string($c) && preg_match('/^CVE-\d{4}-\d{4,9}$/D', $c) === 1) {
				$aus[] = $c;
			}
		}
		return $aus;
	}

	/**
	 * @param array<string, mixed> $z
	 * @param array<int, string> $software
	 * @param array<int, string> $massnahmen
	 * @param array<string, string> $verweise
	 * @return Treffer
	 */
	private function trefferAus(array $z, array $software, array $massnahmen, array $verweise): array {
		$mid = isset($z['massnahme_id']) && $z['massnahme_id'] !== null ? (int)$z['massnahme_id'] : null;
		$quelle = (string)$z['quelle'];
		return [
			'id' => (int)$z['id'],
			'software_id' => (int)$z['software_id'],
			'software' => $software[(int)$z['software_id']] ?? '',
			'quelle' => $quelle,
			'wid' => (string)$z['wid'],
			'titel' => (string)$z['titel'],
			'produkt' => (string)($z['produkt'] ?? ''),
			'versionen' => (string)($z['versionen'] ?? ''),
			'cves' => self::cvesAus($z['cves'] ?? null),
			'cvss' => isset($z['cvss']) && $z['cvss'] !== null ? ((int)$z['cvss']) / 10 : null,
			'schwere' => Zeile::textOderNull($z, 'schwere'),
			'ausgenutzt' => (int)$z['ausgenutzt'],
			'datum' => (string)$z['datum'],
			'im_paket' => (int)$z['im_paket'] === 1,
			'status' => (string)$z['status'],
			'notiz' => (string)($z['notiz'] ?? ''),
			'massnahme_id' => $mid !== null && isset($massnahmen[$mid]) ? $mid : null,
			'massnahme_titel' => $mid !== null ? ($massnahmen[$mid] ?? null) : null,
			'link' => WarnPaket::link($verweise[$quelle] ?? null, (string)$z['wid']),
			'geaendert' => (int)$z['geaendert'],
			'geaendert_von' => $this->personen->name(Zeile::textOderNull($z, 'geaendert_von')),
		];
	}

	// ---- Abgleich -----------------------------------------------------------------------------------------------------

	/** Hat sich seit dem letzten Abgleich das Paket oder die Softwareliste geändert? */
	public function abgleichNoetig(): bool {
		return $this->paket() !== null && $this->config->getValueString(Application::APP_ID, self::MARKE, '', lazy: true) !== $this->marke();
	}

	private function marke(): string {
		$teile = [(string)($this->inhalte->stand()['warnungen']['version'] ?? 0)];
		foreach ($this->tabelle->jede('nis2_software', [], 'id', false, self::MAX_SOFTWARE, ['id', 'geaendert']) as $z) {
			$teile[] = (string)$z['id'] . ':' . (string)$z['geaendert'];
		}
		return hash('sha256', implode(',', $teile));
	}

	/**
	 * Softwareliste gegen die Warnliste abgleichen (nur mit nutzbarem Paket, also mit Plus). Neue Treffer kommen als
	 * „offen“ dazu, vorhandene bekommen die aktuellen Angaben. Fällt eine Warnung aus der Liste, bleibt der Treffer
	 * (im_paket = 0). Passt eine Warnung wegen einer geänderten Angabe nicht mehr, verschwindet ein unbearbeiteter
	 * Treffer; bearbeitete (Status, Notiz, Maßnahme) bleiben.
	 *
	 * @return array{neu: int, gesamt: int}|null null = kein nutzbares Paket
	 */
	public function abgleichen(): ?array {
		$p = $this->paket();
		if ($p === null) {
			return null;
		}
		$marke = $this->marke();
		$warnungen = $p['warnungen'];
		$index = self::index($warnungen);
		$jetzt = $this->zeit->getTime();
		$software = $this->tabelle->alle('nis2_software', [], 'id', false, self::MAX_SOFTWARE);
		$treffer = [];
		$unbekannt = [];
		foreach ($software as $s) {
			$h = (string)$s['hersteller'];
			$pr = (string)($s['produkt'] ?? '');
			$v = (string)($s['version'] ?? '');
			$bekannt = false;
			foreach (self::kandidaten($index, $h, $pr, $p['aliase']) as $i) {
				$w = $warnungen[$i];
				$qp = Abgleich::treffer($h, $pr, $v, $w, $p['aliase']);
				if ($qp !== null) {
					$treffer[(int)$s['id'] . "\n" . $w['schluessel']] = [$w, $qp];
				}
				$bekannt = $bekannt || $qp !== null || Abgleich::treffer($h, $pr, '', $w, $p['aliase']) !== null;
			}
			if (!$bekannt) {
				$unbekannt[] = (int)$s['id'];
			}
		}
		$imPaket = [];
		foreach ($warnungen as $w) {
			$imPaket[$w['schluessel']] = true;
		}
		$neu = 0;
		$gesamt = 0;
		$abgleich = function () use ($treffer, $imPaket, $jetzt, &$neu, &$gesamt): void {
			$vorhanden = [];
			foreach ($this->tabelle->alle('nis2_warnung', [], 'id', false, self::MAX_TREFFER) as $z) {
				$k = (string)$z['software_id'] . "\n" . (string)$z['schluessel'];
				$vorhanden[$k] = true;
				if (isset($treffer[$k])) {
					$werte = self::snapshot($treffer[$k][0], $treffer[$k][1]) + ['im_paket' => 1];
					if (self::geaendert($z, $werte)) {
						$this->tabelle->aendern('nis2_warnung', (int)$z['id'], $werte);
					}
				} elseif (isset($imPaket[(string)$z['schluessel']])) {
					// Warnung noch da, passt aber nicht mehr (Angaben geändert): unbearbeitete Treffer entfernen
					if ($z['status'] === 'offen' && trim((string)($z['notiz'] ?? '')) === '' && $z['massnahme_id'] === null) {
						$this->hinweisWeg((int)$z['id']);
						$this->tabelle->loeschen('nis2_warnung', (int)$z['id']);
					}
				} elseif ((int)$z['im_paket'] !== 0) {
					$this->tabelle->aendern('nis2_warnung', (int)$z['id'], ['im_paket' => 0]);
				}
			}
			$gesamt = count($vorhanden);
			foreach ($treffer as $k => [$w, $qp]) {
				if (isset($vorhanden[$k]) || $gesamt >= self::MAX_TREFFER) {
					continue;
				}
				$sid = (int)explode("\n", $k, 2)[0];
				$this->tabelle->einfuegen('nis2_warnung', self::snapshot($w, $qp) + [
					'software_id' => $sid, 'schluessel' => $w['schluessel'], 'quelle' => $w['quelle'], 'wid' => $w['id'],
					'im_paket' => 1, 'status' => 'offen', 'gemeldet' => 0, 'erstellt' => $jetzt, 'geaendert' => $jetzt,
				]);
				$neu++;
				$gesamt++;
			}
		};
		try {
			$this->tabelle->atomar($abgleich);
		} catch (DbException $e) {
			// Job und offene Seite gleichzeitig: Der andere Lauf hat dieselben Treffer schon angelegt (eindeutiger Schlüssel)
			if ($e->getReason() !== DbException::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw $e;
			}
			return ['neu' => 0, 'gesamt' => $this->tabelle->zaehle('nis2_warnung')];
		}
		$this->config->setValueString(Application::APP_ID, self::MARKE, $marke, lazy: true);
		$this->config->setValueString(Application::APP_ID, self::UNBEKANNT, Eingabe::json($unbekannt), lazy: true);
		return ['neu' => $neu, 'gesamt' => $gesamt];
	}

	/**
	 * @param Warnung $w
	 * @param array{0: string, 1: string, 2: string} $qp
	 * @return array<string, string|int|null>
	 */
	private static function snapshot(array $w, array $qp): array {
		return [
			'titel' => mb_substr($w['titel'], 0, 255),
			'produkt' => mb_substr(Abgleich::name($qp[0], $qp[1]), 0, 255),
			'versionen' => $qp[2] === '' ? null : mb_substr($qp[2], 0, 255),
			'cves' => Eingabe::json($w['cves']),
			'cvss' => $w['cvss'] === null ? null : (int)round($w['cvss'] * 10),
			'schwere' => $w['schwere'],
			'ausgenutzt' => $w['ausgenutzt'],
			'datum' => $w['datum'],
		];
	}

	/**
	 * @param array<string, mixed> $z
	 * @param array<string, string|int|null> $werte
	 */
	private static function geaendert(array $z, array $werte): bool {
		foreach ($werte as $k => $v) {
			/** @var mixed $alt */
			$alt = $z[$k] ?? null;
			if ($alt === null ? $v !== null : (string)$alt !== (string)$v) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Vorauswahl: Warnungen je normalisiertem Hersteller, bei allgemeinen Herstellern („Open Source“) je Produktwort.
	 *
	 * @param list<Warnung> $warnungen
	 * @return array{hersteller: array<string, list<int>>, woerter: array<string, list<int>>}
	 */
	private static function index(array $warnungen): array {
		$h = [];
		$w = [];
		foreach ($warnungen as $i => $x) {
			foreach ($x['produkte'] as $p) {
				if (Abgleich::allgemein($p[0])) {
					foreach (explode(' ', Abgleich::norm($p[1])) as $wort) {
						if ($wort !== '') {
							$w[$wort][] = $i;
						}
					}
				} else {
					$h[Abgleich::hersteller($p[0])][] = $i;
				}
			}
		}
		return ['hersteller' => $h, 'woerter' => $w];
	}

	/**
	 * @param array{hersteller: array<string, list<int>>, woerter: array<string, list<int>>} $index
	 * @param array<string, string> $aliase
	 * @return list<int>
	 */
	private static function kandidaten(array $index, string $h, string $p, array $aliase): array {
		$herstellerListe = [$h];
		$ziel = Abgleich::aliasZiel($h, $p, $aliase);
		if ($ziel !== null) {
			$herstellerListe[] = explode(' ', $ziel)[0];
		}
		$aus = [];
		foreach ($index['hersteller'] as $qh => $liste) {
			if ($qh === '') {
				continue;
			}
			$passt = Abgleich::herstellerImProdukt($p, $qh);
			foreach ($herstellerListe as $eh) {
				$passt = $passt || Abgleich::herstellerPasst($eh, $qh);
			}
			if ($passt) {
				foreach ($liste as $i) {
					$aus[$i] = true;
				}
			}
		}
		foreach (explode(' ', Abgleich::norm($h . ' ' . $p)) as $wort) {
			foreach ($index['woerter'][$wort] ?? [] as $i) {
				$aus[$i] = true;
			}
		}
		return array_keys($aus);
	}

	// ---- Hinweise ---------------------------------------------------------------------------------------------------

	/**
	 * Treffer, für die noch ein Hinweis aussteht: offen, in der aktuellen Liste, aktiv ausgenutzt oder kritisch/hoch,
	 * noch nie gemeldet. Je Warnung und System gibt es höchstens einen Hinweis.
	 *
	 * @return list<array{id: int, software_id: int, schluessel: string, titel: string, schwere: string|null, ausgenutzt: int, cves: list<string>, verantwortlich: string|null, software: string}>
	 */
	public function ausstehend(): array {
		$software = [];
		foreach ($this->tabelle->alle('nis2_software', [], 'id', false, self::MAX_SOFTWARE) as $s) {
			$software[(int)$s['id']] = $s;
		}
		$aus = [];
		foreach ($this->tabelle->jede('nis2_warnung', ['status' => 'offen', 'gemeldet' => 0, 'im_paket' => 1], 'id', false, self::MAX_TREFFER) as $z) {
			if ((int)$z['ausgenutzt'] === 0 && !in_array($z['schwere'], ['kritisch', 'hoch'], true)) {
				continue;
			}
			$s = $software[(int)$z['software_id']] ?? null;
			if ($s === null) {
				continue;
			}
			$aus[] = [
				'id' => (int)$z['id'], 'software_id' => (int)$z['software_id'], 'schluessel' => (string)$z['schluessel'],
				'titel' => (string)$z['titel'], 'schwere' => Zeile::textOderNull($z, 'schwere'), 'ausgenutzt' => (int)$z['ausgenutzt'],
				'cves' => self::cvesAus($z['cves'] ?? null), 'verantwortlich' => Zeile::textOderNull($s, 'verantwortlich'),
				'software' => self::softwareText($s),
			];
		}
		return $aus;
	}

	/**
	 * CVEs, die für ein System schon gemeldet wurden (kein zweiter Hinweis, wenn eine andere Quelle dieselbe Lücke nennt).
	 *
	 * @return array<int, array<string, true>>
	 */
	public function gemeldeteCves(): array {
		$aus = [];
		foreach ($this->tabelle->jede('nis2_warnung', [], 'id', false, self::MAX_TREFFER, ['software_id', 'cves', 'gemeldet']) as $z) {
			if ((int)$z['gemeldet'] > 0) {
				foreach (self::cvesAus($z['cves'] ?? null) as $c) {
					$aus[(int)$z['software_id']][$c] = true;
				}
			}
		}
		return $aus;
	}

	public function gemeldetSetzen(int $id, int $jetzt): void {
		$this->tabelle->aendern('nis2_warnung', $id, ['gemeldet' => $jetzt]);
	}

	private function hinweisWeg(int $id): void {
		$this->hinweise->markProcessed($this->hinweise->createNotification()->setApp(Application::APP_ID)->setObject('warnung', (string)$id));
	}

	// ---- Vorschläge -------------------------------------------------------------------------------------------------

	/**
	 * Vorschläge für Hersteller (ohne Angabe) bzw. Produkte eines Herstellers aus der Warnliste, häufigste zuerst.
	 *
	 * @return list<string>
	 */
	public function vorschlaege(?string $hersteller): array {
		$p = $this->paket();
		if ($p === null) {
			return [];
		}
		$zahl = [];
		$name = [];
		foreach ($p['warnungen'] as $w) {
			foreach ($w['produkte'] as $qp) {
				if ($hersteller === null) {
					if (Abgleich::allgemein($qp[0])) {
						continue;
					}
					$k = Abgleich::hersteller($qp[0]);
					$wert = $qp[0];
				} else {
					if ($qp[1] === '' || !(Abgleich::allgemein($qp[0]) ? false : Abgleich::herstellerPasst($hersteller, $qp[0]))) {
						continue;
					}
					// „Microsoft SQL Server 2022“ und „SQL Server 2022“ nur einmal anbieten
					$wert = preg_replace('/^' . preg_quote($qp[0], '/') . '\s+(?=\S)/iu', '', $qp[1]) ?? $qp[1];
					$k = Abgleich::norm($wert);
				}
				if ($k === '') {
					continue;
				}
				$zahl[$k] = ($zahl[$k] ?? 0) + 1;
				$name[$k] ??= $wert;
			}
		}
		arsort($zahl);
		return array_map(static fn (string $k): string => $name[$k], array_slice(array_keys($zahl), 0, $hersteller === null ? 3000 : 300));
	}
}
