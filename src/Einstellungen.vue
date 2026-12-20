<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="nis2cockpit-einstellungen">
		<!-- Zuerst die fachliche Einrichtung; oben nur eine Zeile Lizenzstatus mit Link zum Plus-Abschnitt (#plus).
		     PlusKurzstatus und PlusSeite stammen aus dem Lizenzpaket (src/lizenz, Kopie – nicht hier ändern). -->
		<PlusKurzstatus />
		<NcSettingsSection :name="t('nis2cockpit', 'Access to NIS2 Cockpit')"
			:description="t('nis2cockpit', 'Who may see and edit the cockpit. Without groups, only administrators have access. Incidents and risks are confidential – keep the groups small.')">
			<NcNoteCard v-if="fehler" type="error" :text="fehler" />
			<template v-if="geladen && plaetze.grenze">
				<p class="n2-plaetze" data-test="plaetze">
					{{ t('nis2cockpit', '{used} of {limit} people with a role', { used: plaetze.genutzt, limit: plaetze.grenze }) }}
					<span class="n2-dezent">{{ t('nis2cockpit', 'Members of the editing groups count, each person once. Read-only access does not count.') }}</span>
				</p>
				<NcNoteCard v-if="plaetze.ueberschritten" type="warning" data-test="plaetze-ueberschritten">
					{{ t('nis2cockpit', 'More people have a role than your Plus plan allows. Nothing is blocked, but no more people can be added. Remove people from the editing groups or choose a larger plan.') }}
				</NcNoteCard>
			</template>
			<div v-if="geladen" class="n2-gruppen">
				<NcSelect v-model="bearbeiten"
					:options="gruppen"
					:input-label="t('nis2cockpit', 'Groups that may edit')"
					:multiple="true"
					label="name" />
				<NcSelect v-model="lesen"
					:options="gruppen"
					:input-label="t('nis2cockpit', 'Groups that may only read (for example management)')"
					:multiple="true"
					label="name" />
				<div>
					<NcButton variant="primary"
						:disabled="speichern"
						data-test="speichern"
						@click="sichern">
						{{ t('nis2cockpit', 'Save') }}
					</NcButton>
				</div>
			</div>
		</NcSettingsSection>
		<PlusSeite />
	</div>
</template>

<script setup lang="ts">
import axios from '@nextcloud/axios'
import { showSuccess } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import { confirmPassword } from '@nextcloud/password-confirmation'
import { generateUrl } from '@nextcloud/router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcSettingsSection from '@nextcloud/vue/components/NcSettingsSection'
import { onMounted, ref } from 'vue'
import { fehlerText } from './cockpit/api.ts'
import PlusKurzstatus from './lizenz/PlusKurzstatus.vue'
import PlusSeite from './lizenz/PlusSeite.vue'
import { beiPlusWechsel } from './lizenz/plusWechsel.ts'

type Gruppe = { id: string, name: string }
/** grenze: null = Plus aus (keine Grenze), 0 = unbegrenzt */
type Plaetze = { genutzt: number, grenze: number | null, ueberschritten: boolean }
type Stand = { bearbeiten: string[], lesen: string[], gruppen: Gruppe[], plaetze: Plaetze }

const gruppen = ref<Gruppe[]>([])
const bearbeiten = ref<Gruppe[]>([])
const lesen = ref<Gruppe[]>([])
const plaetze = ref<Plaetze>({ genutzt: 0, grenze: null, ueberschritten: false })
const geladen = ref(false)
const speichern = ref(false)
const fehler = ref('')
const adresse = generateUrl('/apps/nis2cockpit/einstellungen')

function waehlen(ids: string[]): Gruppe[] {
	return ids.map((id) => gruppen.value.find((g) => g.id === id) ?? { id, name: id })
}

function uebernehmen(r: Stand) {
	gruppen.value = r.gruppen
	bearbeiten.value = waehlen(r.bearbeiten)
	lesen.value = waehlen(r.lesen)
	plaetze.value = r.plaetze ?? { genutzt: 0, grenze: null, ueberschritten: false }
}

async function sichern() {
	speichern.value = true
	fehler.value = ''
	try {
		await confirmPassword()
		const r = await axios.put<Stand>(adresse + '/gruppen', { bearbeiten: bearbeiten.value.map((g) => g.id), lesen: lesen.value.map((g) => g.id) })
		uebernehmen(r.data)
		showSuccess(t('nis2cockpit', 'Saved'))
	} catch (e) {
		fehler.value = fehlerText(e)
	} finally {
		speichern.value = false
	}
}

onMounted(async () => {
	try {
		uebernehmen((await axios.get<Stand>(adresse)).data)
		geladen.value = true
	} catch (e) {
		fehler.value = fehlerText(e)
	}
})
// Test gestartet oder Plan gewechselt (Plus-Abschnitt weiter unten): nur die Personengrenze neu holen,
// noch nicht gespeicherte Gruppenauswahl bleibt stehen
beiPlusWechsel(async () => {
	try {
		const r = (await axios.get<Stand>(adresse)).data
		plaetze.value = r.plaetze ?? { genutzt: 0, grenze: null, ueberschritten: false }
	} catch {
		// Anzeige bleibt beim bisherigen Stand
	}
})
</script>

<style scoped>
.n2-gruppen {
	display: flex;
	flex-direction: column;
	gap: 12px;
	max-width: 560px;
}

.n2-plaetze {
	display: flex;
	flex-direction: column;
	gap: 2px;
	margin-bottom: 12px;
	font-weight: bold;
}

.n2-dezent {
	color: var(--color-text-maxcontrast);
	font-weight: normal;
}
</style>
