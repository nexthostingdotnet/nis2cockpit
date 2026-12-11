<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div>
		<div class="n2-kopf">
			<div>
				<h2>{{ t('nis2cockpit', 'Report for management') }}</h2>
				<p>{{ t('nis2cockpit', 'One page for the managing director: status of the measures, open risks, incidents of the last twelve months and what is overdue.') }}</p>
			</div>
			<div v-if="hat('bericht')" class="n2-knoepfe">
				<NcButton variant="primary" :href="berichtUrl" target="_blank">
					{{ t('nis2cockpit', 'Open report') }}
				</NcButton>
			</div>
		</div>
		<PlusHinweis funktion="bericht" :text="t('nis2cockpit', 'With Plus you get a printable report for management, and you can record that management has taken note of it.')" />

		<section v-if="hat('bericht')" class="n2-karte">
			<h3>{{ t('nis2cockpit', 'Management has taken note') }}</h3>
			<p class="n2-leise n2-klein">
				{{ t('nis2cockpit', 'Management bodies are responsible for approving and overseeing the risk management measures. Record when the report was presented – for example in the management meeting.') }}
			</p>
			<!-- Auch die Lese-Gruppe (z. B. Geschäftsleitung) hält die Kenntnisnahme selbst fest -->
			<div class="n2-zeile">
				<NcTextField v-model="notiz" :label="t('nis2cockpit', 'Who, on which occasion (for example: managing director, meeting of 12 March)')" :maxlength="500" />
				<NcButton :disabled="!notiz.trim() || speichern" @click="vermerken">
					{{ t('nis2cockpit', 'Record') }}
				</NcButton>
			</div>
			<NcNoteCard v-if="fehler" type="error" :text="fehler" />
			<ul v-if="nachweise.length" class="n2-liste">
				<li v-for="n in nachweise" :key="n.id">
					<strong>{{ tagAusZeit(n.zeit) }}</strong> – {{ n.notiz }}
				</li>
			</ul>
			<p v-else-if="stand?.lage.bericht_kenntnis" class="n2-leise">
				{{ t('nis2cockpit', 'Last recorded on {tag}', { tag: tagAusZeit(stand.lage.bericht_kenntnis.zeit) }) }}
			</p>
			<p v-else class="n2-leise">
				{{ t('nis2cockpit', 'Not recorded yet.') }}
			</p>
		</section>
	</div>
</template>

<script setup lang="ts">
import { translate as t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { ref } from 'vue'
import { usePlus } from '../lizenz/usePlus.ts'
import { fehlerText, senden, url } from './api.ts'
import PlusHinweis from './PlusHinweis.vue'
import { stand, standLaden } from './store.ts'
import { tagAusZeit } from './texte.ts'
import type { Nachweis } from './typen.ts'

const { hat } = usePlus()
const berichtUrl = url('/bericht')
const notiz = ref('')
const speichern = ref(false)
const fehler = ref('')
const nachweise = ref<Nachweis[]>([])

async function vermerken() {
	speichern.value = true
	fehler.value = ''
	try {
		const r = await senden<{ nachweise: Nachweis[] }>('post', '/api/bericht/kenntnis', { notiz: notiz.value })
		nachweise.value = r.nachweise
		notiz.value = ''
		standLaden()
	} catch (e) {
		fehler.value = fehlerText(e)
	} finally {
		speichern.value = false
	}
}
</script>

<style scoped>
.n2-karte h3 {
	margin: 0 0 6px;
	font-size: 16px;
	font-weight: 700;
}

.n2-zeile {
	display: flex;
	gap: 8px;
	align-items: flex-end;
	margin: 12px 0;
	max-width: 760px;
}

.n2-zeile > :first-child {
	flex: 1;
}

.n2-liste {
	margin: 8px 0 0;
}

.n2-liste li {
	padding: 4px 0;
}
</style>
