<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Service;

use OCA\Nis2Cockpit\Db\Tabelle;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Lagebild für die Übersicht (kostenlos) und den Bericht an die Geschäftsleitung (Plus „bericht“): nur Zahlen und
 * die Einträge, die Aufmerksamkeit brauchen. Keine Bewertung „konform/nicht konform“.
 *
 * @psalm-api
 */
class LageDienst {
	public function __construct(
		private Tabelle $tabelle,
		private MassnahmenDienst $massnahmen,
		private RegisterDienst $register,
		private VorfallDienst $vorfaelle,
		private HandbuchDienst $handbuch,
		private Protokoll $protokoll,
		private Einrichtung $einrichtung,
		private ITimeFactory $zeit,
	) {
	}

	/**
	 * @return array{einrichtung: array<string, mixed>, massnahmen: array{gesamt: int, status: array<string, int>, bereiche: object, ueberfaellig: list<array<string, mixed>>, ueberfaellig_anzahl: int}, register: array<string, mixed>, vorfaelle: array{offen: list<array<string, mixed>>, zwoelf_monate: array<string, int>}, handbuch: array{abschnitte: int, geprueft: int|null}, warnungen: array{offen: int, dringend: int}, bericht_kenntnis: array{zeit: int, notiz: string|null}|null, jetzt: int}
	 */
	public function uebersicht(): array {
		$jetzt = $this->zeit->getTime();
		$heute = gmdate('Y-m-d', $jetzt);
		$m = $this->massnahmen->kennzahlen($heute);
		/** @var array<string, int> $register */
		$register = ['system' => 0, 'dienstleister' => 0, 'risiko' => 0];
		$risikenHoch = [];
		$kritischeDienstleister = 0;
		foreach ($this->register->liste() as $e) {
			$register[$e['typ']]++;
			if ($e['typ'] === 'risiko' && $e['stufe'] === 3) {
				$risikenHoch[] = ['id' => $e['id'], 'name' => $e['name'], 'behandlung' => ((array)$e['daten'])['behandlung'] ?? ''];
			}
			if ($e['typ'] === 'dienstleister' && (((array)$e['daten'])['kritisch'] ?? false) === true) {
				$kritischeDienstleister++;
			}
		}
		// Vorfälle: nur die offenen (höchstens VorfallDienst::MAX_OFFEN) laden, die Jahreszahl zählt die Datenbank
		$offen = [];
		foreach ($this->vorfaelle->offene() as $v) {
			$offen[] = ['id' => $v['id'], 'art' => $v['art'], 'titel' => $v['titel'], 'kenntnis' => $v['kenntnis'], 'einschaetzung' => $v['einschaetzung'], 'naechste' => $v['naechste']];
		}
		$jahr = [];
		foreach (VorfallDienst::ARTEN as $art) {
			$jahr[$art] = $this->vorfaelle->zaehleSeit($art, $jetzt - 365 * 86400);
		}
		$e = $this->einrichtung->lesen();
		$bericht = $this->protokoll->nachweise('kenntnis_bericht', 1)[0] ?? null;
		return [
			'einrichtung' => $e,
			'massnahmen' => ['gesamt' => $m['gesamt'], 'status' => $m['status'], 'bereiche' => (object)$m['bereiche'], 'ueberfaellig' => $m['ueberfaellig'], 'ueberfaellig_anzahl' => $m['ueberfaellig_anzahl']],
			'register' => $register + ['risiken_hoch' => array_slice($risikenHoch, 0, 50), 'dienstleister_kritisch' => $kritischeDienstleister],
			'vorfaelle' => ['offen' => $offen, 'zwoelf_monate' => $jahr],
			'handbuch' => ['abschnitte' => $this->tabelle->zaehle('nis2_handbuch'), 'geprueft' => $this->handbuch->letztePruefung()],
			// Sicherheitswarnungen: offene Treffer, davon dringend (aktiv ausgenutzt oder kritisch)
			'warnungen' => $this->warnungen(),
			'bericht_kenntnis' => $bericht === null ? null : ['zeit' => $bericht['zeit'], 'notiz' => $bericht['notiz']],
			'jetzt' => $jetzt,
		];
	}

	/** @return array{offen: int, dringend: int} */
	private function warnungen(): array {
		$offen = 0;
		$dringend = 0;
		foreach ($this->tabelle->jede('nis2_warnung', ['status' => 'offen'], 'id', false, 5000, ['ausgenutzt', 'schwere']) as $z) {
			$offen++;
			if ((int)$z['ausgenutzt'] > 0 || $z['schwere'] === 'kritisch') {
				$dringend++;
			}
		}
		return ['offen' => $offen, 'dringend' => $dringend];
	}
}
