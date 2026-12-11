<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\BackgroundJob;

use OCA\Nis2Cockpit\AppInfo\Application;
use OCA\Nis2Cockpit\Db\Tabelle;
use OCA\Nis2Cockpit\Lizenz\Lizenz;
use OCA\Nis2Cockpit\Service\Eingabe;
use OCA\Nis2Cockpit\Service\Fristen;
use OCA\Nis2Cockpit\Service\HandbuchDienst;
use OCA\Nis2Cockpit\Service\MassnahmenDienst;
use OCA\Nis2Cockpit\Service\VorfallDienst;
use OCA\Nis2Cockpit\Service\Zugriff;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\IAppConfig;
use OCP\Notification\IManager;
use Psr\Log\LoggerInterface;

/**
 * Alle 15 Minuten: Hinweise an alle Bearbeitenden, wenn bei einem offenen Vorfall weniger als ein Viertel der Zeit
 * bis zu einer Frist übrig ist (höchstens 7 Tage vorher) und wenn sie überschritten ist. Jede Stufe je Schritt nur
 * einmal (Feld „erinnert“, Schlüssel „Schritt:Stufe“) – auch wenn die Kenntnis-Zeit später geändert wird, kommt kein
 * zweiter Hinweis derselben Stufe. Vorfälle mit der Einschätzung „nein“ (nicht meldepflichtig) bekommen keine Hinweise.
 * Hinweise erledigter Schritte und geschlossener oder gelöschter Vorfälle zieht VorfallDienst zurück (markProcessed).
 * Einmal am Tag: überfällige Maßnahmen. Einmal im Monat (Plus „notfallhandbuch“): Handbuch länger als ein Jahr ungeprüft.
 * Die Tages- bzw. Monatsmarke wird erst NACH erfolgreicher Arbeit gesetzt; scheitert ein Lauf, versucht es der nächste.
 *
 * Grenzen: höchstens VorfallDienst::MAX_OFFEN offene Vorfälle, Zeile für Zeile gelesen; Maßnahmen werden gezählt,
 * ohne ihre Texte zu laden.
 *
 * @psalm-api
 */
class FristJob extends TimedJob {
	public function __construct(
		ITimeFactory $zeit,
		private VorfallDienst $vorfaelle,
		private MassnahmenDienst $massnahmen,
		private HandbuchDienst $handbuch,
		private Tabelle $tabelle,
		private Zugriff $zugriff,
		private Lizenz $lizenz,
		private IManager $hinweise,
		private IAppConfig $config,
		private LoggerInterface $logger,
	) {
		parent::__construct($zeit);
		$this->setInterval(900);
		$this->setTimeSensitivity(self::TIME_SENSITIVE);
	}

	#[\Override]
	protected function run(mixed $argument): void {
		$jetzt = $this->time->getTime();
		$empfaenger = null;
		foreach ($this->vorfaelle->offeneRoh() as $z) {
			if ($z['einschaetzung'] === 'nein') {
				continue;
			}
			$profil = VorfallDienst::profilAus($z);
			if ($profil === null) {
				continue;
			}
			$titel = array_column($profil['schritte'], 'titel', 'id');
			$erinnert = self::erinnert($z['erinnert'] ?? null);
			$neu = false;
			foreach (VorfallDienst::fristen($z) as $sid => $f) {
				if ($f['erledigt'] !== null || $f['optional']) {
					continue;
				}
				$stufe = Fristen::stufe($f['ab'], $f['faellig'], $jetzt);
				if ($stufe === null) {
					continue;
				}
				// Schlüssel ohne Fälligkeit: eine geänderte Kenntnis-Zeit löst keinen zweiten Hinweis aus.
				// „viertel“ nicht mehr nachholen, wenn die Frist schon überschritten ist.
				$schluessel = $sid . ':' . $stufe;
				if (isset($erinnert[$schluessel]) || ($stufe === 'viertel' && isset($erinnert[$sid . ':ueber']))) {
					continue;
				}
				$empfaenger ??= $this->zugriff->bearbeiter();
				$this->senden($empfaenger, 'vorfall', VorfallDienst::hinweisObjekt((int)$z['id'], $sid), 'frist', [
					'schritt' => $titel[$sid] ?? $sid,
					'stufe' => $stufe,
					'faellig' => (int)$f['faellig'],
				], $jetzt);
				$erinnert[$schluessel] = $jetzt;
				$neu = true;
			}
			if ($neu) {
				$this->vorfaelle->erinnertSetzen((int)$z['id'], $erinnert);
			}
		}
		$this->taeglich($jetzt, $empfaenger);
	}

	/** @param list<string>|null $empfaenger */
	private function taeglich(int $jetzt, ?array $empfaenger): void {
		$heute = gmdate('Y-m-d', $jetzt);
		if ($this->config->getValueString(Application::APP_ID, 'hinweis_massnahmen', '', lazy: true) !== $heute) {
			$n = $this->massnahmen->kennzahlen($heute, 0)['ueberfaellig_anzahl'];
			$this->hinweise->markProcessed($this->hinweise->createNotification()->setApp(Application::APP_ID)->setObject('cockpit', 'massnahmen'));
			if ($n > 0) {
				$this->senden($empfaenger ?? $this->zugriff->bearbeiter(), 'cockpit', 'massnahmen', 'massnahmen', ['anzahl' => $n], $jetzt);
			}
			// Marke erst nach getaner Arbeit: scheitert der Lauf vorher, versucht es der nächste
			$this->config->setValueString(Application::APP_ID, 'hinweis_massnahmen', $heute, lazy: true);
		}
		$monat = gmdate('Y-m', $jetzt);
		if ($this->lizenz->hat('notfallhandbuch') && $this->config->getValueString(Application::APP_ID, 'hinweis_handbuch', '', lazy: true) !== $monat) {
			$geprueft = $this->handbuch->letztePruefung();
			if ($this->tabelle->zaehle('nis2_handbuch') > 0 && ($geprueft === null || $geprueft < $jetzt - 365 * 86400)) {
				$this->senden($empfaenger ?? $this->zugriff->bearbeiter(), 'cockpit', 'handbuch', 'handbuch', [], $jetzt);
			}
			$this->config->setValueString(Application::APP_ID, 'hinweis_handbuch', $monat, lazy: true);
		}
	}

	/**
	 * Bisherige Erinnerungen eines Vorfalls; ältere Schlüssel „Schritt:Stufe:Fälligkeit“ werden zu „Schritt:Stufe“.
	 *
	 * @return array<string, int>
	 */
	public static function erinnert(mixed $json): array {
		$aus = [];
		/** @var mixed $wann */
		foreach (Eingabe::ausJson($json) as $k => $wann) {
			$k = (string)$k;
			if (preg_match('/^([a-z][a-z0-9-]{0,40}):(viertel|ueber)(?::\d+)?$/D', $k, $m) === 1) {
				$aus[$m[1] . ':' . $m[2]] = is_int($wann) ? $wann : 0;
			}
		}
		return $aus;
	}

	/** @param list<string> $an */
	private function senden(array $an, string $typ, string $id, string $betreff, array $werte, int $jetzt): void {
		foreach ($an as $uid) {
			try {
				$n = $this->hinweise->createNotification();
				$n->setApp(Application::APP_ID)
					->setUser($uid)
					->setDateTime((new \DateTime())->setTimestamp($jetzt))
					->setObject($typ, $id)
					->setSubject($betreff, $werte);
				$this->hinweise->notify($n);
			} catch (\Throwable $e) {
				$this->logger->warning('nis2cockpit: Hinweis nicht gesendet', ['fehler' => get_class($e)]);
			}
		}
	}
}
