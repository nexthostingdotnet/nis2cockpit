<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<NcContent app-name="nis2cockpit">
		<NcAppNavigation :aria-label="t('nis2cockpit', 'NIS2 Cockpit')">
			<template #list>
				<NcAppNavigationItem v-for="e in eintraege"
					:key="e.ansicht"
					:name="e.name"
					:active="ort.ansicht === e.ansicht"
					:href="'#/' + e.ansicht"
					@click="schliessen">
					<template #icon>
						<NcIconSvgWrapper :svg="e.icon" :size="20" />
					</template>
					<template v-if="e.zahl" #counter>
						<NcCounterBubble :count="e.zahl" :type="e.dringend ? 'highlighted' : undefined" />
					</template>
				</NcAppNavigationItem>
			</template>
			<template #footer>
				<ul class="n2-fuss">
					<NcAppNavigationItem :name="t('nis2cockpit', 'Organisation')"
						:active="ort.ansicht === 'einrichtung'"
						href="#/einrichtung"
						@click="schliessen">
						<template #icon>
							<NcIconSvgWrapper :svg="ICONS.einrichtung" :size="20" />
						</template>
					</NcAppNavigationItem>
					<NcAppNavigationItem :name="t('nis2cockpit', 'Activity log')"
						:active="ort.ansicht === 'protokoll'"
						href="#/protokoll"
						@click="schliessen">
						<template #icon>
							<NcIconSvgWrapper :svg="ICONS.protokoll" :size="20" />
						</template>
					</NcAppNavigationItem>
				</ul>
			</template>
		</NcAppNavigation>
		<NcAppContent>
			<HinweisKarte />
			<NcLoadingIcon v-if="!stand && !fehler" :size="40" class="n2-mitte" />
			<NcEmptyContent v-else-if="fehler" :name="fehler" />
			<div v-else-if="stand" class="n2-seite">
				<Uebersicht v-if="ort.ansicht === 'uebersicht'" />
				<Vorfaelle v-else-if="ort.ansicht === 'vorfaelle'" :id="ort.id" />
				<Massnahmen v-else-if="ort.ansicht === 'massnahmen'" />
				<Register v-else-if="ort.ansicht === 'register'" />
				<Handbuch v-else-if="ort.ansicht === 'handbuch'" />
				<Bericht v-else-if="ort.ansicht === 'bericht'" />
				<Oesterreich v-else-if="ort.ansicht === 'oesterreich'" />
				<Warnungen v-else-if="ort.ansicht === 'warnungen'" :id="ort.id" />
				<Einrichtung v-else-if="ort.ansicht === 'einrichtung'" />
				<Protokoll v-else-if="ort.ansicht === 'protokoll'" />
			</div>
		</NcAppContent>
	</NcContent>
</template>

<script setup lang="ts">
import { emit } from '@nextcloud/event-bus'
import { translate as t } from '@nextcloud/l10n'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcAppNavigation from '@nextcloud/vue/components/NcAppNavigation'
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem'
import NcContent from '@nextcloud/vue/components/NcContent'
import NcCounterBubble from '@nextcloud/vue/components/NcCounterBubble'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import { useIsMobile } from '@nextcloud/vue/composables/useIsMobile'
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { fehlerText } from './cockpit/api.ts'
import Bericht from './cockpit/Bericht.vue'
import Einrichtung from './cockpit/Einrichtung.vue'
import Handbuch from './cockpit/Handbuch.vue'
import { ICONS } from './cockpit/icons.ts'
import Massnahmen from './cockpit/Massnahmen.vue'
import Oesterreich from './cockpit/Oesterreich.vue'
import Protokoll from './cockpit/Protokoll.vue'
import Register from './cockpit/Register.vue'
import { type Ansicht, ausAdresse, stand, standLaden } from './cockpit/store.ts'
import Uebersicht from './cockpit/Uebersicht.vue'
import Vorfaelle from './cockpit/Vorfaelle.vue'
import Warnungen from './cockpit/Warnungen.vue'
import { usePlus } from './lizenz/usePlus.ts'
import HinweisKarte from './lizenz/HinweisKarte.vue'

const fehler = ref('')
const ort = ref(ausAdresse(window.location.hash))
const istMobil = useIsMobile()
const { hat } = usePlus()

const eintraege = computed(() => {
	const l = stand.value?.lage
	const liste: Array<{ ansicht: Ansicht, name: string, icon: string, zahl?: number, dringend?: boolean }> = [
		{ ansicht: 'uebersicht', name: t('nis2cockpit', 'Overview'), icon: ICONS.uebersicht },
		{ ansicht: 'vorfaelle', name: t('nis2cockpit', 'Incidents'), icon: ICONS.vorfall, zahl: l?.vorfaelle.offen.length, dringend: l?.vorfaelle.offen.some((v) => v.naechste?.ueberfaellig) },
		{ ansicht: 'massnahmen', name: t('nis2cockpit', 'Measures'), icon: ICONS.massnahmen, zahl: l?.massnahmen.ueberfaellig.length, dringend: (l?.massnahmen.ueberfaellig.length ?? 0) > 0 },
		{ ansicht: 'register', name: t('nis2cockpit', 'Register'), icon: ICONS.register },
		{ ansicht: 'warnungen', name: t('nis2cockpit', 'Security warnings'), icon: ICONS.warnungen, zahl: l?.warnungen?.offen, dringend: (l?.warnungen?.dringend ?? 0) > 0 },
		{ ansicht: 'handbuch', name: t('nis2cockpit', 'Emergency handbook'), icon: ICONS.handbuch },
		{ ansicht: 'bericht', name: t('nis2cockpit', 'Management report'), icon: ICONS.bericht },
	]
	if (l?.einrichtung.land === 'at' || hat('at_modul')) {
		liste.push({ ansicht: 'oesterreich', name: t('nis2cockpit', 'Austria: self-declaration'), icon: ICONS.oesterreich })
	}
	return liste
})

function schliessen() {
	if (istMobil.value) {
		emit('toggle-navigation', { open: false })
	}
}

function adresseGeaendert() {
	ort.value = ausAdresse(window.location.hash)
}

onMounted(async () => {
	window.addEventListener('hashchange', adresseGeaendert)
	try {
		await standLaden()
	} catch (e) {
		fehler.value = fehlerText(e)
	}
})
onBeforeUnmount(() => window.removeEventListener('hashchange', adresseGeaendert))
</script>

<style scoped>
.n2-fuss {
	padding: 4px 0;
}

.n2-mitte {
	margin-top: 20vh;
}

.n2-seite {
	padding: 12px 28px 48px 56px;
	max-width: 1180px;
}

@media (max-width: 1024px) {
	.n2-seite {
		padding: 8px 16px 40px 52px;
	}
}
</style>

<style>
/* Gemeinsame Bausteine der Cockpit-Ansichten */
.n2-kopf {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: 12px;
	margin: 8px 0 20px;
	min-height: 44px;
}

.n2-kopf > div {
	min-width: 0;
}

.n2-kopf h2 {
	overflow-wrap: anywhere;
	margin: 0;
	font-size: 22px;
	font-weight: 700;
	letter-spacing: -0.01em;
}

.n2-kopf p {
	margin: 2px 0 0;
	color: var(--color-text-maxcontrast);
}

.n2-knoepfe {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}

.n2-karte {
	background: var(--color-main-background);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-container-large, 12px);
	padding: 16px 20px;
	box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
}

.n2-leise {
	color: var(--color-text-maxcontrast);
}

.n2-klein {
	font-size: 0.9em;
}

.n2-raster {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
	gap: 16px;
}

.n2-formular {
	display: grid;
	grid-template-columns: repeat(2, minmax(0, 1fr));
	gap: 12px 16px;
}

/* Lange Auswahltexte (zum Beispiel Profilnamen) dürfen die Spalte nicht aufweiten, sonst wird der Dialog abgeschnitten. */
.n2-formular > *,
.n2-formular .select {
	min-width: 0;
	max-width: 100%;
}

.n2-formular .select {
	width: 100%;
}

.n2-formular .n2-breit {
	grid-column: 1 / -1;
}

@media (max-width: 700px) {
	.n2-formular {
		grid-template-columns: 1fr;
	}
}

.n2-chip {
	display: inline-flex;
	align-items: center;
	gap: 6px;
	padding: 1px 10px;
	border-radius: var(--border-radius-pill);
	font-size: 0.85em;
	font-weight: 600;
	white-space: nowrap;
	background: var(--color-background-dark);
	color: var(--color-main-text);
}

.n2-chip--umgesetzt,
.n2-chip--erledigt {
	background: color-mix(in srgb, var(--color-success) 16%, transparent);
	color: var(--color-success-text, var(--color-success));
}

.n2-chip--in_arbeit,
.n2-chip--knapp {
	background: color-mix(in srgb, var(--color-warning) 20%, transparent);
	color: var(--color-warning-text, var(--color-warning));
}

.n2-chip--offen,
.n2-chip--ueber {
	background: color-mix(in srgb, var(--color-error) 14%, transparent);
	color: var(--color-error-text, var(--color-error));
}

.n2-chip--nicht_anwendbar,
.n2-chip--ohne {
	background: var(--color-background-dark);
	color: var(--color-text-maxcontrast);
}

/* Normale Textfarbe auf leichter Tönung: --color-primary-element-text-dark ist für Text auf der kräftigen
   Primärfarbe gedacht und hatte hier nur etwa 1,1 : 1 (hell) bzw. 1,2 : 1 (dunkel). */
.n2-chip--laeuft {
	background: color-mix(in srgb, var(--color-primary-element) 14%, transparent);
	color: var(--color-main-text);
	font-variant-numeric: tabular-nums;
}

.n2-tabelle {
	width: 100%;
	border-collapse: collapse;
}

.n2-tabelle th {
	text-align: left;
	font-weight: 600;
	font-size: 0.85em;
	color: var(--color-text-maxcontrast);
	padding: 6px 10px;
	border-bottom: 1px solid var(--color-border);
}

.n2-tabelle td {
	padding: 10px;
	border-bottom: 1px solid var(--color-border);
	vertical-align: top;
	/* Nextcloud setzt in Tabellenzellen nowrap */
	white-space: normal;
	overflow-wrap: break-word;
}

/* Titel einer Zeile als Schaltfläche: per Tastatur erreichbar, sieht aus wie Text */
.n2-tabelle button.n2-titel {
	display: block;
	padding: 0;
	margin: 0;
	min-height: 0;
	border: none;
	background: none;
	text-align: start;
	font: inherit;
	font-weight: 600;
	color: var(--color-main-text);
	cursor: pointer;
	white-space: normal;
}

.n2-tabelle button.n2-titel:hover {
	text-decoration: underline;
}

/* Rahmen für Tabellen: ist der Inhaltsbereich zu schmal, wird jede Zeile zur Karte. data-spalte liefert die Beschriftung. */
.n2-rahmen {
	container-type: inline-size;
}

@container (max-width: 600px) {
	.n2-rahmen .n2-tabelle,
	.n2-rahmen .n2-tabelle tbody,
	.n2-rahmen .n2-tabelle tr,
	.n2-rahmen .n2-tabelle td {
		display: block;
	}

	.n2-rahmen .n2-tabelle thead {
		display: none;
	}

	.n2-rahmen .n2-tabelle tr {
		margin-bottom: 10px;
		padding: 10px 14px;
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius-container-large, 12px);
	}

	.n2-rahmen .n2-tabelle td {
		max-width: none;
		padding: 3px 0;
		border: 0;
	}

	.n2-rahmen .n2-tabelle td[data-spalte]::before {
		content: attr(data-spalte) ": ";
		color: var(--color-text-maxcontrast);
		font-size: 0.9em;
		font-weight: normal;
	}

	.n2-rahmen .n2-tabelle tr.n2-klickbar:hover td {
		background: none;
	}

	.n2-rahmen .n2-tabelle tr.n2-klickbar:hover {
		border-color: var(--color-primary-element);
	}
}

.n2-tabelle tr.n2-klickbar {
	cursor: pointer;
}

.n2-tabelle tr.n2-klickbar:hover td {
	background: var(--color-background-hover);
}

.n2-leer {
	padding: 32px;
	text-align: center;
	color: var(--color-text-maxcontrast);
	border: 1px dashed var(--color-border-dark);
	border-radius: var(--border-radius-container-large, 12px);
}
</style>
