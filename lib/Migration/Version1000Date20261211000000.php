<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace OCA\Nis2Cockpit\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Tabellen des NIS2-Cockpits (alle mit Präfix nis2_):
 *  - nis2_eintrag    Register: Systeme, Dienstleister, Risiken
 *  - nis2_massnahme  Sicherheitsmaßnahmen (eigene und aus dem Katalog übernommene)
 *  - nis2_vorfall    Vorfälle und Datenpannen mit Fristprofil (Kopie zum Zeitpunkt der Anlage) und Schrittstand
 *  - nis2_handbuch   Abschnitte des Notfallhandbuchs
 *  - nis2_punkt      Antworten zu Prüflisten (Österreich: Selbstdeklaration)
 *  - nis2_protokoll  Änderungsprotokoll und Nachweise (Kenntnisnahme, Prüfung des Handbuchs, Schulung)
 *
 * @psalm-api
 */
class Version1000Date20261211000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if (!$schema->hasTable('nis2_eintrag')) {
			$t = $schema->createTable('nis2_eintrag');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('typ', Types::STRING, ['notnull' => true, 'length' => 16]);
			$t->addColumn('name', Types::STRING, ['notnull' => true, 'length' => 200]);
			$t->addColumn('beschreibung', Types::TEXT, ['notnull' => false]);
			$t->addColumn('verantwortlich', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->addColumn('stufe', Types::SMALLINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('daten', Types::TEXT, ['notnull' => false]);
			$t->addColumn('erstellt', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('geaendert', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('geaendert_von', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['typ'], 'nis2_eintrag_typ');
		}

		if (!$schema->hasTable('nis2_massnahme')) {
			$t = $schema->createTable('nis2_massnahme');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('titel', Types::STRING, ['notnull' => true, 'length' => 200]);
			$t->addColumn('beschreibung', Types::TEXT, ['notnull' => false]);
			$t->addColumn('bereich', Types::STRING, ['notnull' => true, 'length' => 16]);
			$t->addColumn('status', Types::STRING, ['notnull' => true, 'length' => 16]);
			$t->addColumn('verantwortlich', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->addColumn('faellig', Types::STRING, ['notnull' => false, 'length' => 10]);
			$t->addColumn('nachweis', Types::TEXT, ['notnull' => false]);
			$t->addColumn('katalog_id', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->addColumn('katalog_version', Types::INTEGER, ['notnull' => false]);
			$t->addColumn('erstellt', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('geaendert', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('geaendert_von', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['bereich'], 'nis2_massn_bereich');
		}

		if (!$schema->hasTable('nis2_vorfall')) {
			$t = $schema->createTable('nis2_vorfall');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('art', Types::STRING, ['notnull' => true, 'length' => 16]);
			$t->addColumn('titel', Types::STRING, ['notnull' => true, 'length' => 200]);
			$t->addColumn('beschreibung', Types::TEXT, ['notnull' => false]);
			$t->addColumn('kenntnis', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('einschaetzung', Types::STRING, ['notnull' => true, 'length' => 16]);
			$t->addColumn('status', Types::STRING, ['notnull' => true, 'length' => 16]);
			$t->addColumn('profil', Types::TEXT, ['notnull' => true]);
			$t->addColumn('schritte', Types::TEXT, ['notnull' => false, 'length' => 16777215]);
			$t->addColumn('erinnert', Types::TEXT, ['notnull' => false]);
			$t->addColumn('erstellt', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('erstellt_von', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->addColumn('geaendert', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('geaendert_von', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['status'], 'nis2_vorfall_status');
		}

		if (!$schema->hasTable('nis2_handbuch')) {
			$t = $schema->createTable('nis2_handbuch');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('typ', Types::STRING, ['notnull' => true, 'length' => 16]);
			$t->addColumn('titel', Types::STRING, ['notnull' => true, 'length' => 200]);
			$t->addColumn('inhalt', Types::TEXT, ['notnull' => false, 'length' => 16777215]);
			$t->addColumn('reihenfolge', Types::INTEGER, ['notnull' => true, 'default' => 0]);
			$t->addColumn('vorlage', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->addColumn('geaendert', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('geaendert_von', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->setPrimaryKey(['id']);
		}

		if (!$schema->hasTable('nis2_punkt')) {
			$t = $schema->createTable('nis2_punkt');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('modul', Types::STRING, ['notnull' => true, 'length' => 16]);
			$t->addColumn('punkt', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('status', Types::STRING, ['notnull' => true, 'length' => 16]);
			$t->addColumn('notiz', Types::TEXT, ['notnull' => false]);
			$t->addColumn('geaendert', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('geaendert_von', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->setPrimaryKey(['id']);
			$t->addUniqueIndex(['modul', 'punkt'], 'nis2_punkt_modul');
		}

		if (!$schema->hasTable('nis2_protokoll')) {
			$t = $schema->createTable('nis2_protokoll');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('zeit', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('nutzer', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->addColumn('objekt', Types::STRING, ['notnull' => true, 'length' => 16]);
			$t->addColumn('objekt_id', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('aktion', Types::STRING, ['notnull' => true, 'length' => 32]);
			$t->addColumn('notiz', Types::TEXT, ['notnull' => false]);
			$t->setPrimaryKey(['id']);
			$t->addIndex(['objekt', 'objekt_id'], 'nis2_prot_objekt');
			$t->addIndex(['aktion'], 'nis2_prot_aktion');
		}

		return $schema;
	}
}
