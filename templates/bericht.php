<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
// Bericht für die Geschäftsleitung (Plus „bericht“). Alle Werte über p(); kein Skript.

/** @var array $_ */
/** @var \OCP\IL10N $l */
$lage = $_['lage'];
$e = $lage['einrichtung'];
$m = $lage['massnahmen'];
$datum = $_['datum'];
$tag = $_['tag'];
$statusText = [
	'umgesetzt' => $l->t('implemented'),
	'in_arbeit' => $l->t('in progress'),
	'offen' => $l->t('open'),
	'nicht_anwendbar' => $l->t('not applicable'),
];
$einstufung = [
	'offen' => $l->t('not yet assessed'),
	'besonders_wichtig' => $l->t('essential entity (own assessment)'),
	'wichtig' => $l->t('important entity (own assessment)'),
	'keine' => $l->t('not covered (own assessment)'),
];
$anwendbar = $m['gesamt'] - $m['status']['nicht_anwendbar'];
$quote = $anwendbar > 0 ? (int)round(100 * $m['status']['umgesetzt'] / $anwendbar) : 0;
?><!DOCTYPE html>
<html lang="<?php p($l->getLanguageCode()); ?>">
<head>
<meta charset="utf-8">
<meta name="robots" content="noindex, nofollow">
<title><?php p($l->t('Report for the management board')); ?></title>
<?php print_unescaped($this->inc('druckstil')); ?>
</head>
<body>
<main>
	<header class="kopf">
		<div class="marke"><?php p($l->t('NIS2 Cockpit')); ?></div>
		<h1><?php p($l->t('Report for the management board')); ?></h1>
		<div class="leise"><?php p($e['name'] !== '' ? $e['name'] : $l->t('Organisation')); ?> · <?php p($l->t('as of %s', [$datum($lage['jetzt'])])); ?></div>
	</header>

	<section>
		<h2><?php p($l->t('Summary')); ?></h2>
		<div class="kacheln">
			<div class="kachel"><b><?php p((string)$quote); ?> %</b><span><?php p($l->t('of applicable measures implemented')); ?></span></div>
			<div class="kachel"><b><?php p((string)$m['ueberfaellig_anzahl']); ?></b><span><?php p($l->t('measures overdue')); ?></span></div>
			<div class="kachel"><b><?php p((string)count($lage['register']['risiken_hoch'])); ?></b><span><?php p($l->t('high risks')); ?></span></div>
			<div class="kachel"><b><?php p((string)($lage['vorfaelle']['zwoelf_monate']['nis2'] + $lage['vorfaelle']['zwoelf_monate']['datenpanne'])); ?></b><span><?php p($l->t('incidents in the last 12 months')); ?></span></div>
		</div>
		<table>
			<tr><th><?php p($l->t('Classification')); ?></th><td><?php p($einstufung[$e['einstufung']] ?? $e['einstufung']); ?></td></tr>
			<tr><th><?php p($l->t('Sector')); ?></th><td><?php p($e['sektor'] !== '' ? $e['sektor'] : '–'); ?></td></tr>
			<tr><th><?php p($l->t('Registration with the authority')); ?></th><td><?php p($e['registriert_am'] !== null ? $e['registriert_am'] . ($e['registrierung'] !== '' ? ' · ' . $e['registrierung'] : '') : $l->t('not recorded')); ?></td></tr>
			<tr><th><?php p($l->t('Last cybersecurity training of the management')); ?></th><td><?php p($e['schulung_leitung'] ?? $l->t('not recorded')); ?></td></tr>
			<tr><th><?php p($l->t('Emergency handbook last reviewed')); ?></th><td><?php p($lage['handbuch']['geprueft'] !== null ? $tag($lage['handbuch']['geprueft']) : $l->t('not recorded')); ?></td></tr>
		</table>
	</section>

	<section>
		<h2><?php p($l->t('Measures by area (Article 21 NIS2 Directive)')); ?></h2>
		<table>
			<tr><th><?php p($l->t('Area')); ?></th><th class="zahl"><?php p($statusText['umgesetzt']); ?></th><th class="zahl"><?php p($statusText['in_arbeit']); ?></th><th class="zahl"><?php p($statusText['offen']); ?></th><th></th></tr>
			<?php foreach ($_['bereiche'] as $id => $name):
				$b = ((array)$m['bereiche'])[$id] ?? ['umgesetzt' => 0, 'in_arbeit' => 0, 'offen' => 0, 'nicht_anwendbar' => 0];
				$summe = max(1, array_sum($b)); ?>
			<tr>
				<td><?php p($name); ?></td>
				<td class="zahl"><?php p((string)$b['umgesetzt']); ?></td>
				<td class="zahl"><?php p((string)$b['in_arbeit']); ?></td>
				<td class="zahl"><?php p((string)$b['offen']); ?></td>
				<td><div class="balken"><?php foreach (['umgesetzt', 'in_arbeit', 'offen', 'nicht_anwendbar'] as $s): ?><i class="b-<?php p($s); ?>" style="width: <?php p((string)round(100 * $b[$s] / $summe, 1)); ?>%"></i><?php endforeach; ?></div></td>
			</tr>
			<?php endforeach; ?>
		</table>
	</section>

	<?php if ($m['ueberfaellig'] !== []): ?>
	<section>
		<h2><?php p($l->t('Overdue measures')); ?></h2>
		<table>
			<tr><th><?php p($l->t('Measure')); ?></th><th><?php p($l->t('Owner')); ?></th><th><?php p($l->t('Due')); ?></th></tr>
			<?php foreach ($m['ueberfaellig'] as $x): ?>
			<tr><td><?php p($x['titel']); ?></td><td><?php p($x['verantwortlich_name'] ?? '–'); ?></td><td class="warn"><?php p($x['faellig']); ?></td></tr>
			<?php endforeach; ?>
		</table>
	</section>
	<?php endif; ?>

	<section>
		<h2><?php p($l->t('Open measures')); ?></h2>
		<?php if ($_['offeneMassnahmen'] === []): ?>
			<p class="leise"><?php p($l->t('No open measures.')); ?></p>
		<?php else: ?>
		<table>
			<tr><th><?php p($l->t('Measure')); ?></th><th><?php p($l->t('Status')); ?></th><th><?php p($l->t('Owner')); ?></th><th><?php p($l->t('Due')); ?></th></tr>
			<?php foreach (array_slice($_['offeneMassnahmen'], 0, 80) as $x): ?>
			<tr><td><?php p($x['titel']); ?></td><td><?php p($statusText[$x['status']] ?? $x['status']); ?></td><td><?php p($x['verantwortlich_name'] ?? '–'); ?></td><td><?php p($x['faellig'] ?? '–'); ?></td></tr>
			<?php endforeach; ?>
		</table>
		<?php endif; ?>
	</section>

	<section>
		<h2><?php p($l->t('Risks and supply chain')); ?></h2>
		<table>
			<tr><th><?php p($l->t('Systems')); ?></th><td class="zahl"><?php p((string)$lage['register']['system']); ?></td></tr>
			<tr><th><?php p($l->t('Service providers')); ?></th><td class="zahl"><?php p((string)$lage['register']['dienstleister']); ?> (<?php p($l->t('%s critical', [(string)$lage['register']['dienstleister_kritisch']])); ?>)</td></tr>
			<tr><th><?php p($l->t('Risks')); ?></th><td class="zahl"><?php p((string)$lage['register']['risiko']); ?></td></tr>
		</table>
		<?php if ($lage['register']['risiken_hoch'] !== []): ?>
		<h3><?php p($l->t('High risks')); ?></h3>
		<ul class="liste">
			<?php foreach ($lage['register']['risiken_hoch'] as $r): ?><li><?php p($r['name']); ?></li><?php endforeach; ?>
		</ul>
		<?php endif; ?>
	</section>

	<section>
		<h2><?php p($l->t('Incidents')); ?></h2>
		<table>
			<tr><th><?php p($l->t('Security incidents (last 12 months)')); ?></th><td class="zahl"><?php p((string)$lage['vorfaelle']['zwoelf_monate']['nis2']); ?></td></tr>
			<tr><th><?php p($l->t('Personal data breaches (last 12 months)')); ?></th><td class="zahl"><?php p((string)$lage['vorfaelle']['zwoelf_monate']['datenpanne']); ?></td></tr>
			<tr><th><?php p($l->t('Currently open')); ?></th><td class="zahl"><?php p((string)count($lage['vorfaelle']['offen'])); ?></td></tr>
		</table>
	</section>

	<?php if ($_['nachweise'] !== []): ?>
	<section>
		<h2><?php p($l->t('Earlier acknowledgements')); ?></h2>
		<ul class="liste">
			<?php foreach ($_['nachweise'] as $n): ?><li><?php p($datum($n['zeit'])); ?> – <?php p($n['notiz'] ?? ''); ?></li><?php endforeach; ?>
		</ul>
	</section>
	<?php endif; ?>

	<div class="unterschrift">
		<div><?php p($l->t('Date, place')); ?></div>
		<div><?php p($l->t('Management board (name, signature)')); ?></div>
	</div>

	<p class="vorbehalt"><?php p($l->t('This report summarises the entries made in the NIS2 Cockpit. It is not an audit and makes no statement about whether legal requirements are met.')); ?></p>
</main>
</body>
</html>
