<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div>
		<div class="n2-kopf">
			<div>
				<h2>{{ t('nis2cockpit', 'Register') }}</h2>
				<p>{{ t('nis2cockpit', 'Important systems, service providers in your supply chain and the risks you see.') }}</p>
			</div>
			<div v-if="darf" class="n2-knoepfe">
				<NcButton variant="primary" @click="oeffnen(null)">
					{{ neuText }}
				</NcButton>
			</div>
		</div>

		<div class="n2-reiter" role="tablist">
			<button v-for="r in REITER"
				:key="r"
				role="tab"
				:aria-selected="typ === r"
				:class="{ aktiv: typ === r }"
				@click="typ = r">
				{{ reiterText(r) }} <span class="n2-leise">{{ liste.filter((e) => e.typ === r).length }}</span>
			</button>
		</div>

		<NcLoadingIcon v-if="laden" :size="32" />
		<NcNoteCard v-else-if="fehler" type="error" :text="fehler" />
		<div v-else-if="!sichtbar.length" class="n2-leer">
			{{ leerText }}
		</div>
		<div v-else class="n2-rahmen">
			<table class="n2-tabelle">
				<thead>
					<tr>
						<th>{{ t('nis2cockpit', 'Name') }}</th>
						<th>{{ typ === 'risiko' ? t('nis2cockpit', 'Risk level') : t('nis2cockpit', 'Criticality') }}</th>
						<th>{{ t('nis2cockpit', 'Owner') }}</th>
						<th v-if="typ === 'dienstleister'">
							{{ t('nis2cockpit', 'Data processing agreement') }}
						</th>
						<th v-if="typ === 'risiko'">
							{{ t('nis2cockpit', 'Treatment') }}
						</th>
					</tr>
				</thead>
				<tbody>
					<tr v-for="e in sichtbar"
						:key="e.id"
						class="n2-klickbar"
						@click="oeffnen(e)">
						<td>
							<button type="button" class="n2-titel" @click.stop="oeffnen(e)">
								{{ e.name }}
							</button>
							<div v-if="e.beschreibung" class="n2-leise n2-klein n2-kurz">
								{{ e.beschreibung }}
							</div>
						</td>
						<td :data-spalte="typ === 'risiko' ? t('nis2cockpit', 'Risk level') : t('nis2cockpit', 'Criticality')">
							<span class="n2-stufe" :class="'n2-stufe--' + e.stufe">{{ stufeText(e.typ, e.stufe) }}</span>
						</td>
						<td :data-spalte="t('nis2cockpit', 'Owner')">
							{{ e.verantwortlich_name ?? '–' }}
						</td>
						<td v-if="typ === 'dienstleister'" :data-spalte="t('nis2cockpit', 'Data processing agreement')">
							{{ e.daten.avv === true ? '✓' : '–' }}
						</td>
						<td v-if="typ === 'risiko'" :data-spalte="t('nis2cockpit', 'Treatment')">
							{{ behandlungText(String(e.daten.behandlung ?? '')) }}
						</td>
					</tr>
				</tbody>
			</table>
		</div>

		<NcDialog v-if="form"
			:name="form.id ? t('nis2cockpit', 'Edit entry') : neuText"
			size="normal"
			@closing="form = null">
			<div class="n2-formular">
				<NcTextField v-model="form.name"
					class="n2-breit"
					:label="t('nis2cockpit', 'Name')"
					:maxlength="200"
					:disabled="!darf" />
				<NcSelect v-model="form.stufe"
					:options="stufen"
					:input-label="typ === 'risiko' ? t('nis2cockpit', 'Risk level') : t('nis2cockpit', 'Criticality')"
					:clearable="false"
					:disabled="!darf"
					label="label" />
				<NcTextField v-model="form.verantwortlich" :label="t('nis2cockpit', 'Owner (user ID, optional)')" :disabled="!darf" />
				<template v-if="typ === 'system'">
					<NcTextField v-model="form.daten.art"
						:label="t('nis2cockpit', 'Kind (for example server, application)')"
						:maxlength="200"
						:disabled="!darf" />
					<NcTextField v-model="form.daten.standort"
						:label="t('nis2cockpit', 'Location')"
						:maxlength="200"
						:disabled="!darf" />
					<NcTextArea v-model="form.daten.sicherung"
						class="n2-breit"
						:label="t('nis2cockpit', 'Backup and recovery')"
						:maxlength="500"
						:disabled="!darf" />
				</template>
				<template v-else-if="typ === 'dienstleister'">
					<NcTextArea v-model="form.daten.leistung"
						class="n2-breit"
						:label="t('nis2cockpit', 'Service provided')"
						:maxlength="500"
						:disabled="!darf" />
					<NcTextField v-model="form.daten.vertrag"
						:label="t('nis2cockpit', 'Contract')"
						:maxlength="500"
						:disabled="!darf" />
					<NcTextField v-model="form.daten.kontakt"
						:label="t('nis2cockpit', 'Contact in an emergency')"
						:maxlength="500"
						:disabled="!darf" />
					<NcCheckboxRadioSwitch v-model="form.daten.avv" :disabled="!darf">
						{{ t('nis2cockpit', 'Data processing agreement in place') }}
					</NcCheckboxRadioSwitch>
					<NcDateTimePickerNative id="n2-geprueft"
						v-model="form.geprueft"
						type="date"
						:label="t('nis2cockpit', 'Last reviewed')"
						:disabled="!darf" />
				</template>
				<template v-else>
					<NcSelect v-model="form.wahrscheinlichkeit"
						:options="skala"
						:input-label="t('nis2cockpit', 'Likelihood')"
						:clearable="false"
						:disabled="!darf"
						label="label" />
					<NcSelect v-model="form.auswirkung"
						:options="skala"
						:input-label="t('nis2cockpit', 'Impact')"
						:clearable="false"
						:disabled="!darf"
						label="label" />
					<NcSelect v-model="form.behandlung"
						class="n2-breit"
						:options="behandlungen"
						:input-label="t('nis2cockpit', 'Treatment')"
						:clearable="false"
						:disabled="!darf"
						label="label" />
				</template>
				<NcCheckboxRadioSwitch v-if="typ !== 'risiko'"
					v-model="form.daten.kritisch"
					class="n2-breit"
					:disabled="!darf">
					{{ typ === 'system' ? t('nis2cockpit', 'Critical for our services') : t('nis2cockpit', 'Critical supplier') }}
				</NcCheckboxRadioSwitch>
				<NcTextArea v-model="form.beschreibung"
					class="n2-breit"
					:label="t('nis2cockpit', 'Notes')"
					:maxlength="10000"
					resize="vertical"
					:disabled="!darf" />
			</div>
			<NcNoteCard v-if="formFehler" type="error" :text="formFehler" />
			<template v-if="darf" #actions>
				<NcButton v-if="form.id" variant="error" @click="loeschen">
					{{ t('nis2cockpit', 'Delete') }}
				</NcButton>
				<NcButton variant="primary" :disabled="speichern || !form.name.trim()" @click="sichern">
					{{ t('nis2cockpit', 'Save') }}
				</NcButton>
			</template>
		</NcDialog>
	</div>
</template>

<script setup lang="ts">
import { showConfirmation } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDateTimePickerNative from '@nextcloud/vue/components/NcDateTimePickerNative'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { computed, onMounted, ref } from 'vue'
import { fehlerText, holen, senden } from './api.ts'
import { stand, standLaden } from './store.ts'
import { stufeText } from './texte.ts'
import type { Eintrag, EintragTyp } from './typen.ts'

type Option<T = number> = { id: T, label: string }
interface Form {
	id: number | null
	name: string
	beschreibung: string
	verantwortlich: string
	stufe: Option
	daten: { art: string, standort: string, sicherung: string, leistung: string, vertrag: string, kontakt: string, avv: boolean, kritisch: boolean }
	geprueft: Date | null
	wahrscheinlichkeit: Option
	auswirkung: Option
	behandlung: Option<string>
}

const REITER: EintragTyp[] = ['system', 'dienstleister', 'risiko']
const darf = computed(() => stand.value?.darf_bearbeiten ?? false)
const typ = ref<EintragTyp>('system')
const liste = ref<Eintrag[]>([])
const laden = ref(true)
const fehler = ref('')
const form = ref<Form | null>(null)
const formFehler = ref('')
const speichern = ref(false)

const sichtbar = computed(() => liste.value.filter((e) => e.typ === typ.value).sort((a, b) => b.stufe - a.stufe || a.name.localeCompare(b.name)))
const stufen = computed<Option[]>(() => [0, 1, 2, 3].map((id) => ({ id, label: stufeText(typ.value, id) })))
const skala: Option[] = [
	{ id: 0, label: t('nis2cockpit', 'not assessed') },
	{ id: 1, label: t('nis2cockpit', 'rare') },
	{ id: 2, label: t('nis2cockpit', 'possible') },
	{ id: 3, label: t('nis2cockpit', 'likely') },
	{ id: 4, label: t('nis2cockpit', 'very likely') },
]
const behandlungen: Option<string>[] = ['', 'mindern', 'vermeiden', 'uebertragen', 'akzeptieren'].map((id) => ({ id, label: behandlungText(id) }))

const neuText = computed(() => ({ system: t('nis2cockpit', 'New system'), dienstleister: t('nis2cockpit', 'New service provider'), risiko: t('nis2cockpit', 'New risk') })[typ.value])
const leerText = computed(() => ({
	system: t('nis2cockpit', 'No systems yet. Start with the systems your most important services depend on.'),
	dienstleister: t('nis2cockpit', 'No service providers yet. List those whose failure would affect your services.'),
	risiko: t('nis2cockpit', 'No risks yet. What could stop your services – and what do you do about it?'),
})[typ.value])

function reiterText(r: EintragTyp): string {
	return { system: t('nis2cockpit', 'Systems'), dienstleister: t('nis2cockpit', 'Service providers'), risiko: t('nis2cockpit', 'Risks') }[r]
}

function behandlungText(b: string): string {
	return ({
		'': t('nis2cockpit', 'not decided'),
		mindern: t('nis2cockpit', 'reduce'),
		vermeiden: t('nis2cockpit', 'avoid'),
		uebertragen: t('nis2cockpit', 'transfer (for example insurance)'),
		akzeptieren: t('nis2cockpit', 'accept'),
	} as Record<string, string>)[b] ?? b
}

function text(e: Eintrag | null, k: string): string {
	const v = e?.daten[k]
	return typeof v === 'string' ? v : ''
}

function oeffnen(e: Eintrag | null) {
	formFehler.value = ''
	const d = e?.daten ?? {}
	const geprueft = typeof d.geprueft === 'string' ? new Date(d.geprueft + 'T12:00:00') : null
	form.value = {
		id: e?.id ?? null,
		name: e?.name ?? '',
		beschreibung: e?.beschreibung ?? '',
		verantwortlich: e?.verantwortlich ?? '',
		stufe: stufen.value[e?.stufe ?? 0]!,
		daten: {
			art: text(e, 'art'),
			standort: text(e, 'standort'),
			sicherung: text(e, 'sicherung'),
			leistung: text(e, 'leistung'),
			vertrag: text(e, 'vertrag'),
			kontakt: text(e, 'kontakt'),
			avv: d.avv === true,
			kritisch: d.kritisch === true,
		},
		geprueft,
		wahrscheinlichkeit: skala[typeof d.wahrscheinlichkeit === 'number' ? d.wahrscheinlichkeit : 0]!,
		auswirkung: skala[typeof d.auswirkung === 'number' ? d.auswirkung : 0]!,
		behandlung: behandlungen.find((b) => b.id === (d.behandlung ?? ''))!,
	}
}

function isoTag(d: Date | null): string | null {
	if (!d || Number.isNaN(d.getTime())) {
		return null
	}
	return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

function datenFuer(f: Form): Record<string, unknown> {
	if (typ.value === 'system') {
		return { art: f.daten.art, standort: f.daten.standort, sicherung: f.daten.sicherung, kritisch: f.daten.kritisch }
	}
	if (typ.value === 'dienstleister') {
		return { leistung: f.daten.leistung, vertrag: f.daten.vertrag, kontakt: f.daten.kontakt, avv: f.daten.avv, kritisch: f.daten.kritisch, geprueft: isoTag(f.geprueft) }
	}
	return { wahrscheinlichkeit: f.wahrscheinlichkeit.id, auswirkung: f.auswirkung.id, behandlung: f.behandlung.id }
}

async function sichern() {
	const f = form.value!
	speichern.value = true
	formFehler.value = ''
	const daten = { typ: typ.value, name: f.name, beschreibung: f.beschreibung, verantwortlich: f.verantwortlich.trim() || null, stufe: f.stufe.id, daten: datenFuer(f) }
	try {
		if (f.id) {
			const neu = await senden<Eintrag>('put', `/api/register/${f.id}`, daten)
			liste.value = liste.value.map((e) => e.id === neu.id ? neu : e)
		} else {
			liste.value.push(await senden<Eintrag>('post', '/api/register', daten))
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
	if (!await showConfirmation({ name: t('nis2cockpit', 'Delete entry'), text: f.name, labelConfirm: t('nis2cockpit', 'Delete'), labelReject: t('nis2cockpit', 'Cancel'), severity: 'error' })) {
		return
	}
	try {
		await senden('delete', `/api/register/${f.id}`)
		liste.value = liste.value.filter((e) => e.id !== f.id)
		form.value = null
		standLaden()
	} catch (e) {
		formFehler.value = fehlerText(e)
	}
}

onMounted(async () => {
	try {
		liste.value = await holen<Eintrag[]>('/api/register')
	} catch (e) {
		fehler.value = fehlerText(e)
	} finally {
		laden.value = false
	}
})
</script>

<style scoped>
.n2-reiter {
	display: flex;
	gap: 4px;
	margin-bottom: 16px;
	border-bottom: 1px solid var(--color-border);
}

.n2-reiter button {
	border: none;
	background: none;
	border-radius: 0;
	padding: 10px 14px;
	margin: 0 0 -1px;
	border-bottom: 3px solid transparent;
	font-weight: 600;
	color: var(--color-text-maxcontrast);
	cursor: pointer;
}

.n2-reiter button.aktiv {
	color: var(--color-main-text);
	border-bottom-color: var(--color-primary-element);
}

.n2-kurz {
	display: -webkit-box;
	-webkit-line-clamp: 2;
	-webkit-box-orient: vertical;
	overflow: hidden;
	max-width: 60ch;
}

.n2-stufe {
	white-space: nowrap;
}

.n2-stufe::before {
	content: "";
	display: inline-block;
	width: 9px;
	height: 9px;
	border-radius: 50%;
	margin-right: 8px;
	background: var(--color-border-dark);
}

.n2-stufe--1::before {
	background: var(--color-element-success, var(--color-success));
}

.n2-stufe--2::before {
	background: var(--color-element-warning, var(--color-warning));
}

.n2-stufe--3::before {
	background: var(--color-element-error, var(--color-error));
}
</style>
