<?php

declare(strict_types=1);

// SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
// SPDX-License-Identifier: AGPL-3.0-or-later
// Druckfassung des Notfallhandbuchs (immer verfügbar). Alle Werte über p(); kein Skript.

/** @var array $_ */
/** @var \OCP\IL10N $l */
$e = $_['einrichtung'];
$datum = $_['datum'];
$tag = $_['tag'];
?><!DOCTYPE html>
<html lang="<?php p($l->getLanguageCode()); ?>">
<head>
<meta charset="utf-8">
<meta name="robots" content="noindex, nofollow">
<title><?php p($l->t('Emergency handbook')); ?></title>
<?php print_unescaped($this->inc('druckstil')); ?>
</head>
<body>
<main>
	<header class="kopf">
		<div class="marke"><?php p($l->t('NIS2 Cockpit')); ?></div>
		<h1><?php p($l->t('Emergency handbook')); ?></h1>
		<div class="leise"><?php p($e['name'] !== '' ? $e['name'] : $l->t('Organisation')); ?> · <?php p($l->t('printed on %s', [$datum($_['jetzt'])])); ?> · <?php p($l->t('last reviewed: %s', [$_['geprueft'] !== null ? $tag($_['geprueft']) : $l->t('not recorded')])); ?></div>
	</header>

	<?php if ($_['abschnitte'] === []): ?>
		<p class="leise"><?php p($l->t('The handbook has no sections yet.')); ?></p>
	<?php endif; ?>

	<?php foreach ($_['abschnitte'] as $nr => $a):
		$inhalt = (array)$a['inhalt']; ?>
	<section>
		<h2><?php p(($nr + 1) . '. ' . $a['titel']); ?></h2>
		<?php if ($a['typ'] === 'text'): ?>
			<pre class="text"><?php p((string)($inhalt['text'] ?? '')); ?></pre>
		<?php elseif ($a['typ'] === 'kontakte'): ?>
			<table>
				<tr><th><?php p($l->t('Role')); ?></th><th><?php p($l->t('Name')); ?></th><th><?php p($l->t('Deputy')); ?></th><th><?php p($l->t('Reachable')); ?></th><th><?php p($l->t('Alternative channel')); ?></th></tr>
				<?php foreach ((array)($inhalt['eintraege'] ?? []) as $k): $k = (array)$k; ?>
				<tr><td><?php p((string)($k['rolle'] ?? '')); ?></td><td><?php p((string)($k['name'] ?? '')); ?></td><td><?php p((string)($k['vertretung'] ?? '')); ?></td><td><?php p((string)($k['erreichbar'] ?? '')); ?></td><td><?php p((string)($k['alternativ'] ?? '')); ?></td></tr>
				<?php endforeach; ?>
			</table>
		<?php else: ?>
			<?php foreach ((array)($inhalt['gruppen'] ?? []) as $g): $g = (array)$g; ?>
				<?php if (($g['titel'] ?? '') !== ''): ?><h3><?php p((string)$g['titel']); ?></h3><?php endif; ?>
				<ul class="haken">
					<?php foreach ((array)($g['punkte'] ?? []) as $p): ?><li><?php p((string)$p); ?></li><?php endforeach; ?>
				</ul>
			<?php endforeach; ?>
		<?php endif; ?>
	</section>
	<?php endforeach; ?>

	<p class="vorbehalt"><?php p($l->t('Keep a current copy outside your own IT (printed or as an encrypted file), so that it is available even if all systems fail.')); ?></p>
</main>
</body>
</html>
