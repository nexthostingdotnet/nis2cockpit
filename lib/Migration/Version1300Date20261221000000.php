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
 * Sicherheitswarnungen (0.3.0):
 *  - nis2_software  eigene Systeme/Software für den Abgleich (Hersteller, Produkt, Version, optional Register-Eintrag
 *                   und Verantwortliche). Bleibt in dieser Nextcloud, wird nie gesendet.
 *  - nis2_warnung   Treffer einer Warnung für einen Software-Eintrag mit Status (offen, nicht betroffen, erledigt),
 *                   optionaler Maßnahme und einer Kopie der Angaben, damit der Treffer lesbar bleibt, wenn die Warnung
 *                   aus der aktuellen Liste fällt.
 *
 * @psalm-api
 */
class Version1300Date20261221000000 extends SimpleMigrationStep {
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if (!$schema->hasTable('nis2_software')) {
			$t = $schema->createTable('nis2_software');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('hersteller', Types::STRING, ['notnull' => true, 'length' => 80]);
			$t->addColumn('produkt', Types::STRING, ['notnull' => false, 'length' => 80]);
			$t->addColumn('version', Types::STRING, ['notnull' => false, 'length' => 60]);
			$t->addColumn('eintrag_id', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('verantwortlich', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->addColumn('erstellt', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('geaendert', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('geaendert_von', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->setPrimaryKey(['id']);
		}

		if (!$schema->hasTable('nis2_warnung')) {
			$t = $schema->createTable('nis2_warnung');
			$t->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]);
			$t->addColumn('software_id', Types::BIGINT, ['notnull' => true]);
			$t->addColumn('schluessel', Types::STRING, ['notnull' => true, 'length' => 64]);
			$t->addColumn('quelle', Types::STRING, ['notnull' => true, 'length' => 16]);
			$t->addColumn('wid', Types::STRING, ['notnull' => true, 'length' => 48]);
			$t->addColumn('titel', Types::STRING, ['notnull' => true, 'length' => 255]);
			$t->addColumn('produkt', Types::STRING, ['notnull' => false, 'length' => 255]);
			$t->addColumn('versionen', Types::STRING, ['notnull' => false, 'length' => 255]);
			$t->addColumn('cves', Types::TEXT, ['notnull' => false]);
			$t->addColumn('cvss', Types::SMALLINT, ['notnull' => false]);
			$t->addColumn('schwere', Types::STRING, ['notnull' => false, 'length' => 16]);
			$t->addColumn('ausgenutzt', Types::SMALLINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('datum', Types::STRING, ['notnull' => true, 'length' => 10]);
			$t->addColumn('im_paket', Types::SMALLINT, ['notnull' => true, 'default' => 1]);
			$t->addColumn('status', Types::STRING, ['notnull' => true, 'length' => 16]);
			$t->addColumn('notiz', Types::TEXT, ['notnull' => false]);
			$t->addColumn('massnahme_id', Types::BIGINT, ['notnull' => false]);
			$t->addColumn('gemeldet', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('erstellt', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('geaendert', Types::BIGINT, ['notnull' => true, 'default' => 0]);
			$t->addColumn('geaendert_von', Types::STRING, ['notnull' => false, 'length' => 64]);
			$t->setPrimaryKey(['id']);
			$t->addUniqueIndex(['software_id', 'schluessel'], 'nis2_warn_sw_schl');
			$t->addIndex(['status'], 'nis2_warn_status');
		}

		return $schema;
	}
}
