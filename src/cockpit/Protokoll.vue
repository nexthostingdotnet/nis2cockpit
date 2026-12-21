<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div>
		<div class="n2-kopf">
			<div>
				<h2>{{ t('nis2cockpit', 'Activity log') }}</h2>
				<p>{{ t('nis2cockpit', 'Who changed what and when, newest first. Entries cannot be edited or deleted in the app.') }}</p>
			</div>
		</div>
		<NcLoadingIcon v-if="laden" :size="32" />
		<NcNoteCard v-else-if="fehler" type="error" :text="fehler" />
		<div v-else-if="!liste.length" class="n2-leer">
			{{ t('nis2cockpit', 'Nothing recorded yet.') }}
		</div>
		<div v-else class="n2-rahmen">
			<table class="n2-tabelle">
				<thead>
					<tr>
						<th>{{ t('nis2cockpit', 'Time') }}</th>
						<th>{{ t('nis2cockpit', 'User') }}</th>
						<th>{{ t('nis2cockpit', 'Area') }}</th>
						<th>{{ t('nis2cockpit', 'Action') }}</th>
						<th>{{ t('nis2cockpit', 'Detail') }}</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="e in liste" :key="e.id">
						<td class="n2-zeit">
							{{ zeit(e.zeit) }}
						</td>
						<td :data-spalte="t('nis2cockpit', 'User')">
							{{ e.nutzer ?? '–' }}
						</td>
						<td :data-spalte="t('nis2cockpit', 'Area')">
							{{ bereichText(e.objekt, objektText(e.objekt), e.objekt_id, e.notiz) }}
						</td>
						<td :data-spalte="t('nis2cockpit', 'Action')">
							{{ aktionText(e.aktion) }}
						</td>
						<td class="n2-leise n2-klein n2-detail">
							{{ notizText(e.objekt, e.aktion, e.notiz) }}
						</td>
					</tr>
				</tbody>
			</table>
		</div>
		<div v-if="!laden && mehr" class="n2-mehr">
			<NcButton :disabled="ladenMehr" @click="aeltere">
				{{ t('nis2cockpit', 'Show older entries') }}
			</NcButton>
		</div>
	</div>
</template>

<script setup lang="ts">
import { translate as t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import { onMounted, ref } from 'vue'
import { fehlerText, holen } from './api.ts'
import { bereichText, notizText } from './protokollText.ts'
import { zeit } from './texte.ts'
import type { Nachweis } from './typen.ts'

const liste = ref<Nachweis[]>([])
const laden = ref(true)
const fehler = ref('')
const mehr = ref(false)
const ladenMehr = ref(false)
/** so viele Einträge liefert der Server je Seite */
const SEITE = 500

async function seite(vor: number | null): Promise<Nachweis[]> {
	const neu = await holen<Nachweis[]>('/api/protokoll' + (vor === null ? '' : '?vor=' + vor))
	mehr.value = neu.length >= SEITE
	return neu
}

async function aeltere() {
	const letzte = liste.value[liste.value.length - 1]
	if (!letzte) {
		return
	}
	ladenMehr.value = true
	try {
		liste.value = [...liste.value, ...await seite(letzte.id)]
	} catch (e) {
		fehler.value = fehlerText(e)
	} finally {
		ladenMehr.value = false
	}
}

function objektText(o: string): string {
	return ({
		vorfall: t('nis2cockpit', 'Incident'),
		massnahme: t('nis2cockpit', 'Measure'),
		eintrag: t('nis2cockpit', 'Register'),
		handbuch: t('nis2cockpit', 'Emergency handbook'),
		bericht: t('nis2cockpit', 'Report'),
		einrichtung: t('nis2cockpit', 'Organisation'),
		einstellung: t('nis2cockpit', 'Settings'),
		export: t('nis2cockpit', 'Export'),
		punkt: t('nis2cockpit', 'Austria'),
		software: t('nis2cockpit', 'Systems and software'),
		warnung: t('nis2cockpit', 'Security warning'),
	} as Record<string, string>)[o] ?? o
}

function aktionText(a: string): string {
	if (a.startsWith('at_')) {
		return t('nis2cockpit', 'point assessed')
	}
	return ({
		angelegt: t('nis2cockpit', 'created'),
		geaendert: t('nis2cockpit', 'changed'),
		geloescht: t('nis2cockpit', 'deleted'),
		status: t('nis2cockpit', 'status changed'),
		uebernommen: t('nis2cockpit', 'taken over from catalogue'),
		schritt_erledigt: t('nis2cockpit', 'step marked as done'),
		schritt_offen: t('nis2cockpit', 'step marked as not done'),
		schritt_zeit: t('nis2cockpit', 'time of a completed step changed'),
		schritt_geaendert: t('nis2cockpit', 'details of a step changed'),
		kenntnis_bericht: t('nis2cockpit', 'management has taken note'),
		pruefung_handbuch: t('nis2cockpit', 'handbook reviewed'),
		schulung_leitung: t('nis2cockpit', 'management training recorded'),
		reihenfolge: t('nis2cockpit', 'order changed'),
		gruppen: t('nis2cockpit', 'groups changed'),
		export: t('nis2cockpit', 'data exported'),
		massnahme: t('nis2cockpit', 'measure created'),
	} as Record<string, string>)[a] ?? a
}

onMounted(async () => {
	try {
		liste.value = await seite(null)
	} catch (e) {
		fehler.value = fehlerText(e)
	} finally {
		laden.value = false
	}
})
</script>

<style scoped>
.n2-mehr {
	margin: 16px 0;
}

.n2-zeit {
	white-space: nowrap;
	font-variant-numeric: tabular-nums;
}

.n2-detail {
	max-width: 40ch;
	overflow-wrap: anywhere;
}
</style>
