<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\BackgroundJob;

use OCA\Nis2Cockpit\AppInfo\Application;
use OCA\Nis2Cockpit\Lizenz\Lizenz;
use OCA\Nis2Cockpit\Service\Zugriff;
use OCA\Nis2Cockpit\Warnung\WarnDienst;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\IUserManager;
use OCP\Notification\IManager;
use Psr\Log\LoggerInterface;

/**
 * Stündlich (Plus „warnungen“): Kam eine neue Warnliste (das Lizenzpaket holt sie höchstens einmal am Tag) oder hat
 * sich die Softwareliste geändert, wird neu abgeglichen – nur hier, nichts davon verlässt die Nextcloud.
 *
 * Danach Hinweise für neue Treffer, die aktiv ausgenutzt werden oder kritisch bzw. hoch eingestuft sind: einer je
 * Warnung und System an die eingetragene verantwortliche Person, sonst an alle Bearbeitenden. Keine Mails, keine
 * Flut: Wer in einem Lauf mehr als SAMMEL_AB neue Treffer hätte, bekommt einen Sammelhinweis. Nennt eine zweite
 * Quelle dieselbe Lücke (gleiche CVE) für dasselbe System, kommt kein zweiter Hinweis. Treffer werden auch dann als
 * gemeldet markiert, damit nach einer Pause nichts doppelt kommt.
 *
 * @psalm-api
 */
class WarnungJob extends TimedJob {
	public const SAMMEL_AB = 4;

	public function __construct(
		ITimeFactory $zeit,
		private WarnDienst $warnungen,
		private Lizenz $lizenz,
		private Zugriff $zugriff,
		private IManager $hinweise,
		private IUserManager $nutzer,
		private LoggerInterface $logger,
	) {
		parent::__construct($zeit);
		$this->setInterval(3600);
		$this->setTimeSensitivity(self::TIME_INSENSITIVE);
	}

	#[\Override]
	protected function run(mixed $argument): void {
		if (!$this->lizenz->hat('warnungen')) {
			return;
		}
		if ($this->warnungen->abgleichNoetig()) {
			$this->warnungen->abgleichen();
		}
		$this->melden($this->time->getTime());
	}

	public function melden(int $jetzt): void {
		$offen = $this->warnungen->ausstehend();
		if ($offen === []) {
			return;
		}
		$gemeldet = $this->warnungen->gemeldeteCves();
		$alle = null;
		/** @var array<array-key, list<array{id: int, software: string, titel: string, stufe: string}>> $je (Nutzer-IDs aus Ziffern werden zu int-Schlüsseln) */
		$je = [];
		foreach ($offen as $t) {
			$bekannt = $gemeldet[$t['software_id']] ?? [];
			$doppelt = $t['cves'] !== [] && array_diff($t['cves'], array_keys($bekannt)) === [];
			if (!$doppelt) {
				$an = $t['verantwortlich'] !== null && $this->nutzer->userExists($t['verantwortlich']) && $this->zugriff->darfLesen($t['verantwortlich'])
					? [$t['verantwortlich']]
					: ($alle ??= $this->zugriff->bearbeiter());
				$stufe = $t['ausgenutzt'] > 0 ? 'ausgenutzt' : ($t['schwere'] === 'kritisch' ? 'kritisch' : 'hoch');
				foreach ($an as $uid) {
					$je[$uid][] = ['id' => $t['id'], 'software' => $t['software'], 'titel' => $t['titel'], 'stufe' => $stufe];
				}
			}
			foreach ($t['cves'] as $c) {
				$bekannt[$c] = true;
			}
			$gemeldet[$t['software_id']] = $bekannt;
			$this->warnungen->gemeldetSetzen($t['id'], $jetzt);
		}
		$alterSammler = false;
		foreach ($je as $uid => $liste) {
			if (count($liste) >= self::SAMMEL_AB) {
				// Ein älterer Sammelhinweis wird durch den neuen ersetzt
				if (!$alterSammler) {
					$this->hinweise->markProcessed($this->hinweise->createNotification()->setApp(Application::APP_ID)->setObject('cockpit', 'warnungen'));
					$alterSammler = true;
				}
				$dringend = count(array_filter($liste, static fn (array $x): bool => $x['stufe'] !== 'hoch'));
				$this->senden((string)$uid, 'cockpit', 'warnungen', 'warnungen', ['anzahl' => count($liste), 'dringend' => $dringend], $jetzt);
				continue;
			}
			foreach ($liste as $x) {
				$this->senden((string)$uid, 'warnung', (string)$x['id'], 'warnung', [
					'system' => mb_substr($x['software'], 0, 120), 'titel' => mb_substr($x['titel'], 0, 200), 'stufe' => $x['stufe'],
				], $jetzt);
			}
		}
	}

	/** @param array<string, string|int> $werte */
	private function senden(string $uid, string $typ, string $id, string $betreff, array $werte, int $jetzt): void {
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
