<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Service;

use OCA\Nis2Cockpit\AppInfo\Application;
use OCA\Nis2Cockpit\Inhalt\InhaltDienst;
use OCA\Nis2Cockpit\Lizenz\Lizenz;
use OCP\IL10N;
use OCP\L10N\IFactory;

/**
 * Fristprofile für die Vorfall-Uhr.
 *
 *  - Eingebaut und kostenlos: „eu-nis2“ (Art. 23 NIS2-Richtlinie: 24 h, 72 h, ein Monat).
 *  - Eingebaut für Plus „datenpanne“: „dsgvo“ (Art. 33 DSGVO, 72 h), falls das gepflegte Paket noch fehlt.
 *  - Plus „fristprofile“: gepflegte Länderprofile aus dem signierten Paket „fristen“ (Deutschland, Österreich, …)
 *    mit Ausfüllhilfen und Meldeweg. Gepflegte Profile können eingebaute NICHT ersetzen: Ein Paketprofil mit der ID
 *    eines eingebauten Profils (EINGEBAUT) wird nicht angeboten. So bleiben die eingebauten Profile unverändert, auch
 *    wenn ein Paket fehlerhaft wäre.
 *  - Zweite Schicht für Paketprofile (Plausibilität, keine Rechtsfrist): Pflichtschritte mit Bezug auf die Kenntnis
 *    haben höchstens PAKET_MAX_TAGE_AB_KENNTNIS Tage (bzw. einen Monat) Frist; das Meldeportal ist eine https-Adresse
 *    mit Domainnamen (kein Benutzerteil, kein Port, keine IP-Adresse). Sonst ist das Profil unbrauchbar.
 *
 * Ein Vorfall speichert beim Anlegen eine Kopie des Profils; spätere Paket-Updates ändern laufende Vorfälle nicht.
 *
 * @psalm-api
 * @psalm-type Feld = array{id: string, titel: string, hilfe: string}
 * @psalm-type Schritt = array{id: string, titel: string, frist: array{stunden?: int, monate?: int}|null, bezug: string, optional: bool, beschreibung: string, felder: list<Feld>}
 * @psalm-type Profil = array{id: string, art: string, land: string, titel: string, norm: string, stelle: string, portal: array{titel: string, url: string}|null, hinweis: string, schritte: list<Schritt>, quelle: string, version: int}
 */
class Profile {
	public const ARTEN = ['nis2', 'datenpanne'];
	/** IDs der eingebauten Profile; Paketprofile mit diesen IDs werden nicht angeboten. */
	public const EINGEBAUT = ['eu-nis2', 'dsgvo'];
	/** Plausibilitätsgrenze für Paketprofile (keine Frist): Pflichtschritt ab Kenntnis höchstens so viele Tage. */
	public const PAKET_MAX_TAGE_AB_KENNTNIS = 31;
	private const PORTAL = '#^https://(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}(?:/[^\s"<>\\\\]*)?$#iD';

	public function __construct(
		private IFactory $l10n,
		private Lizenz $lizenz,
		private InhaltDienst $inhalte,
	) {
	}

	/**
	 * Alle Profile, die mit der aktuellen Lizenz für eine Art nutzbar sind (Sprache der Person).
	 *
	 * @return list<Profil>
	 */
	public function verfuegbar(string $art, ?string $sprache = null): array {
		$l = $this->l10n->get(Application::APP_ID, $sprache);
		$sprache ??= $l->getLanguageCode();
		$aus = [];
		if ($art === 'nis2') {
			$aus['eu-nis2'] = $this->euNis2($l);
		} elseif ($art === 'datenpanne' && $this->lizenz->hat('datenpanne')) {
			$aus['dsgvo'] = $this->dsgvo($l);
		}
		$darfPaket = $art === 'nis2' ? $this->lizenz->hat('fristprofile') : $this->lizenz->hat('datenpanne');
		if ($darfPaket) {
			$paket = $this->inhalte->inSprache('fristprofile', $sprache);
			$version = $this->inhalte->paket('fristprofile')['version'] ?? 0;
			/** @var mixed $roheListe */
			$roheListe = is_array($paket) ? ($paket['profile'] ?? null) : null;
			$liste = is_array($roheListe) ? $roheListe : [];
			/** @var mixed $p */
			foreach ($liste as $p) {
				$n = self::normalisieren($p, 'paket', $version);
				if ($n !== null && $n['art'] === $art && !in_array($n['id'], self::EINGEBAUT, true)) {
					$aus[$n['id']] = $n;
				}
			}
		}
		return array_values($aus);
	}

	/** @return Profil|null */
	public function profil(string $art, string $id, ?string $sprache = null): ?array {
		foreach ($this->verfuegbar($art, $sprache) as $p) {
			if ($p['id'] === $id) {
				return $p;
			}
		}
		return null;
	}

	/**
	 * Kopie eines Profils in der Sprache der aktuellen Person anzeigen. Ein Vorfall speichert beim Anlegen die Texte in
	 * der damaligen Sprache; bei eingebauten Profilen (EINGEBAUT) kommen Titel, Hilfen und Beschreibungen darum beim
	 * Anzeigen frisch aus der Übersetzung. Aufbau, Fristen und Bezüge bleiben aus der gespeicherten Kopie, nur Texte
	 * von Schritten und Feldern, die es im eingebauten Profil gibt, werden ersetzt. Paketprofile bleiben unverändert.
	 *
	 * @param Profil|null $kopie
	 * @return Profil|null
	 */
	public function lokalisiert(?array $kopie): ?array {
		if ($kopie === null || $kopie['quelle'] !== 'eingebaut') {
			return $kopie;
		}
		$l = $this->l10n->get(Application::APP_ID);
		$frisch = match ($kopie['id']) {
			'eu-nis2' => $this->euNis2($l),
			'dsgvo' => $this->dsgvo($l),
			default => null,
		};
		if ($frisch === null) {
			return $kopie;
		}
		$schritte = [];
		foreach ($frisch['schritte'] as $s) {
			$schritte[$s['id']] = $s;
		}
		foreach ($kopie['schritte'] as $i => $s) {
			$neu = $schritte[$s['id']] ?? null;
			if ($neu === null) {
				continue;
			}
			$felder = [];
			foreach ($neu['felder'] as $f) {
				$felder[$f['id']] = $f;
			}
			foreach ($s['felder'] as $j => $f) {
				if (isset($felder[$f['id']])) {
					$kopie['schritte'][$i]['felder'][$j]['titel'] = $felder[$f['id']]['titel'];
					$kopie['schritte'][$i]['felder'][$j]['hilfe'] = $felder[$f['id']]['hilfe'];
				}
			}
			$kopie['schritte'][$i]['titel'] = $neu['titel'];
			$kopie['schritte'][$i]['beschreibung'] = $neu['beschreibung'];
		}
		foreach (['titel', 'norm', 'stelle', 'hinweis'] as $k) {
			$kopie[$k] = $frisch[$k];
		}
		/** @var Profil */
		return $kopie;
	}

	/** Vorschlag nach Land der Einrichtung: gepflegtes Landesprofil, sonst das eingebaute. */
	public function vorschlag(string $art, string $land, ?string $sprache = null): ?string {
		$liste = $this->verfuegbar($art, $sprache);
		foreach ($liste as $p) {
			if ($p['land'] === $land) {
				return $p['id'];
			}
		}
		return $liste[0]['id'] ?? null;
	}

	/**
	 * Strenge Prüfung eines Profils (aus dem Paket oder aus der Kopie in einem Vorfall). Null = unbrauchbar.
	 *
	 * @return Profil|null
	 */
	public static function normalisieren(mixed $p, string $quelle, int $version): ?array {
		if (!is_array($p)) {
			return null;
		}
		$id = self::kurz($p['id'] ?? null);
		$art = $p['art'] ?? null;
		$land = $p['land'] ?? null;
		if ($id === null || !in_array($art, self::ARTEN, true) || !is_string($land) || preg_match('/^[a-z]{2,3}$/D', $land) !== 1) {
			return null;
		}
		$portal = null;
		/** @var mixed $rohPortal */
		$rohPortal = $p['portal'] ?? null;
		if (is_array($rohPortal)) {
			/** @var mixed $url */
			$url = $rohPortal['url'] ?? null;
			if (is_string($url) && strlen($url) <= 500 && preg_match(self::PORTAL, $url) === 1) {
				$portal = ['titel' => self::text($rohPortal['titel'] ?? null, 200), 'url' => $url];
			}
		}
		$schritte = [];
		$ids = ['kenntnis' => true];
		/** @var mixed $rohSchritte */
		$rohSchritte = $p['schritte'] ?? null;
		if (!is_array($rohSchritte) || $rohSchritte === [] || count($rohSchritte) > 20) {
			return null;
		}
		/** @var mixed $s */
		foreach ($rohSchritte as $s) {
			if (!is_array($s)) {
				return null;
			}
			$sid = self::kurz($s['id'] ?? null);
			$bezug = $s['bezug'] ?? null;
			$frist = Fristen::frist($s['frist'] ?? null);
			// Bezug nur auf „kenntnis“ oder einen FRÜHEREN Schritt (keine Kreise)
			if ($sid === null || $sid === 'kenntnis' || isset($ids[$sid]) || !is_string($bezug) || !isset($ids[$bezug]) || $frist === false) {
				return null;
			}
			$felder = [];
			$fids = [];
			/** @var mixed $rohFelder */
			$rohFelder = $s['felder'] ?? null;
			if (is_array($rohFelder)) {
				/** @var mixed $f */
				foreach (array_slice($rohFelder, 0, 30) as $f) {
					if (!is_array($f)) {
						return null;
					}
					$fid = self::kurz($f['id'] ?? null);
					if ($fid === null || isset($fids[$fid])) {
						return null;
					}
					$fids[$fid] = true;
					$felder[] = ['id' => $fid, 'titel' => self::text($f['titel'] ?? null, 300), 'hilfe' => self::text($f['hilfe'] ?? null, 1000)];
				}
			}
			$optional = ($s['optional'] ?? false) === true;
			if ($quelle === 'paket' && !$optional && $bezug === 'kenntnis' && $frist !== null && !self::plausibel($frist)) {
				return null;
			}
			$ids[$sid] = true;
			$schritte[] = [
				'id' => $sid,
				'titel' => self::text($s['titel'] ?? null, 200),
				'frist' => $frist,
				'bezug' => $bezug,
				'optional' => $optional,
				'beschreibung' => self::text($s['beschreibung'] ?? null, 2000),
				'felder' => $felder,
			];
		}
		return [
			'id' => $id,
			'art' => $art,
			'land' => $land,
			'titel' => self::text($p['titel'] ?? null, 200),
			'norm' => self::text($p['norm'] ?? null, 300),
			'stelle' => self::text($p['stelle'] ?? null, 300),
			'portal' => $portal,
			'hinweis' => self::text($p['hinweis'] ?? null, 3000),
			'schritte' => $schritte,
			'quelle' => in_array($quelle, ['eingebaut', 'paket'], true) ? $quelle : 'eingebaut',
			'version' => max(0, $version),
		];
	}

	/** @param array{stunden: int}|array{monate: int} $frist */
	private static function plausibel(array $frist): bool {
		if (isset($frist['monate'])) {
			return $frist['monate'] <= 1;
		}
		return ($frist['stunden'] ?? PHP_INT_MAX) <= self::PAKET_MAX_TAGE_AB_KENNTNIS * 24;
	}

	private static function kurz(mixed $v): ?string {
		return is_string($v) && preg_match('/^[a-z][a-z0-9-]{0,40}$/D', $v) === 1 ? $v : null;
	}

	/** Nachsichtiges Lesen (zweite Schicht): unerlaubte Zeichen entfernen, kürzen. Pakete prüft Quelle vorher streng. */
	private static function text(mixed $v, int $max): string {
		if (!is_string($v)) {
			return '';
		}
		return mb_substr(Eingabe::zeichenEntfernen($v, true), 0, $max);
	}

	/** @return Profil */
	private function euNis2(IL10N $l): array {
		/** @var Profil */
		return self::normalisieren([
			'id' => 'eu-nis2',
			'art' => 'nis2',
			'land' => 'eu',
			'titel' => $l->t('EU: NIS2 Directive, Article 23 (general)'),
			'norm' => $l->t('Article 23 of Directive (EU) 2022/2555 – check how your country has implemented it'),
			'stelle' => $l->t('National CSIRT or competent authority of your country'),
			'portal' => null,
			'hinweis' => $l->t('General steps of the directive. National laws can differ in details. Deadlines run from the moment you became aware of the significant incident.'),
			'schritte' => [
				['id' => 'fruehwarnung', 'titel' => $l->t('Early warning'), 'frist' => ['stunden' => 24], 'bezug' => 'kenntnis', 'optional' => false,
					'beschreibung' => $l->t('Without undue delay and in any case within 24 hours of becoming aware.'),
					'felder' => [
						['id' => 'boeswillig', 'titel' => $l->t('Suspected unlawful or malicious act?'), 'hilfe' => $l->t('Yes, no or unclear, with one sentence of reasoning.')],
						['id' => 'grenzueberschreitend', 'titel' => $l->t('Possible cross-border impact?'), 'hilfe' => $l->t('Are services or customers in other EU countries affected or could they be?')],
					]],
				['id' => 'meldung', 'titel' => $l->t('Incident notification'), 'frist' => ['stunden' => 72], 'bezug' => 'kenntnis', 'optional' => false,
					'beschreibung' => $l->t('Without undue delay and in any case within 72 hours of becoming aware. Updates the early warning and gives an initial assessment.'),
					'felder' => [
						['id' => 'bewertung', 'titel' => $l->t('Initial assessment'), 'hilfe' => $l->t('Severity and impact as far as known today.')],
						['id' => 'ioc', 'titel' => $l->t('Indicators of compromise'), 'hilfe' => $l->t('Where available: suspicious addresses, files, checksums, accounts.')],
					]],
				['id' => 'zwischenbericht', 'titel' => $l->t('Intermediate report on request'), 'frist' => null, 'bezug' => 'meldung', 'optional' => true,
					'beschreibung' => $l->t('Only if the CSIRT or authority asks for it.'), 'felder' => []],
				['id' => 'abschlussbericht', 'titel' => $l->t('Final report'), 'frist' => ['monate' => 1], 'bezug' => 'meldung', 'optional' => false,
					'beschreibung' => $l->t('No later than one month after the incident notification. If the incident is still ongoing then, a progress report instead and the final report within one month after handling it.'),
					'felder' => [
						['id' => 'beschreibung', 'titel' => $l->t('Detailed description'), 'hilfe' => $l->t('Including severity and impact.')],
						['id' => 'ursache', 'titel' => $l->t('Type of threat or root cause'), 'hilfe' => $l->t('What most likely triggered the incident?')],
						['id' => 'abhilfe', 'titel' => $l->t('Mitigation measures'), 'hilfe' => $l->t('Measures applied and ongoing.')],
						['id' => 'grenzueberschreitend', 'titel' => $l->t('Cross-border impact'), 'hilfe' => $l->t('Where applicable.')],
					]],
			],
		], 'eingebaut', 0);
	}

	/** @return Profil */
	private function dsgvo(IL10N $l): array {
		/** @var Profil */
		return self::normalisieren([
			'id' => 'dsgvo',
			'art' => 'datenpanne',
			'land' => 'eu',
			'titel' => $l->t('GDPR: personal data breach (Articles 33 and 34)'),
			'norm' => $l->t('Articles 33 and 34 GDPR'),
			'stelle' => $l->t('Competent data protection supervisory authority'),
			'portal' => null,
			'hinweis' => $l->t('Notification is not needed if the breach is unlikely to result in a risk to the rights and freedoms of natural persons. Document the reasoning in any case.'),
			'schritte' => [
				['id' => 'behoerde', 'titel' => $l->t('Notification to the supervisory authority'), 'frist' => ['stunden' => 72], 'bezug' => 'kenntnis', 'optional' => false,
					'beschreibung' => $l->t('Without undue delay and where feasible within 72 hours of becoming aware. If later, give the reasons for the delay.'),
					'felder' => [
						['id' => 'art', 'titel' => $l->t('Nature of the breach'), 'hilfe' => $l->t('Categories and approximate number of persons and records concerned.')],
						['id' => 'folgen', 'titel' => $l->t('Likely consequences'), 'hilfe' => $l->t('What can happen to the persons concerned?')],
						['id' => 'massnahmen', 'titel' => $l->t('Measures taken or proposed'), 'hilfe' => $l->t('Including measures to mitigate possible adverse effects.')],
						['id' => 'kontakt', 'titel' => $l->t('Contact point'), 'hilfe' => $l->t('Data protection officer or other contact for more information.')],
					]],
				['id' => 'betroffene', 'titel' => $l->t('Information to the persons concerned'), 'frist' => null, 'bezug' => 'kenntnis', 'optional' => true,
					'beschreibung' => $l->t('Without undue delay if the breach is likely to result in a high risk to their rights and freedoms.'), 'felder' => []],
				['id' => 'dokumentation', 'titel' => $l->t('Internal documentation'), 'frist' => null, 'bezug' => 'kenntnis', 'optional' => false,
					'beschreibung' => $l->t('Document every breach: facts, effects and remedial action – also if it is not notified.'), 'felder' => []],
			],
		], 'eingebaut', 0);
	}
}
