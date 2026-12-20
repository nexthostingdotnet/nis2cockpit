<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div>
		<div class="n2-kopf">
			<div>
				<h2>{{ t('nis2cockpit', 'Measures') }}</h2>
				<p>{{ t('nis2cockpit', 'Your risk management measures with owner, due date and evidence.') }}</p>
			</div>
			<div class="n2-knoepfe">
				<NcSelect v-model="filter"
					class="n2-filter"
					:options="filterOptionen"
					:aria-label-combobox="t('nis2cockpit', 'Filter')"
					:clearable="false"
					label="label" />
				<NcButton v-if="darf && hat('katalog')" @click="katalogOeffnen">
					{{ t('nis2cockpit', 'From catalogue') }}
				</NcButton>
				<NcButton v-if="darf" variant="primary" @click="oeffnen(null)">
					{{ t('nis2cockpit', 'New measure') }}
				</NcButton>
			</div>
		</div>
		<PlusHinweis funktion="katalog" :text="t('nis2cockpit', 'With Plus you can take over measures from a maintained catalogue – sorted by the ten areas, with typical evidence.')" />

		<NcLoadingIcon v-if="laden" :size="32" />
		<NcNoteCard v-else-if="fehler" type="error" :text="fehler" />
		<div v-else-if="!liste.length" class="n2-leer">
			{{ t('nis2cockpit', 'No measures yet. Start with the measures you already have in place – that is often more than you think.') }}
		</div>
		<template v-else>
			<section v-for="g in gruppen" :key="g.id" class="n2-gruppe">
				<h3>
					<span>{{ g.name }}</span>
					<span class="n2-leise n2-klein">{{ g.umgesetzt }}/{{ g.liste.length }}</span>
				</h3>
				<ul class="n2-karten">
					<li v-for="m in g.liste" :key="m.id">
						<button type="button"
							class="n2-mkarte"
							data-test="massnahme"
							@click="oeffnen(m)">
							<span class="n2-mkarte__titel">
								<strong>{{ m.titel }}</strong>
								<span class="n2-chip" :class="'n2-chip--' + m.status">{{ statusText(m.status) }}</span>
							</span>
							<span class="n2-mkarte__info n2-leise n2-klein">
								<span v-if="m.verantwortlich_name">{{ m.verantwortlich_name }}</span>
								<span v-if="m.faellig" :class="{ 'n2-rot': ueberfaellig(m) }">
									{{ m.verantwortlich_name ? ' · ' : '' }}{{ t('nis2cockpit', 'due {tag}', { tag: tag(m.faellig) }) }}
								</span>
								<span v-if="m.katalog_id"> · {{ t('nis2cockpit', 'from catalogue') }}</span>
							</span>
						</button>
					</li>
				</ul>
			</section>
		</template>

		<NcDialog v-if="form"
			:name="form.id ? t('nis2cockpit', 'Edit measure') : t('nis2cockpit', 'New measure')"
			size="large"
			@closing="form = null">
			<div class="n2-formular">
				<NcTextField v-model="form.titel"
					class="n2-breit"
					:label="t('nis2cockpit', 'Measure')"
					:maxlength="200"
					:disabled="!darf" />
				<NcSelect v-model="form.bereich"
					:options="bereichOptionen"
					:input-label="t('nis2cockpit', 'Area')"
					:clearable="false"
					:disabled="!darf"
					label="label" />
				<NcSelect v-model="form.status"
					:options="statusOptionen"
					:input-label="t('nis2cockpit', 'Status')"
					:clearable="false"
					:disabled="!darf"
					label="label" />
				<NcTextField v-model="form.verantwortlich" :label="t('nis2cockpit', 'Owner (user ID, optional)')" :disabled="!darf" />
				<NcDateTimePickerNative id="n2-faellig"
					v-model="form.faellig"
					type="date"
					:label="t('nis2cockpit', 'Due date (optional)')"
					:disabled="!darf" />
				<NcTextArea v-model="form.beschreibung"
					class="n2-breit"
					:label="t('nis2cockpit', 'Description')"
					:maxlength="10000"
					resize="vertical"
					:disabled="!darf" />
				<NcTextArea v-model="form.nachweis"
					class="n2-breit"
					:label="t('nis2cockpit', 'Evidence (where is it documented?)')"
					:maxlength="10000"
					resize="vertical"
					:disabled="!darf" />
			</div>
			<NcNoteCard v-if="formFehler" type="error" :text="formFehler" />
			<template v-if="darf" #actions>
				<NcButton v-if="form.id" variant="error" @click="loeschen">
					{{ t('nis2cockpit', 'Delete') }}
				</NcButton>
				<NcButton variant="primary" :disabled="speichern || !form.titel.trim()" @click="sichern">
					{{ t('nis2cockpit', 'Save') }}
				</NcButton>
			</template>
		</NcDialog>

		<NcDialog v-if="katalog"
			:name="t('nis2cockpit', 'Catalogue of measures')"
			size="large"
			@closing="katalog = null">
			<p class="n2-leise n2-klein">
				{{ katalog.hinweis }}
			</p>
			<p v-if="katalog.stand" class="n2-leise n2-klein">
				{{ t('nis2cockpit', 'Version {v} of {stand}', { v: katalog.version ?? '', stand: tag(katalog.stand) }) }}
			</p>
			<NcEmptyContent v-if="!katalog.massnahmen.length" :name="t('nis2cockpit', 'The catalogue has not been fetched yet. Use “Fetch maintained content now” on the Organisation page.')" />
			<section v-for="(name, id) in stand?.bereiche" :key="id">
				<template v-if="katalog.massnahmen.some((k) => k.bereich === id)">
					<h4 class="n2-katalog__bereich">
						{{ name }}
					</h4>
					<label v-for="k in katalog.massnahmen.filter((x) => x.bereich === id)"
						:key="k.id"
						class="n2-katalog__eintrag"
						:class="{ 'n2-katalog__eintrag--da': k.uebernommen }">
						<input v-model="auswahl"
							type="checkbox"
							:value="k.id"
							:disabled="k.uebernommen">
						<span>
							<strong>{{ k.titel }}</strong>
							<span v-if="k.uebernommen" class="n2-leise"> · {{ t('nis2cockpit', 'already taken over') }}</span>
							<br>
							<span class="n2-klein">{{ k.beschreibung }}</span>
							<br v-if="k.norm">
							<span v-if="k.norm" class="n2-leise n2-klein">{{ k.norm }}</span>
						</span>
					</label>
				</template>
			</section>
			<template #actions>
				<NcButton variant="primary" :disabled="!auswahl.length || speichern" @click="uebernehmen">
					{{ t('nis2cockpit', 'Take over {n}', { n: auswahl.length }) }}
				</NcButton>
			</template>
		</NcDialog>
	</div>
</template>

<script setup lang="ts">
import { showConfirmation, showSuccess } from '@nextcloud/dialogs'
import { translate as t, translatePlural as n } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDateTimePickerNative from '@nextcloud/vue/components/NcDateTimePickerNative'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { computed, onMounted, ref } from 'vue'
import { usePlus } from '../lizenz/usePlus.ts'
import { fehlerText, holen, senden } from './api.ts'
import PlusHinweis from './PlusHinweis.vue'
import { stand, standLaden } from './store.ts'
import { STATUS, statusText, tag } from './texte.ts'
import type { KatalogEintrag, Massnahme, MassnahmeStatus } from './typen.ts'

type Option = { id: string, label: string }
interface Form { id: number | null, titel: string, bereich: Option, status: Option, verantwortlich: string, faellig: Date | null, beschreibung: string, nachweis: string }

const { hat } = usePlus()
const darf = computed(() => stand.value?.darf_bearbeiten ?? false)
const liste = ref<Massnahme[]>([])
const laden = ref(true)
const fehler = ref('')
const form = ref<Form | null>(null)
const formFehler = ref('')
const speichern = ref(false)
const katalog = ref<{ hinweis: string, version: number | null, stand: string | null, massnahmen: KatalogEintrag[] } | null>(null)
const auswahl = ref<string[]>([])

const bereichOptionen = computed<Option[]>(() => Object.entries(stand.value?.bereiche ?? {}).map(([id, label]) => ({ id, label })))
const statusOptionen: Option[] = STATUS.map((s) => ({ id: s, label: statusText(s) }))
const filterOptionen: Option[] = [{ id: 'alle', label: t('nis2cockpit', 'All measures') }, { id: 'offen', label: t('nis2cockpit', 'Not yet implemented') }, { id: 'ueber', label: t('nis2cockpit', 'Overdue') }]
const filter = ref<Option>(filterOptionen[0]!)
const heute = new Date().toISOString().slice(0, 10)

function ueberfaellig(m: Massnahme): boolean {
	return m.faellig !== null && m.faellig < heute && (m.status === 'offen' || m.status === 'in_arbeit')
}

const gruppen = computed(() => bereichOptionen.value.map((b) => {
	const alle = liste.value.filter((m) => m.bereich === b.id)
	const sichtbar = alle.filter((m) => filter.value.id === 'alle'
		|| (filter.value.id === 'offen' && (m.status === 'offen' || m.status === 'in_arbeit'))
		|| (filter.value.id === 'ueber' && ueberfaellig(m)))
	return { id: b.id, name: b.label, liste: sichtbar, umgesetzt: alle.filter((m) => m.status === 'umgesetzt').length }
}).filter((g) => g.liste.length))

function oeffnen(m: Massnahme | null) {
	formFehler.value = ''
	form.value = {
		id: m?.id ?? null,
		titel: m?.titel ?? '',
		bereich: bereichOptionen.value.find((b) => b.id === (m?.bereich ?? 'b1'))!,
		status: statusOptionen.find((s) => s.id === (m?.status ?? 'offen'))!,
		verantwortlich: m?.verantwortlich ?? '',
		faellig: m?.faellig ? new Date(m.faellig + 'T12:00:00') : null,
		beschreibung: m?.beschreibung ?? '',
		nachweis: m?.nachweis ?? '',
	}
}

function isoTag(d: Date | null): string | null {
	if (!d || Number.isNaN(d.getTime())) {
		return null
	}
	return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

async function sichern() {
	const f = form.value!
	speichern.value = true
	formFehler.value = ''
	const daten = {
		titel: f.titel,
		bereich: f.bereich.id,
		status: f.status.id as MassnahmeStatus,
		verantwortlich: f.verantwortlich.trim() || null,
		faellig: isoTag(f.faellig),
		beschreibung: f.beschreibung,
		nachweis: f.nachweis,
	}
	try {
		if (f.id) {
			const neu = await senden<Massnahme>('put', `/api/massnahmen/${f.id}`, daten)
			liste.value = liste.value.map((m) => m.id === neu.id ? neu : m)
		} else {
			liste.value.push(await senden<Massnahme>('post', '/api/massnahmen', daten))
		}
		form.value = null
		standLaden()
	} catch (e) {
		formFehler.value = fehlerText(e)
	} finally {
		speichern.value = false
	}
}

async function loeschen() {
	const f = form.value!
	if (!await showConfirmation({ name: t('nis2cockpit', 'Delete measure'), text: f.titel, labelConfirm: t('nis2cockpit', 'Delete'), labelReject: t('nis2cockpit', 'Cancel'), severity: 'error' })) {
		return
	}
	try {
		await senden('delete', `/api/massnahmen/${f.id}`)
		liste.value = liste.value.filter((m) => m.id !== f.id)
		form.value = null
		standLaden()
	} catch (e) {
		formFehler.value = fehlerText(e)
	}
}

async function katalogOeffnen() {
	auswahl.value = []
	try {
		katalog.value = await holen('/api/katalog')
	} catch (e) {
		fehler.value = fehlerText(e)
	}
}

async function uebernehmen() {
	speichern.value = true
	try {
		const r = await senden<{ neu: number }>('post', '/api/katalog/uebernehmen', { ids: auswahl.value })
		showSuccess(n('nis2cockpit', '%n measure taken over', '%n measures taken over', r.neu))
		katalog.value = null
		await laden2()
		standLaden()
	} catch (e) {
		fehler.value = fehlerText(e)
	} finally {
		speichern.value = false
	}
}

async function laden2() {
	liste.value = await holen<Massnahme[]>('/api/massnahmen')
}

onMounted(async () => {
	try {
		await laden2()
	} catch (e) {
		fehler.value = fehlerText(e)
	} finally {
		laden.value = false
	}
})
</script>

<style scoped>
.n2-filter {
	min-width: 220px;
}

.n2-gruppe {
	margin-bottom: 24px;
}

.n2-gruppe h3 {
	display: flex;
	justify-content: space-between;
	align-items: baseline;
	gap: 12px;
	font-size: 15px;
	font-weight: 700;
	margin: 0 0 8px;
	padding-bottom: 6px;
	border-bottom: 1px solid var(--color-border);
}

.n2-karten {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr));
	gap: 10px;
}

/* Schaltfläche statt Listeneintrag: per Tab erreichbar, Enter/Leertaste öffnen den Dialog.
   Die Nextcloud-Grundregeln für button werden hier zurückgesetzt. */
.n2-mkarte {
	display: block;
	width: 100%;
	height: 100%;
	min-height: 0;
	margin: 0;
	padding: 12px 14px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-container-large, 12px);
	cursor: pointer;
	background: var(--color-main-background);
	color: var(--color-main-text);
	font: inherit;
	font-weight: normal;
	text-align: start;
	white-space: normal;
}

.n2-mkarte:hover {
	border-color: var(--color-primary-element);
	background: var(--color-main-background);
}

.n2-mkarte:focus-visible {
	outline: 2px solid var(--color-main-text);
	outline-offset: 2px;
	box-shadow: none;
}

.n2-mkarte__info {
	display: block;
}

.n2-mkarte__titel {
	display: flex;
	justify-content: space-between;
	align-items: flex-start;
	gap: 10px;
	margin-bottom: 4px;
}

.n2-rot {
	color: var(--color-error-text, var(--color-error));
	font-weight: 600;
}

.n2-katalog__bereich {
	margin: 18px 0 6px;
	font-weight: 700;
}

.n2-katalog__eintrag {
	display: flex;
	gap: 12px;
	align-items: flex-start;
	padding: 8px 10px;
	border-radius: var(--border-radius-large);
	cursor: pointer;
}

.n2-katalog__eintrag:hover {
	background: var(--color-background-hover);
}

.n2-katalog__eintrag input {
	margin-top: 4px;
}

.n2-katalog__eintrag--da {
	opacity: 0.6;
	cursor: default;
}
</style>
