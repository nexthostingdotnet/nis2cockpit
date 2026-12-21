<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Notification;

use OCA\Nis2Cockpit\AppInfo\Application;
use OCA\Nis2Cockpit\Db\Tabelle;
use OCA\Nis2Cockpit\Service\VorfallDienst;
use OCA\Nis2Cockpit\Service\Zugriff;
use OCP\IDateTimeFormatter;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Notification\AlreadyProcessedException;
use OCP\Notification\INotification;
use OCP\Notification\INotifier;
use OCP\Notification\UnknownNotificationException;

/**
 * Hinweise des Cockpits: Fristen von Vorfällen (Viertel der Zeit übrig, überschritten), überfällige Maßnahmen und
 * die fällige Prüfung des Notfallhandbuchs, Sicherheitswarnungen für eigene Systeme (Plus). Nur Titel und Zeitpunkte,
 * keine Beschreibungen.
 *
 * @psalm-api
 */
class Hinweise implements INotifier {
	public function __construct(
		private IFactory $l10nFactory,
		private IURLGenerator $url,
		private Tabelle $tabelle,
		private Zugriff $zugriff,
		private IDateTimeFormatter $datum,
	) {
	}

	#[\Override]
	public function getID(): string {
		return Application::APP_ID;
	}

	#[\Override]
	public function getName(): string {
		return $this->l10nFactory->get(Application::APP_ID)->t('NIS2 Cockpit');
	}

	#[\Override]
	public function prepare(INotification $notification, string $languageCode): INotification {
		if ($notification->getApp() !== Application::APP_ID || !in_array($notification->getObjectType(), ['vorfall', 'cockpit', 'warnung'], true)) {
			throw new UnknownNotificationException();
		}
		// Kein Zugriff mehr (Gruppe entzogen): Hinweis verwerfen
		if (!$this->zugriff->darfLesen($notification->getUser())) {
			throw new UnknownNotificationException();
		}
		$l = $this->l10nFactory->get(Application::APP_ID, $languageCode);
		$p = $notification->getSubjectParameters();
		$link = $this->url->linkToRouteAbsolute(Application::APP_ID . '.seite.index');
		switch ($notification->getSubject()) {
			case 'frist':
				// Objekt-ID „Vorfall:Schritt“ (ältere Hinweise: nur „Vorfall“)
				$teile = explode(':', $notification->getObjectId(), 2);
				$id = (int)$teile[0];
				$v = $id > 0 ? $this->tabelle->finde('nis2_vorfall', $id) : null;
				// Vorfall gelöscht oder geschlossen, Schritt erledigt: Hinweis ist überholt und wird entfernt
				if ($v === null || $v['status'] !== 'offen') {
					throw new AlreadyProcessedException();
				}
				if (isset($teile[1]) && (VorfallDienst::fristen($v)[$teile[1]]['erledigt'] ?? null) !== null) {
					throw new AlreadyProcessedException();
				}
				/** @var mixed $rohFaellig */
				$rohFaellig = $p['faellig'] ?? null;
				/** @var mixed $rohSchritt */
				$rohSchritt = $p['schritt'] ?? null;
				$faellig = is_int($rohFaellig) ? $rohFaellig : 0;
				$schritt = is_string($rohSchritt) ? $rohSchritt : '';
				$wann = $this->datum->formatDateTime($faellig, 'short', 'short', null, $l);
				$notification->setParsedSubject(($p['stufe'] ?? '') === 'ueber'
					? $l->t('Deadline passed: "%1$s" for incident "%2$s" was due on %3$s', [$schritt, (string)$v['titel'], $wann])
					: $l->t('Deadline soon: "%1$s" for incident "%2$s" is due on %3$s', [$schritt, (string)$v['titel'], $wann]));
				$notification->setParsedMessage($l->t('Prepare the report in the cockpit and submit it through the reporting channel of the authority. Record the submission in the cockpit afterwards.'));
				$link .= '#/vorfaelle/' . $id;
				break;
			case 'massnahmen':
				/** @var mixed $rohAnzahl */
				$rohAnzahl = $p['anzahl'] ?? null;
				$n = is_int($rohAnzahl) ? $rohAnzahl : 0;
				$notification->setParsedSubject($l->n('%n measure is overdue', '%n measures are overdue', $n));
				$link .= '#/massnahmen';
				break;
			case 'warnung':
				// Treffer gelöscht oder bearbeitet (nicht betroffen, erledigt): Hinweis ist überholt
				$w = $this->tabelle->finde('nis2_warnung', (int)$notification->getObjectId());
				if ($w === null || $w['status'] !== 'offen') {
					throw new AlreadyProcessedException();
				}
				/** @var mixed $rohSystem */
				$rohSystem = $p['system'] ?? null;
				$system = is_string($rohSystem) ? $rohSystem : '';
				$titel = (string)$w['titel'];
				$notification->setParsedSubject(match ($p['stufe'] ?? '') {
					'ausgenutzt' => $l->t('Actively exploited vulnerability affects "%1$s": %2$s', [$system, $titel]),
					'kritisch' => $l->t('Critical security warning for "%1$s": %2$s', [$system, $titel]),
					default => $l->t('Security warning for "%1$s": %2$s', [$system, $titel]),
				});
				$notification->setParsedMessage($l->t('Check whether the system is affected and install the update from the vendor. Record the result in the cockpit.'));
				$link .= '#/warnungen/' . (int)$w['id'];
				break;
			case 'warnungen':
				/** @var mixed $rohAnzahl */
				$rohAnzahl = $p['anzahl'] ?? null;
				$n = is_int($rohAnzahl) ? $rohAnzahl : 0;
				if ($this->tabelle->zaehle('nis2_warnung', ['status' => 'offen']) === 0) {
					throw new AlreadyProcessedException();
				}
				$notification->setParsedSubject($l->n('%n new security warning for your systems', '%n new security warnings for your systems', $n));
				$notification->setParsedMessage($l->t('Check whether the systems are affected and install the updates from the vendors. Record the result in the cockpit.'));
				$link .= '#/warnungen';
				break;
			case 'handbuch':
				$notification->setParsedSubject($l->t('The emergency handbook has not been reviewed for more than a year'));
				$notification->setParsedMessage($l->t('Check contacts and checklists, then record the review in the cockpit.'));
				$link .= '#/handbuch';
				break;
			default:
				throw new UnknownNotificationException();
		}
		$notification->setLink($link);
		$notification->setIcon($this->url->getAbsoluteURL($this->url->imagePath(Application::APP_ID, 'app-dark.svg')));
		return $notification;
	}
}
