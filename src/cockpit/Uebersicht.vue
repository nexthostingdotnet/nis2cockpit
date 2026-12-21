<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div v-if="stand" class="n2-ueb">
		<div class="n2-kopf">
			<div>
				<h2>{{ e.name || t('nis2cockpit', 'NIS2 Cockpit') }}</h2>
				<p>{{ untertitel }}</p>
			</div>
			<div v-if="stand.darf_bearbeiten" class="n2-knoepfe">
				<NcButton variant="primary" @click="gehe('vorfaelle', 0)">
					{{ t('nis2cockpit', 'Record incident') }}
				</NcButton>
			</div>
		</div>

		<!-- Laufende Vorfälle zuerst: hier zählt jede Stunde -->
		<section v-if="l.vorfaelle.offen.length" class="n2-ueb__alarm">
			<a v-for="v in l.vorfaelle.offen"
				:key="v.id"
				class="n2-ueb__vorfall"
				:class="v.naechste?.ueberfaellig ? 'n2-ueb__vorfall--ueber' : ''"
				:href="'#/vorfaelle/' + v.id">
				<span class="n2-ueb__vorfall-art">{{ artText(v.art) }}</span>
				<strong>{{ v.titel }}</strong>
				<span v-if="v.naechste" class="n2-ueb__vorfall-uhr">
					{{ schrittTitel(v.id, v.naechste.schritt) }} · {{ restText(v.naechste.faellig, uhr) }}
				</span>
				<span v-else class="n2-ueb__vorfall-uhr">{{ t('nis2cockpit', 'No open deadline') }}</span>
			</a>
		</section>

		<div class="n2-ueb__kacheln">
			<div class="n2-karte n2-ueb__kachel n2-ueb__kachel--ring">
				<svg viewBox="0 0 42 42" class="n2-ring" aria-hidden="true">
					<circle cx="21"
						cy="21"
						r="15.915"
						class="n2-ring__grund" />
					<!-- bei 0 % bliebe von der runden Linie ein Punkt stehen -->
					<circle v-if="quote > 0"
						cx="21"
						cy="21"
						r="15.915"
						class="n2-ring__wert"
						:stroke-dasharray="quote + ' ' + (100 - quote)"
						stroke-dashoffset="25" />
				</svg>
				<div>
					<b>{{ quote }} %</b>
					<span>{{ t('nis2cockpit', 'of applicable measures implemented') }}</span>
				</div>
			</div>
			<a class="n2-karte n2-ueb__kachel" href="#/massnahmen">
				<b :class="{ 'n2-warn': l.massnahmen.ueberfaellig_anzahl }">{{ l.massnahmen.ueberfaellig_anzahl }}</b>
				<span>{{ t('nis2cockpit', 'measures overdue') }}</span>
			</a>
			<a class="n2-karte n2-ueb__kachel" href="#/register">
				<b :class="{ 'n2-warn': l.register.risiken_hoch.length }">{{ l.register.risiken_hoch.length }}</b>
				<span>{{ t('nis2cockpit', 'high risks') }}</span>
			</a>
			<a class="n2-karte n2-ueb__kachel" href="#/handbuch">
				<b class="n2-ueb__klein">{{ l.handbuch.geprueft ? tagAusZeit(l.handbuch.geprueft) : '–' }}</b>
				<span>{{ t('nis2cockpit', 'emergency handbook last reviewed') }}</span>
			</a>
		</div>

		<div class="n2-ueb__zwei">
			<section class="n2-karte">
				<h3>{{ t('nis2cockpit', 'Measures by area') }}</h3>
				<p class="n2-leise n2-klein">
					{{ t('nis2cockpit', 'The ten areas of Article 21(2) of the NIS2 Directive.') }}
				</p>
				<ul class="n2-bereiche">
					<li v-for="(name, id) in stand.bereiche" :key="id">
						<span class="n2-bereiche__name">{{ name }}</span>
						<span class="n2-balken" :title="balkenTitel(id)">
							<i v-for="s in STATUS"
								:key="s"
								:class="'n2-balken--' + s"
								:style="{ width: breite(id, s) }" />
						</span>
						<span class="n2-bereiche__zahl n2-leise">{{ zahl(id, 'umgesetzt') }}/{{ summe(id) }}</span>
					</li>
				</ul>
				<div class="n2-legende n2-klein">
					<span v-for="s in STATUS" :key="s"><i :class="'n2-balken--' + s" />{{ statusText(s) }}</span>
				</div>
			</section>

			<section class="n2-karte">
				<h3>{{ t('nis2cockpit', 'Next steps') }}</h3>
				<ul class="n2-schritte">
					<li v-for="h in hinweise" :key="h.text" :class="'n2-schritte--' + h.art">
						<a :href="h.link">{{ h.text }}</a>
					</li>
					<li v-if="!hinweise.length" class="n2-schritte--gut">
						{{ t('nis2cockpit', 'Nothing urgent. Keep the entries up to date.') }}
					</li>
				</ul>
				<p class="n2-leise n2-klein n2-ueb__vorbehalt">
					{{ t('nis2cockpit', 'The cockpit helps you organise the work. It does not decide whether your organisation is covered by NIS2 and does not replace legal advice.') }}
				</p>
			</section>
		</div>
	</div>
</template>

<script setup lang="ts">
import { translate as t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import { computed } from 'vue'
import { gehe, stand, useUhr } from './store.ts'
import { artText, restText, STATUS, statusText, tagAusZeit } from './texte.ts'
import type { MassnahmeStatus } from './typen.ts'

const uhr = useUhr()
const l = computed(() => stand.value!.lage)
const e = computed(() => l.value.einrichtung)

const quote = computed(() => {
	const s = l.value.massnahmen.status
	const anwendbar = l.value.massnahmen.gesamt - s.nicht_anwendbar
	return anwendbar > 0 ? Math.round(100 * s.umgesetzt / anwendbar) : 0
})

const untertitel = computed(() => {
	const teile = [
		{ de: t('nis2cockpit', 'Germany'), at: t('nis2cockpit', 'Austria'), eu: t('nis2cockpit', 'EU (general)') }[e.value.land],
	]
	if (e.value.sektor) {
		teile.push(e.value.sektor)
	}
	return teile.join(' · ')
})

const hinweise = computed(() => {
	const h: Array<{ text: string, link: string, art: 'warn' | 'info' }> = []
	if (!e.value.name) {
		h.push({ text: t('nis2cockpit', 'Enter the details of your organisation'), link: '#/einrichtung', art: 'info' })
	}
	if (l.value.massnahmen.gesamt === 0) {
		h.push({ text: t('nis2cockpit', 'Record your first security measures'), link: '#/massnahmen', art: 'info' })
	}
	if (l.value.register.system + l.value.register.dienstleister === 0) {
		h.push({ text: t('nis2cockpit', 'List important systems and service providers'), link: '#/register', art: 'info' })
	}
	if (l.value.massnahmen.ueberfaellig.length) {
		h.push({ text: t('nis2cockpit', 'Check overdue measures'), link: '#/massnahmen', art: 'warn' })
	}
	if (l.value.warnungen?.dringend) {
		h.push({ text: t('nis2cockpit', 'Check urgent security warnings'), link: '#/warnungen', art: 'warn' })
	}
	if (!e.value.schulung_leitung) {
		h.push({ text: t('nis2cockpit', 'Record the cybersecurity training of the management'), link: '#/einrichtung', art: 'info' })
	}
	if (l.value.handbuch.abschnitte === 0) {
		h.push({ text: t('nis2cockpit', 'Set up an emergency handbook'), link: '#/handbuch', art: 'info' })
	} else if (!l.value.handbuch.geprueft || l.value.handbuch.geprueft < l.value.jetzt - 365 * 86400) {
		h.push({ text: t('nis2cockpit', 'Review the emergency handbook'), link: '#/handbuch', art: 'warn' })
	}
	return h
})

function schrittTitel(_id: number, schritt: string): string {
	for (const p of [...stand.value!.profile.nis2, ...stand.value!.profile.datenpanne]) {
		const s = p.schritte.find((x) => x.id === schritt)
		if (s) {
			return s.titel
		}
	}
	return schritt
}

function zahl(bereich: string, s: MassnahmeStatus): number {
	return l.value.massnahmen.bereiche[bereich]?.[s] ?? 0
}

function summe(bereich: string): number {
	return STATUS.reduce((a, s) => a + zahl(bereich, s), 0)
}

function breite(bereich: string, s: MassnahmeStatus): string {
	const n = summe(bereich)
	return n === 0 ? '0%' : (100 * zahl(bereich, s) / n).toFixed(1) + '%'
}

function balkenTitel(bereich: string): string {
	return STATUS.map((s) => statusText(s) + ': ' + zahl(bereich, s)).join(' · ')
}
</script>

<style scoped>
.n2-ueb__alarm {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(min(100%, 280px), 1fr));
	gap: 12px;
	margin-bottom: 20px;
}

.n2-ueb__vorfall {
	display: flex;
	flex-direction: column;
	gap: 2px;
	padding: 14px 16px;
	border-radius: var(--border-radius-container-large, 12px);
	border: 1px solid color-mix(in srgb, var(--color-warning) 50%, transparent);
	background: color-mix(in srgb, var(--color-warning) 9%, var(--color-main-background));
}

.n2-ueb__vorfall--ueber {
	border-color: color-mix(in srgb, var(--color-error) 55%, transparent);
	background: color-mix(in srgb, var(--color-error) 8%, var(--color-main-background));
}

.n2-ueb__vorfall-art {
	font-size: 0.8em;
	text-transform: uppercase;
	letter-spacing: 0.05em;
	color: var(--color-text-maxcontrast);
}

.n2-ueb__vorfall-uhr {
	font-variant-numeric: tabular-nums;
	font-weight: 600;
}

/* So viele Spalten, wie in den Inhaltsbereich passen (bei 390 px eine Kennzahl je Zeile) */
.n2-ueb__kacheln {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(min(100%, 13rem), 1fr));
	gap: 16px;
	margin-bottom: 20px;
}

.n2-ueb__kachel {
	display: flex;
	flex-direction: column;
	justify-content: center;
	min-height: 104px;
	min-width: 0;
	overflow-wrap: break-word;
	color: var(--color-main-text);
}

a.n2-ueb__kachel:hover {
	border-color: var(--color-primary-element);
}

.n2-ueb__kachel b {
	font-size: 32px;
	line-height: 1.1;
	font-variant-numeric: tabular-nums;
}

.n2-ueb__kachel b.n2-ueb__klein {
	font-size: 20px;
}

.n2-ueb__kachel span {
	color: var(--color-text-maxcontrast);
}

.n2-ueb__kachel--ring {
	flex-direction: row;
	align-items: center;
	justify-content: flex-start;
	flex-wrap: wrap;
	gap: 10px 14px;
}

.n2-ueb__kachel--ring div {
	display: flex;
	flex: 1 1 8rem;
	min-width: 0;
	flex-direction: column;
}

.n2-ring {
	width: 64px;
	height: 64px;
	flex: none;
}

.n2-ring__grund {
	fill: none;
	stroke: var(--color-background-dark);
	stroke-width: 5;
}

.n2-ring__wert {
	fill: none;
	stroke: var(--color-element-success, var(--color-success));
	stroke-width: 5;
	stroke-linecap: round;
	transition: stroke-dasharray 0.4s;
}

.n2-warn {
	color: var(--color-error-text, var(--color-error));
}

.n2-ueb__zwei {
	display: grid;
	grid-template-columns: 3fr 2fr;
	gap: 16px;
}

@media (max-width: 1100px) {
	.n2-ueb__zwei {
		grid-template-columns: 1fr;
	}
}

h3 {
	margin: 0 0 4px;
	font-size: 16px;
	font-weight: 700;
}

.n2-bereiche {
	display: flex;
	flex-direction: column;
	gap: 8px;
	margin: 12px 0;
}

.n2-bereiche li {
	display: grid;
	grid-template-columns: minmax(160px, 1.3fr) 1fr 44px;
	align-items: center;
	gap: 12px;
}

.n2-bereiche__name {
	font-size: 0.92em;
	line-height: 1.3;
}

.n2-bereiche__zahl {
	text-align: right;
	font-variant-numeric: tabular-nums;
	font-size: 0.9em;
}

.n2-balken {
	display: flex;
	height: 10px;
	border-radius: 5px;
	overflow: hidden;
	background: var(--color-background-dark);
}

.n2-balken i {
	display: block;
	height: 100%;
}

.n2-balken--umgesetzt {
	background: var(--color-element-success, var(--color-success));
}

.n2-balken--in_arbeit {
	background: var(--color-element-warning, var(--color-warning));
}

.n2-balken--offen {
	background: var(--color-element-error, var(--color-error));
}

.n2-balken--nicht_anwendbar {
	background: var(--color-border-dark);
}

.n2-legende {
	display: flex;
	flex-wrap: wrap;
	gap: 14px;
	color: var(--color-text-maxcontrast);
}

.n2-legende i {
	display: inline-block;
	width: 10px;
	height: 10px;
	border-radius: 3px;
	margin-right: 6px;
	vertical-align: -1px;
}

.n2-schritte {
	display: flex;
	flex-direction: column;
	gap: 8px;
	margin: 12px 0;
}

.n2-schritte li {
	padding-left: 18px;
	position: relative;
}

.n2-schritte li::before {
	content: "";
	position: absolute;
	left: 0;
	top: 7px;
	width: 8px;
	height: 8px;
	border-radius: 50%;
	background: var(--color-primary-element);
}

.n2-schritte--warn::before {
	background: var(--color-element-error, var(--color-error)) !important;
}

.n2-schritte--gut::before {
	background: var(--color-element-success, var(--color-success)) !important;
}

.n2-schritte a {
	color: var(--color-main-text);
	text-decoration: underline;
	text-decoration-color: var(--color-border-dark);
	text-underline-offset: 3px;
}

.n2-ueb__vorbehalt {
	margin-top: 16px;
}
</style>
