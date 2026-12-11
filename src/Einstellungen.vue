<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="nis2cockpit-einstellungen">
		<!-- Plus-Abschnitt aus dem Lizenzpaket (src/lizenz, Kopie – nicht hier ändern). -->
		<PlusSeite />
		<NcSettingsSection :name="t('nis2cockpit', 'Access to the NIS2 cockpit')"
			:description="t('nis2cockpit', 'Who may see and edit the cockpit. Without groups, only administrators have access. Incidents and risks are confidential – keep the groups small.')">
			<NcNoteCard v-if="fehler" type="error" :text="fehler" />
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
					<NcButton variant="primary" :disabled="speichern" @click="sichern">
						{{ t('nis2cockpit', 'Save') }}
					</NcButton>
				</div>
			</div>
		</NcSettingsSection>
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
import PlusSeite from './lizenz/PlusSeite.vue'

type Gruppe = { id: string, name: string }

const gruppen = ref<Gruppe[]>([])
const bearbeiten = ref<Gruppe[]>([])
const lesen = ref<Gruppe[]>([])
const geladen = ref(false)
const speichern = ref(false)
const fehler = ref('')
const adresse = generateUrl('/apps/nis2cockpit/einstellungen')

function waehlen(ids: string[]): Gruppe[] {
	return ids.map((id) => gruppen.value.find((g) => g.id === id) ?? { id, name: id })
}

async function sichern() {
	speichern.value = true
	fehler.value = ''
	try {
		await confirmPassword()
		await axios.put(adresse + '/gruppen', { bearbeiten: bearbeiten.value.map((g) => g.id), lesen: lesen.value.map((g) => g.id) })
		showSuccess(t('nis2cockpit', 'Saved'))
	} catch (e) {
		fehler.value = fehlerText(e)
	} finally {
		speichern.value = false
	}
}

onMounted(async () => {
	try {
		const r = (await axios.get<{ bearbeiten: string[], lesen: string[], gruppen: Gruppe[] }>(adresse)).data
		gruppen.value = r.gruppen
		bearbeiten.value = waehlen(r.bearbeiten)
		lesen.value = waehlen(r.lesen)
		geladen.value = true
	} catch (e) {
		fehler.value = fehlerText(e)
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
</style>
