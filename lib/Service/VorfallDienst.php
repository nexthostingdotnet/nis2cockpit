<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Service;

use OCA\Nis2Cockpit\AppInfo\Application;
use OCA\Nis2Cockpit\Db\Tabelle;
use OCA\Nis2Cockpit\Lizenz\Lizenz;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Notification\IManager;

/**
 * Vorfälle mit Uhr. Art „nis2“ (kostenlos) oder „datenpanne“ (Plus „datenpanne“ zum Anlegen; vorhandene bleiben ohne
 * Plus bearbeitbar, weil Fristen laufen). Beim Anlegen wird eine Kopie des Profils gespeichert.
 *
 * Schrittstand (JSON „schritte“): Schritt-ID => {erledigt: int|null, referenz: string, notiz: string, werte: {Feld => Text}}.
 * Die Meldung selbst läuft über den Meldeweg der Behörde; die App hilft nur beim Vorbereiten und Festhalten.
 *
 * Nachweis: Jede Änderung am Stand eines Schritts steht im Protokoll – erledigt/offen und jede Änderung des Zeitpunkts
 * mit altem und neuem Wert (nachträglich eingetragene Zeitpunkte als „nachgetragen“ gekennzeichnet), bei Aktenzeichen,
 * Notiz und Werten nur, welches Feld geändert wurde. Der Zeitpunkt „erledigt“ liegt nie in der Zukunft und nie vor der
 * Kenntnis.
 *
 * Grenzen: Listen und Lagebild lesen Zeile für Zeile und nur die nötigen Spalten; der Schrittstand eines Vorfalls und
 * die Gesamtgröße aller Vorfälle sind begrenzt (sonst „zu_gross“).
 *
 * @psalm-api
 * @psalm-import-type Profil from Profile
 * @psalm-type Naechste = array{schritt: string, faellig: int, ueberfaellig: bool}
 * @psalm-type Vorfall = array{id: int, art: string, titel: string, beschreibung: string, kenntnis: int, einschaetzung: string, status: string, profil: Profil|null, schritte: object, fristen: object, naechste: Naechste|null, erstellt: int, geaendert: int}
 * @psalm-type VorfallZeile = array{id: int, art: string, titel: string, kenntnis: int, einschaetzung: string, status: string, profil_titel: string, naechste: Naechste|null, erstellt: int, geaendert: int}
 */
class VorfallDienst {
	public const ARTEN = ['nis2', 'datenpanne'];
	public const EINSCHAETZUNG = ['offen', 'ja', 'nein'];
	public const STATUS = ['offen', 'abgeschlossen'];
	public const MAX = 5000;
	public const MAX_OFFEN = 200;
	/** Schrittstand eines Vorfalls (JSON, Bytes) */
	public const MAX_SCHRITTE_BYTES = 262144;
	/** Alle Vorfälle zusammen: Beschreibung, Profilkopie und Schrittstand (Bytes) */
	public const MAX_GESAMT_BYTES = 33554432;
	/** Liegt „erledigt“ mehr als so viele Sekunden vor der Eingabe, heißt der Eintrag „nachgetragen“. */
	public const NACHGETRAGEN_AB = 3600;
	private const GROESSE = ['beschreibung', 'profil', 'schritte'];
	private const ZEILE = ['id', 'art', 'titel', 'kenntnis', 'einschaetzung', 'status', 'profil', 'schritte', 'erstellt', 'geaendert'];

	public function __construct(
		private Tabelle $tabelle,
		private Profile $profile,
		private Protokoll $protokoll,
		private Lizenz $lizenz,
		private ITimeFactory $zeit,
		private IManager $hinweise,
	) {
	}

	/**
	 * Alle Vorfälle als kurze Zeilen (ohne Beschreibung, Profil und Schrittstand); Einzelheiten mit holen().
	 *
	 * @return list<VorfallZeile>
	 */
	public function liste(): array {
		$jetzt = $this->zeit->getTime();
		$aus = [];
		foreach ($this->tabelle->jede('nis2_vorfall', [], 'kenntnis', true, self::MAX, self::ZEILE) as $z) {
			$aus[] = $this->zeileAus($z, $jetzt);
		}
		return $aus;
	}

	/**
	 * Offene Vorfälle als kurze Zeilen (Lagebild), höchstens MAX_OFFEN.
	 *
	 * @return list<VorfallZeile>
	 */
	public function offene(): array {
		$jetzt = $this->zeit->getTime();
		$aus = [];
		foreach ($this->tabelle->jede('nis2_vorfall', ['status' => 'offen'], 'kenntnis', true, self::MAX_OFFEN, self::ZEILE) as $z) {
			$aus[] = $this->zeileAus($z, $jetzt);
		}
		return $aus;
	}

	/** Zahl der Vorfälle einer Art mit Kenntnis ab $ab (Zählung in der Datenbank). */
	public function zaehleSeit(string $art, int $ab): int {
		return $this->tabelle->zaehle('nis2_vorfall', ['art' => $art], 'kenntnis', $ab);
	}

	/**
	 * Alle Vorfälle vollständig (Datenexport). Die Gesamtgröße ist durch MAX_GESAMT_BYTES begrenzt.
	 *
	 * @return list<Vorfall>
	 */
	public function alleVoll(): array {
		$jetzt = $this->zeit->getTime();
		$aus = [];
		foreach ($this->tabelle->jede('nis2_vorfall', [], 'kenntnis', true, self::MAX) as $z) {
			$aus[] = $this->aus($z, $jetzt);
		}
		return $aus;
	}

	/** @return Vorfall */
	public function holen(int $id): array {
		return $this->aus($this->zeile($id), $this->zeit->getTime());
	}

	/**
	 * @param array<array-key, mixed> $d
	 * @return Vorfall
	 */
	public function anlegen(array $d, string $uid): array {
		$art = Eingabe::wahl($d['art'] ?? null, 'art', self::ARTEN);
		if ($art === 'datenpanne') {
			$this->lizenz->verlange('datenpanne');
		}
		if ($this->tabelle->zaehle('nis2_vorfall') >= self::MAX || $this->tabelle->zaehle('nis2_vorfall', ['status' => 'offen']) >= self::MAX_OFFEN) {
			throw Fehler::zustand('zu_viele');
		}
		$profilId = Eingabe::text($d['profil'] ?? null, 'profil', 64, true);
		$profil = $this->profile->profil($art, $profilId);
		if ($profil === null) {
			throw Fehler::eingabe('profil');
		}
		$jetzt = $this->zeit->getTime();
		$werte = [
			'art' => $art,
			'titel' => Eingabe::text($d['titel'] ?? null, 'titel', 200, true),
			'beschreibung' => Eingabe::text($d['beschreibung'] ?? '', 'beschreibung', 20000, false, true),
			'kenntnis' => $this->zeitpunkt($d['kenntnis'] ?? null, 'kenntnis', 946684800, $jetzt + 86400),
			'einschaetzung' => Eingabe::wahl($d['einschaetzung'] ?? 'offen', 'einschaetzung', self::EINSCHAETZUNG),
			'status' => 'offen',
			'profil' => Eingabe::json($profil),
			'schritte' => '{}',
			'erinnert' => '{}',
			'erstellt' => $jetzt,
			'erstellt_von' => $uid,
			'geaendert' => $jetzt,
			'geaendert_von' => $uid,
		];
		$this->platz(strlen($werte['beschreibung']) + strlen($werte['profil']) + 2, 0);
		$id = $this->tabelle->einfuegen('nis2_vorfall', $werte);
		$this->protokoll->vermerken($uid, 'vorfall', $id, 'angelegt', $art . ':' . $profil['id']);
		return $this->holen($id);
	}

	/**
	 * @param array<array-key, mixed> $d
	 * @return Vorfall
	 */
	public function aendern(int $id, array $d, string $uid): array {
		$alt = $this->zeile($id);
		$jetzt = $this->zeit->getTime();
		$neu = [
			'titel' => Eingabe::text($d['titel'] ?? null, 'titel', 200, true),
			'beschreibung' => Eingabe::text($d['beschreibung'] ?? '', 'beschreibung', 20000, false, true),
			'kenntnis' => $this->zeitpunkt($d['kenntnis'] ?? null, 'kenntnis', 946684800, $jetzt + 86400),
			'einschaetzung' => Eingabe::wahl($d['einschaetzung'] ?? 'offen', 'einschaetzung', self::EINSCHAETZUNG),
			'status' => Eingabe::wahl($d['status'] ?? 'offen', 'status', self::STATUS),
		];
		if ($neu['status'] === 'offen' && $alt['status'] !== 'offen' && $this->tabelle->zaehle('nis2_vorfall', ['status' => 'offen']) >= self::MAX_OFFEN) {
			throw Fehler::zustand('zu_viele');
		}
		$this->platz(strlen($neu['beschreibung']), strlen((string)($alt['beschreibung'] ?? '')));
		$this->tabelle->aendern('nis2_vorfall', $id, $neu + ['geaendert' => $jetzt, 'geaendert_von' => $uid]);
		$aenderungen = [];
		if ((int)$alt['kenntnis'] !== $neu['kenntnis']) {
			$aenderungen[] = 'kenntnis: ' . self::wann((int)$alt['kenntnis']) . ' → ' . self::wann($neu['kenntnis']);
		}
		foreach (['einschaetzung', 'status'] as $k) {
			if ((string)$alt[$k] !== $neu[$k]) {
				$aenderungen[] = $k . ': ' . (string)$alt[$k] . ' → ' . $neu[$k];
			}
		}
		foreach (['titel', 'beschreibung'] as $k) {
			if ((string)($alt[$k] ?? '') !== $neu[$k]) {
				$aenderungen[] = $k;
			}
		}
		$this->protokoll->vermerken($uid, 'vorfall', $id, 'geaendert', $aenderungen === [] ? null : implode('; ', $aenderungen));
		if ($neu['status'] === 'abgeschlossen' && $alt['status'] !== 'abgeschlossen') {
			$this->hinweiseZurueckziehen($id, $alt);
		}
		return $this->holen($id);
	}

	/**
	 * Stand eines Schritts: erledigt (mit Zeitpunkt), Aktenzeichen/Referenz der Behörde, Notiz, Werte der Ausfüllhilfe.
	 *
	 * @param array<array-key, mixed> $d
	 * @return Vorfall
	 */
	public function schritt(int $id, string $schrittId, array $d, string $uid): array {
		$z = $this->zeile($id);
		$profil = self::profilAus($z);
		$schritt = null;
		foreach ($profil['schritte'] ?? [] as $s) {
			if ($s['id'] === $schrittId) {
				$schritt = $s;
			}
		}
		if ($schritt === null) {
			throw Fehler::nichtGefunden();
		}
		$jetzt = $this->zeit->getTime();
		$stand = Eingabe::ausJson($z['schritte'] ?? null);
		/** @var mixed $altRoh */
		$altRoh = $stand[$schrittId] ?? null;
		$alt = is_array($altRoh) ? $altRoh : [];
		/** @var mixed $rohErledigt */
		$rohErledigt = $alt['erledigt'] ?? null;
		$altErledigt = is_int($rohErledigt) ? $rohErledigt : null;
		$erledigt = null;
		$angegeben = false;
		if (Eingabe::bool($d['erledigt'] ?? false, 'erledigt')) {
			if (isset($d['erledigt_am'])) {
				// nicht in der Zukunft, nicht vor der Kenntnis
				$erledigt = $this->zeitpunkt($d['erledigt_am'], 'erledigt_am', (int)$z['kenntnis'], $jetzt);
				$angegeben = true;
			} else {
				$erledigt = $altErledigt ?? $jetzt;
			}
		}
		$felder = array_column($schritt['felder'], 'id');
		$werte = [];
		/** @var mixed $v */
		foreach (Eingabe::objekt($d['werte'] ?? null, 'werte') as $k => $v) {
			if (!in_array($k, $felder, true)) {
				throw Fehler::eingabe('werte');
			}
			$text = Eingabe::text($v, 'werte.' . $k, 10000, false, true);
			if ($text !== '') {
				$werte[$k] = $text;
			}
		}
		$neu = [
			'erledigt' => $erledigt,
			'referenz' => Eingabe::text($d['referenz'] ?? '', 'referenz', 200),
			'notiz' => Eingabe::text($d['notiz'] ?? '', 'notiz', 10000, false, true),
			'werte' => (object)$werte,
		];
		$stand[$schrittId] = $neu;
		$json = Eingabe::json((object)$stand);
		if (strlen($json) > self::MAX_SCHRITTE_BYTES) {
			throw Fehler::zustand('zu_gross');
		}
		$this->platz(strlen($json), strlen((string)($z['schritte'] ?? '')));
		$this->tabelle->aendern('nis2_vorfall', $id, ['schritte' => $json, 'geaendert' => $jetzt, 'geaendert_von' => $uid]);

		// Protokoll: Zeitpunkt alt → neu, bei Texten nur die Feldnamen
		$nachgetragen = $angegeben && $erledigt !== null && $erledigt < $jetzt - self::NACHGETRAGEN_AB ? ' (nachgetragen)' : '';
		if ($altErledigt === null && $erledigt !== null) {
			$this->protokoll->vermerken($uid, 'vorfall', $id, 'schritt_erledigt', $schrittId . ': ' . self::wann($erledigt) . $nachgetragen);
		} elseif ($altErledigt !== null && $erledigt === null) {
			$this->protokoll->vermerken($uid, 'vorfall', $id, 'schritt_offen', $schrittId . ': ' . self::wann($altErledigt) . ' → –');
		} elseif ($altErledigt !== null && $erledigt !== null && $altErledigt !== $erledigt) {
			$this->protokoll->vermerken($uid, 'vorfall', $id, 'schritt_zeit', $schrittId . ': ' . self::wann($altErledigt) . ' → ' . self::wann($erledigt) . $nachgetragen);
		}
		$geaendert = self::geaenderteFelder($alt, $neu['referenz'], $neu['notiz'], $werte);
		if ($geaendert !== []) {
			$this->protokoll->vermerken($uid, 'vorfall', $id, 'schritt_geaendert', $schrittId . ': ' . implode(', ', $geaendert));
		}
		if ($erledigt !== null) {
			$this->hinweiseZurueckziehenFuer($id, [$schrittId]);
		}
		return $this->holen($id);
	}

	/** Löschen (Kennwortbestätigung im Controller). Das Protokoll behält Titel, Kenntnis und erledigte Schritte. */
	public function loeschen(int $id, string $uid): void {
		$z = $this->zeile($id);
		$erledigt = [];
		foreach (self::fristen($z) as $sid => $f) {
			if ($f['erledigt'] !== null) {
				$erledigt[] = $sid . ' ' . self::wann($f['erledigt']);
			}
		}
		$this->tabelle->loeschen('nis2_vorfall', $id);
		$notiz = (string)$z['art'] . '; ' . (string)$z['status'] . '; titel: ' . (string)$z['titel'] . '; kenntnis: ' . self::wann((int)$z['kenntnis'])
			. ($erledigt === [] ? '' : '; erledigt: ' . implode(', ', $erledigt));
		$this->protokoll->vermerken($uid, 'vorfall', $id, 'geloescht', $notiz);
		$this->hinweiseZurueckziehen($id, $z);
	}

	/**
	 * Offene Vorfälle (für den Fristen-Job), roh und Zeile für Zeile, höchstens MAX_OFFEN.
	 *
	 * @return \Generator<int, array<string, mixed>>
	 */
	public function offeneRoh(): \Generator {
		return $this->tabelle->jede('nis2_vorfall', ['status' => 'offen'], 'id', false, self::MAX_OFFEN, ['id', 'einschaetzung', 'kenntnis', 'profil', 'schritte', 'erinnert']);
	}

	/** @param array<array-key, mixed> $erinnert */
	public function erinnertSetzen(int $id, array $erinnert): void {
		$this->tabelle->aendern('nis2_vorfall', $id, ['erinnert' => Eingabe::json((object)$erinnert)]);
	}

	/**
	 * Fristen eines Vorfalls aus der Profil-Kopie und dem Schrittstand.
	 *
	 * @param array<string, mixed> $z
	 * @return array<string, array{faellig: int|null, ab: int|null, vorlaeufig: bool, erledigt: int|null, optional: bool}>
	 */
	public static function fristen(array $z): array {
		$profil = self::profilAus($z);
		$stand = Eingabe::ausJson($z['schritte'] ?? null);
		$schritte = $profil['schritte'] ?? [];
		$erledigt = [];
		foreach ($schritte as $s) {
			/** @var mixed $eintrag */
			$eintrag = $stand[$s['id']] ?? null;
			/** @var mixed $e */
			$e = is_array($eintrag) ? ($eintrag['erledigt'] ?? null) : null;
			$erledigt[$s['id']] = is_int($e) ? $e : null;
		}
		$fuerFristen = array_map(
			static fn (array $s): array => ['id' => $s['id'], 'frist' => $s['frist'], 'bezug' => $s['bezug']],
			$schritte,
		);
		$berechnet = Fristen::berechnen($fuerFristen, (int)$z['kenntnis'], $erledigt);
		$aus = [];
		foreach ($schritte as $s) {
			$frist = $berechnet[$s['id']];
			$aus[$s['id']] = [
				'faellig' => $frist['faellig'],
				'ab' => $frist['ab'],
				'vorlaeufig' => $frist['vorlaeufig'],
				'erledigt' => $erledigt[$s['id']],
				'optional' => $s['optional'],
			];
		}
		return $aus;
	}

	/**
	 * @param array<string, mixed> $z
	 * @return Profil|null
	 */
	public static function profilAus(array $z): ?array {
		$p = Eingabe::ausJson($z['profil'] ?? null);
		/** @var mixed $q */
		$q = $p['quelle'] ?? null;
		/** @var mixed $v */
		$v = $p['version'] ?? null;
		$quelle = is_string($q) ? $q : 'eingebaut';
		$version = is_int($v) ? $v : 0;
		return Profile::normalisieren($p, $quelle, $version);
	}

	/** Objekt-ID eines Fristen-Hinweises: Vorfall und Schritt („12:meldung“). */
	public static function hinweisObjekt(int $id, string $schritt): string {
		return (string)$id . ':' . $schritt;
	}

	/** Zeitpunkt fürs Protokoll (UTC, lesbar). */
	private static function wann(int $t): string {
		return gmdate('Y-m-d H:i:s', $t) . ' UTC';
	}

	/**
	 * Welche Textfelder eines Schritts haben sich geändert (nur Namen, nie Inhalte)?
	 *
	 * @param array<array-key, mixed> $alt
	 * @param array<string, string> $werte
	 * @return list<string>
	 */
	private static function geaenderteFelder(array $alt, string $referenz, string $notiz, array $werte): array {
		$aus = [];
		if ((is_string($alt['referenz'] ?? null) ? $alt['referenz'] : '') !== $referenz) {
			$aus[] = 'referenz';
		}
		if ((is_string($alt['notiz'] ?? null) ? $alt['notiz'] : '') !== $notiz) {
			$aus[] = 'notiz';
		}
		/** @var mixed $rohWerte */
		$rohWerte = $alt['werte'] ?? null;
		$altWerte = is_array($rohWerte) ? $rohWerte : [];
		$schluessel = array_unique(array_merge(array_map('strval', array_keys($altWerte)), array_keys($werte)));
		sort($schluessel);
		foreach ($schluessel as $k) {
			/** @var mixed $a */
			$a = $altWerte[$k] ?? '';
			if ((is_string($a) ? $a : '') !== ($werte[$k] ?? '')) {
				$aus[] = 'werte.' . $k;
			}
		}
		return $aus;
	}

	/** Gesamtgröße aller Vorfälle: $neu Bytes kommen hinzu, $alt Bytes fallen weg. */
	private function platz(int $neu, int $alt): void {
		if ($neu > $alt && $this->tabelle->summeLaenge('nis2_vorfall', self::GROESSE) - $alt + $neu > self::MAX_GESAMT_BYTES) {
			throw Fehler::zustand('zu_gross');
		}
	}

	/**
	 * Alle Fristen-Hinweise eines Vorfalls zurückziehen (abgeschlossen, gelöscht).
	 *
	 * @param array<string, mixed> $z
	 */
	private function hinweiseZurueckziehen(int $id, array $z): void {
		$schritte = array_column(self::profilAus($z)['schritte'] ?? [], 'id');
		$this->hinweiseZurueckziehenFuer($id, $schritte, true);
	}

	/** @param list<string> $schritte */
	private function hinweiseZurueckziehenFuer(int $id, array $schritte, bool $ganz = false): void {
		$objekte = array_map(static fn (string $s): string => self::hinweisObjekt($id, $s), $schritte);
		if ($ganz) {
			// Hinweise älterer Fassungen hingen am ganzen Vorfall
			$objekte[] = (string)$id;
		}
		foreach ($objekte as $objekt) {
			try {
				$n = $this->hinweise->createNotification();
				$n->setApp(Application::APP_ID)->setObject('vorfall', $objekt);
				$this->hinweise->markProcessed($n);
			} catch (\Throwable) {
				// Hinweise sind Komfort; prepare() blendet überholte ohnehin aus
			}
		}
	}

	/** Unix-Zeit (Sekunden) zwischen $min und $max. */
	private function zeitpunkt(mixed $wert, string $feld, int $min, int $max): int {
		return Eingabe::zahl($wert, $feld, $min, $max);
	}

	/** @return array<string, mixed> */
	private function zeile(int $id): array {
		$z = $this->tabelle->finde('nis2_vorfall', $id);
		if ($z === null) {
			throw Fehler::nichtGefunden();
		}
		return $z;
	}

	/**
	 * @param array<string, mixed> $z
	 * @return Naechste|null
	 */
	private static function naechste(array $z, int $jetzt): ?array {
		if ($z['status'] !== 'offen') {
			return null;
		}
		$naechste = null;
		foreach (self::fristen($z) as $sid => $f) {
			if ($f['erledigt'] === null && !$f['optional'] && $f['faellig'] !== null && ($naechste === null || $f['faellig'] < $naechste['faellig'])) {
				$naechste = ['schritt' => $sid, 'faellig' => $f['faellig'], 'ueberfaellig' => $f['faellig'] <= $jetzt];
			}
		}
		return $naechste;
	}

	/**
	 * @param array<string, mixed> $z
	 * @return VorfallZeile
	 */
	private function zeileAus(array $z, int $jetzt): array {
		return [
			'id' => (int)$z['id'],
			'art' => (string)$z['art'],
			'titel' => (string)$z['titel'],
			'kenntnis' => (int)$z['kenntnis'],
			'einschaetzung' => (string)$z['einschaetzung'],
			'status' => (string)$z['status'],
			'profil_titel' => $this->profile->lokalisiert(self::profilAus($z))['titel'] ?? '',
			'naechste' => self::naechste($z, $jetzt),
			'erstellt' => (int)$z['erstellt'],
			'geaendert' => (int)$z['geaendert'],
		];
	}

	/**
	 * @param array<string, mixed> $z
	 * @return Vorfall
	 */
	private function aus(array $z, int $jetzt): array {
		return [
			'id' => (int)$z['id'],
			'art' => (string)$z['art'],
			'titel' => (string)$z['titel'],
			'beschreibung' => (string)($z['beschreibung'] ?? ''),
			'kenntnis' => (int)$z['kenntnis'],
			'einschaetzung' => (string)$z['einschaetzung'],
			'status' => (string)$z['status'],
			'profil' => $this->profile->lokalisiert(self::profilAus($z)),
			'schritte' => (object)Eingabe::ausJson($z['schritte'] ?? null),
			'fristen' => (object)self::fristen($z),
			'naechste' => self::naechste($z, $jetzt),
			'erstellt' => (int)$z['erstellt'],
			'geaendert' => (int)$z['geaendert'],
		];
	}
}
