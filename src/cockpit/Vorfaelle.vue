<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div>
		<VorfallAnsicht v-if="aktuell"
			:vorfall="aktuell"
			@geaendert="ersetzen"
			@geloescht="geloescht" />
		<template v-else>
			<div class="n2-kopf">
				<div>
					<h2>{{ t('nis2cockpit', 'Incidents') }}</h2>
					<p>{{ t('nis2cockpit', 'Incident clock for security incidents and data breaches. The deadlines come from the selected profile.') }}</p>
				</div>
				<div v-if="stand?.darf_bearbeiten" class="n2-knoepfe">
					<NcButton variant="primary" @click="neuOffen = true">
						{{ t('nis2cockpit', 'Record incident') }}
					</NcButton>
				</div>
			</div>

			<NcLoadingIcon v-if="laden" :size="32" />
			<NcNoteCard v-else-if="fehler" type="error" :text="fehler" />
			<div v-else-if="!liste.length" class="n2-leer">
				{{ t('nis2cockpit', 'No incidents recorded. When something happens, start the clock here – it shows which report is due when.') }}
			</div>
			<!-- Schmaler Inhaltsbereich (Container Query): jede Zeile wird zur Karte mit Titel und Frist oben. -->
			<div v-else class="n2-vfliste">
				<table class="n2-tabelle">
					<thead>
						<tr>
							<th>{{ t('nis2cockpit', 'Incident') }}</th>
							<th>{{ t('nis2cockpit', 'Aware since') }}</th>
							<th>{{ t('nis2cockpit', 'Next deadline') }}</th>
							<th>{{ t('nis2cockpit', 'Status') }}</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="v in liste"
							:key="v.id"
							class="n2-klickbar"
							data-test="vorfall-zeile"
							@click="gehe('vorfaelle', v.id)">
							<td class="n2-vfliste__titel">
								<a :href="'#/vorfaelle/' + v.id" class="n2-vfliste__link" @click.stop>{{ v.titel }}</a>
								<div class="n2-leise n2-klein">
									{{ artText(v.art) }} · {{ v.profil_titel }}
								</div>
							</td>
							<td class="n2-vfliste__kenntnis">
								<span class="n2-vfliste__breit n2-zahl">{{ zeit(v.kenntnis) }}</span>
								<span class="n2-vfliste__schmal n2-leise n2-klein">{{ t('nis2cockpit', 'Aware since {zeit}', { zeit: zeit(v.kenntnis) }) }}</span>
							</td>
							<td class="n2-vfliste__frist">
								<span v-if="v.naechste" class="n2-frist" data-test="frist">
									<span class="n2-chip" :class="'n2-chip--' + (v.naechste.ueberfaellig ? 'ueber' : 'laeuft')">
										<NcIconSvgWrapper :svg="ICONS.vorfall" :size="16" inline />
										{{ restText(v.naechste.faellig, uhr) }}
									</span>
									<span class="n2-leise n2-klein n2-zahl">{{ t('nis2cockpit', 'due {zeit}', { zeit: zeit(v.naechste.faellig) }) }}</span>
								</span>
								<span v-else class="n2-leise">–</span>
							</td>
							<td class="n2-vfliste__status">
								<span class="n2-chip" :class="v.status === 'offen' ? 'n2-chip--knapp' : 'n2-chip--erledigt'">
									{{ v.status === 'offen' ? t('nis2cockpit', 'open') : t('nis2cockpit', 'closed') }}
								</span>
							</td>
						</tr>
					</tbody>
				</table>
			</div>
		</template>

		<NcDialog v-if="neuOffen"
			:name="t('nis2cockpit', 'Record incident')"
			size="large"
			@closing="schliessen">
			<form class="n2-formular" @submit.prevent="anlegen">
				<div class="n2-breit">
					<NcRadioGroup v-model="neu.art" :label="t('nis2cockpit', 'Type')">
						<NcRadioGroupButton value="nis2" :label="t('nis2cockpit', 'Security incident')" />
						<NcRadioGroupButton value="datenpanne" :label="t('nis2cockpit', 'Data breach (GDPR)')" :disabled="!hat('datenpanne')" />
					</NcRadioGroup>
					<PlusHinweis v-if="neu.art === 'nis2'" funktion="datenpanne" :text="t('nis2cockpit', 'With Plus, the cockpit also runs the 72-hour clock for personal data breaches.')" />
				</div>
				<NcTextField v-model="neu.titel"
					class="n2-breit"
					:label="t('nis2cockpit', 'Short title')"
					:maxlength="200"
					required />
				<NcDateTimePickerNative id="n2-kenntnis"
					v-model="neu.kenntnis"
					type="datetime-local"
					:label="t('nis2cockpit', 'Aware since')" />
				<NcSelect v-model="neu.profil"
					:options="profilOptionen"
					:input-label="t('nis2cockpit', 'Deadline profile')"
					:clearable="false"
					label="label" />
				<NcTextArea v-model="neu.beschreibung"
					class="n2-breit"
					:label="t('nis2cockpit', 'What happened? (internal)')"
					:maxlength="20000"
					resize="vertical" />
				<p class="n2-breit n2-leise n2-klein">
					{{ t('nis2cockpit', 'The deadlines run from the moment you became aware. Whether the incident is significant and must be reported is your own assessment – you can record it in the next step.') }}
				</p>
				<PlusHinweis class="n2-breit" funktion="fristprofile" :text="t('nis2cockpit', 'With Plus you get maintained country profiles (for example Germany and Austria) with reporting aids and the official reporting channel.')" />
				<NcNoteCard v-if="neuFehler"
					class="n2-breit"
					type="error"
					:text="neuFehler" />
			</form>
			<template #actions>
				<NcButton @click="schliessen">
					{{ t('nis2cockpit', 'Cancel') }}
				</NcButton>
				<NcButton variant="primary" :disabled="!neu.titel.trim() || !neu.profil || speichern" @click="anlegen">
					{{ t('nis2cockpit', 'Start clock') }}
				</NcButton>
			</template>
		</NcDialog>
	</div>
</template>

<script setup lang="ts">
import { translate as t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDateTimePickerNative from '@nextcloud/vue/components/NcDateTimePickerNative'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcRadioGroup from '@nextcloud/vue/components/NcRadioGroup'
import NcRadioGroupButton from '@nextcloud/vue/components/NcRadioGroupButton'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { computed, onMounted, ref, watch } from 'vue'
import { usePlus } from '../lizenz/usePlus.ts'
import { fehlerText, holen, senden } from './api.ts'
import { ICONS } from './icons.ts'
import PlusHinweis from './PlusHinweis.vue'
import { gehe, stand, standLaden, useUhr } from './store.ts'
import { artText, restText, zeit } from './texte.ts'
import type { Vorfall, VorfallArt, VorfallZeile } from './typen.ts'
import { alsSekunden } from './uhr.ts'
import VorfallAnsicht from './VorfallAnsicht.vue'

const props = defineProps<{ id: number | null }>()
const uhr = useUhr()
const { hat } = usePlus()
const liste = ref<VorfallZeile[]>([])
const laden = ref(true)
const fehler = ref('')
const neuOffen = ref(props.id === 0)
const speichern = ref(false)
const neuFehler = ref('')

type Option = { id: string, label: string }
const neu = ref<{ art: VorfallArt, titel: string, kenntnis: Date, profil: Option | null, beschreibung: string }>(leer())

// Die Liste enthält nur kurze Zeilen; der geöffnete Vorfall wird einzeln geladen
const aktuell = ref<Vorfall | null>(null)

function zeileAus(v: Vorfall): VorfallZeile {
	return { id: v.id, art: v.art, titel: v.titel, kenntnis: v.kenntnis, einschaetzung: v.einschaetzung, status: v.status, profil_titel: v.profil?.titel ?? '', naechste: v.naechste, erstellt: v.erstellt, geaendert: v.geaendert }
}

watch(() => props.id, async (id) => {
	if (!id) {
		aktuell.value = null
		return
	}
	if (aktuell.value?.id === id) {
		return
	}
	try {
		const v = await holen<Vorfall>(`/api/vorfaelle/${id}`)
		if (props.id === id) {
			aktuell.value = v
		}
	} catch (e) {
		aktuell.value = null
		fehler.value = fehlerText(e)
	}
}, { immediate: true })
const profilOptionen = computed<Option[]>(() => (stand.value?.profile[neu.value.art] ?? []).map((p) => ({ id: p.id, label: p.titel })))

function leer() {
	return { art: 'nis2' as VorfallArt, titel: '', kenntnis: new Date(), profil: null, beschreibung: '' }
}

function vorschlag() {
	const id = stand.value?.vorschlag[neu.value.art]
	neu.value.profil = profilOptionen.value.find((o) => o.id === id) ?? profilOptionen.value[0] ?? null
}

watch(() => neu.value.art, vorschlag)
watch(neuOffen, (o) => {
	if (o) {
		neu.value = leer()
		vorschlag()
	}
}, { immediate: true })
watch(() => props.id, (id) => {
	if (id === 0) {
		neuOffen.value = true
	}
})

function schliessen() {
	neuOffen.value = false
	neuFehler.value = ''
	if (props.id === 0) {
		gehe('vorfaelle')
	}
}

async function anlegen() {
	if (!neu.value.profil || !neu.value.titel.trim()) {
		return
	}
	speichern.value = true
	neuFehler.value = ''
	try {
		const v = await senden<Vorfall>('post', '/api/vorfaelle', {
			art: neu.value.art,
			titel: neu.value.titel,
			beschreibung: neu.value.beschreibung,
			kenntnis: alsSekunden(neu.value.kenntnis),
			profil: neu.value.profil.id,
		})
		liste.value.unshift(zeileAus(v))
		aktuell.value = v
		neuOffen.value = false
		gehe('vorfaelle', v.id)
		standLaden()
	} catch (e) {
		neuFehler.value = fehlerText(e)
	} finally {
		speichern.value = false
	}
}

function ersetzen(v: Vorfall) {
	const i = liste.value.findIndex((x) => x.id === v.id)
	if (i >= 0) {
		liste.value[i] = zeileAus(v)
	}
	aktuell.value = v
	standLaden()
}

function geloescht(id: number) {
	liste.value = liste.value.filter((v) => v.id !== id)
	aktuell.value = null
	gehe('vorfaelle')
	standLaden()
}

onMounted(async () => {
	try {
		liste.value = await holen<VorfallZeile[]>('/api/vorfaelle')
	} catch (e) {
		fehler.value = fehlerText(e)
	} finally {
		laden.value = false
	}
})
</script>

<style scoped>
.n2-zahl {
	font-variant-numeric: tabular-nums;
	white-space: nowrap;
}

.n2-vfliste {
	container-type: inline-size;
}

/* Nextcloud setzt in Tabellenzellen nowrap; lange Titel sollen umbrechen */
.n2-vfliste__titel {
	white-space: normal;
}

.n2-vfliste__link {
	font-weight: 700;
	color: var(--color-main-text);
	overflow-wrap: anywhere;
}

.n2-vfliste__link:hover {
	text-decoration: underline;
}

.n2-frist {
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: 2px;
}

.n2-vfliste__schmal {
	display: none;
}

/* Kartenansicht, sobald die vier Spalten nicht mehr nebeneinander passen */
@container (max-width: 600px) {
	.n2-tabelle,
	.n2-tabelle tbody,
	.n2-tabelle td {
		display: block;
	}

	.n2-tabelle thead {
		display: none;
	}

	.n2-tabelle tr {
		display: grid;
		grid-template-columns: minmax(0, 1fr) auto;
		grid-template-areas:
			'titel status'
			'frist frist'
			'kenntnis kenntnis';
		gap: 6px 12px;
		margin-bottom: 10px;
		padding: 12px 14px;
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius-container-large, 12px);
	}

	.n2-tabelle td {
		padding: 0;
		border: 0;
	}

	.n2-tabelle tr.n2-klickbar:hover td {
		background: none;
	}

	.n2-tabelle tr.n2-klickbar:hover {
		border-color: var(--color-primary-element);
	}

	.n2-vfliste__titel {
		grid-area: titel;
		min-width: 0;
	}

	.n2-vfliste__status {
		grid-area: status;
	}

	.n2-vfliste__frist {
		grid-area: frist;
	}

	.n2-vfliste__kenntnis {
		grid-area: kenntnis;
	}

	.n2-frist {
		flex-direction: row;
		flex-wrap: wrap;
		align-items: center;
		gap: 4px 10px;
	}

	.n2-vfliste__breit {
		display: none;
	}

	.n2-vfliste__schmal {
		display: inline;
	}
}
</style>
