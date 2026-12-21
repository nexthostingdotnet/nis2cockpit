<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div>
		<div class="n2-kopf">
			<div>
				<h2>{{ t('nis2cockpit', 'Organisation') }}</h2>
				<p>{{ t('nis2cockpit', 'Basic data of your organisation. It appears in the report and selects the suggested deadline profile.') }}</p>
			</div>
			<div class="n2-knoepfe">
				<NcButton :disabled="exportLaeuft" @click="exportieren">
					{{ t('nis2cockpit', 'Export all data (JSON)') }}
				</NcButton>
			</div>
		</div>

		<section v-if="form" class="n2-karte">
			<div class="n2-formular">
				<NcTextField v-model="form.name"
					class="n2-breit"
					:label="t('nis2cockpit', 'Name of the organisation')"
					:maxlength="200"
					:disabled="!darf" />
				<NcSelect v-model="land"
					:options="LAENDER"
					:input-label="t('nis2cockpit', 'Country (legal framework)')"
					:clearable="false"
					:disabled="!darf"
					label="label" />
				<NcTextField v-model="form.sektor"
					:label="t('nis2cockpit', 'Sector')"
					:maxlength="200"
					:disabled="!darf" />
				<NcSelect v-model="einstufung"
					class="n2-breit"
					:options="EINSTUFUNGEN"
					:input-label="t('nis2cockpit', 'Own classification')"
					:clearable="false"
					:disabled="!darf"
					label="label" />
				<p class="n2-breit n2-leise n2-klein">
					{{ t('nis2cockpit', 'The cockpit does not decide whether your organisation falls under NIS2. Enter your own assessment or that of your advisor; “not yet clarified” is fine.') }}
				</p>
				<NcDateTimePickerNative id="n2-registriert"
					v-model="registriertAm"
					type="date"
					:label="t('nis2cockpit', 'Registered with the authority on')"
					:disabled="!darf" />
				<NcTextField v-model="form.registrierung"
					:label="t('nis2cockpit', 'Registration number (optional)')"
					:maxlength="200"
					:disabled="!darf" />
				<NcDateTimePickerNative id="n2-schulung"
					v-model="schulung"
					type="date"
					:label="t('nis2cockpit', 'Last training of management')"
					:disabled="!darf" />
				<span />
				<NcTextArea v-model="form.ansprechpartner"
					class="n2-breit"
					:label="t('nis2cockpit', 'Contact points (internal and external)')"
					:maxlength="500"
					resize="vertical"
					:disabled="!darf" />
				<NcTextArea v-model="form.notiz"
					class="n2-breit"
					:label="t('nis2cockpit', 'Notes')"
					:maxlength="5000"
					resize="vertical"
					:disabled="!darf" />
			</div>
			<NcNoteCard v-if="fehler" type="error" :text="fehler" />
			<div v-if="darf" class="n2-knoepfe n2-fuss">
				<NcButton variant="primary" :disabled="speichern" @click="sichern">
					{{ t('nis2cockpit', 'Save') }}
				</NcButton>
			</div>
		</section>

		<section class="n2-karte n2-inhalte">
			<h3>{{ t('nis2cockpit', 'Maintained content') }}</h3>
			<p class="n2-leise n2-klein">
				{{ t('nis2cockpit', 'With Plus, the cockpit fetches maintained content (deadline profiles, catalogue, templates) once a day, signed by Nexthosting. Without it, the built-in basic version applies.') }}
			</p>
			<div class="n2-rahmen">
				<table class="n2-tabelle">
					<thead>
						<tr>
							<th>{{ t('nis2cockpit', 'Content') }}</th>
							<th>{{ t('nis2cockpit', 'Status') }}</th>
							<th>{{ t('nis2cockpit', 'Version') }}</th>
							<th>{{ t('nis2cockpit', 'Last fetched') }}</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="(s, paket) in stand?.inhalte ?? {}" :key="paket">
							<td>{{ paketText(paket) }}</td>
							<td :data-spalte="t('nis2cockpit', 'Status')">
								<span class="n2-chip" :class="'n2-chip--' + chip(s.zustand)">{{ zustandText(s.zustand) }}</span>
							</td>
							<td :data-spalte="t('nis2cockpit', 'Version')">
								{{ s.version ? t('nis2cockpit', '{v} of {stand}', { v: s.version, stand: tag(s.stand) }) : '–' }}
							</td>
							<td :data-spalte="t('nis2cockpit', 'Last fetched')">
								{{ s.letzter_abruf ? zeit(Date.parse(s.letzter_abruf) / 1000) : '–' }}
							</td>
						</tr>
					</tbody>
				</table>
			</div>
			<div v-if="start.admin" class="n2-knoepfe n2-fuss">
				<NcButton :disabled="holenLaeuft" @click="inhalteHolen">
					{{ t('nis2cockpit', 'Fetch maintained content now') }}
				</NcButton>
			</div>
			<NcNoteCard v-if="holenMeldung" :type="holenOk ? 'success' : 'warning'" :text="holenMeldung" />
		</section>
	</div>
</template>

<script setup lang="ts">
import { showSuccess } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDateTimePickerNative from '@nextcloud/vue/components/NcDateTimePickerNative'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { computed, ref, watch } from 'vue'
import { fehlerText, herunterladen, senden } from './api.ts'
import { stand, standLaden, start } from './store.ts'
import { tag, zeit } from './texte.ts'
import type { Einrichtung, InhaltStand } from './typen.ts'

type Option = { id: string, label: string }
const LAENDER: Option[] = [
	{ id: 'de', label: t('nis2cockpit', 'Germany') },
	{ id: 'at', label: t('nis2cockpit', 'Austria') },
	{ id: 'eu', label: t('nis2cockpit', 'Other EU country') },
]
const EINSTUFUNGEN: Option[] = [
	{ id: 'offen', label: t('nis2cockpit', 'not yet clarified') },
	{ id: 'besonders_wichtig', label: t('nis2cockpit', 'essential entity (own assessment)') },
	{ id: 'wichtig', label: t('nis2cockpit', 'important entity (own assessment)') },
	{ id: 'keine', label: t('nis2cockpit', 'not covered, working on a voluntary basis') },
]

const darf = computed(() => stand.value?.darf_bearbeiten ?? false)
const exportLaeuft = ref(false)
const form = ref<Einrichtung | null>(null)
const land = ref<Option>(LAENDER[2]!)
const einstufung = ref<Option>(EINSTUFUNGEN[0]!)
const registriertAm = ref<Date | null>(null)
const schulung = ref<Date | null>(null)
const speichern = ref(false)
const fehler = ref('')
const holenLaeuft = ref(false)
const holenMeldung = ref('')
const holenOk = ref(false)

function alsDatum(iso: string | null): Date | null {
	return iso ? new Date(iso + 'T12:00:00') : null
}

function isoTag(d: Date | null): string | null {
	if (!d || Number.isNaN(d.getTime())) {
		return null
	}
	return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

watch(() => stand.value?.lage.einrichtung, (e) => {
	if (!e || form.value) {
		return
	}
	form.value = { ...e }
	land.value = LAENDER.find((o) => o.id === e.land) ?? LAENDER[2]!
	einstufung.value = EINSTUFUNGEN.find((o) => o.id === e.einstufung) ?? EINSTUFUNGEN[0]!
	registriertAm.value = alsDatum(e.registriert_am)
	schulung.value = alsDatum(e.schulung_leitung)
}, { immediate: true })

async function exportieren() {
	exportLaeuft.value = true
	fehler.value = ''
	try {
		await herunterladen('/api/export', 'nis2-cockpit-' + new Date().toISOString().slice(0, 10) + '.json')
	} catch (e) {
		fehler.value = fehlerText(e)
	} finally {
		exportLaeuft.value = false
	}
}

async function sichern() {
	speichern.value = true
	fehler.value = ''
	try {
		const neu = await senden<Einrichtung>('put', '/api/einrichtung', {
			...form.value,
			land: land.value.id,
			einstufung: einstufung.value.id,
			registriert_am: isoTag(registriertAm.value),
			schulung_leitung: isoTag(schulung.value),
		})
		form.value = { ...neu }
		showSuccess(t('nis2cockpit', 'Saved'))
		standLaden()
	} catch (e) {
		fehler.value = fehlerText(e)
	} finally {
		speichern.value = false
	}
}

function paketText(p: string): string {
	return ({
		fristprofile: t('nis2cockpit', 'Deadline profiles'),
		massnahmen: t('nis2cockpit', 'Catalogue of measures'),
		notfallvorlagen: t('nis2cockpit', 'Emergency handbook templates'),
		oesterreich: t('nis2cockpit', 'Austria checklist'),
	} as Record<string, string>)[p] ?? p
}

function zustandText(z: InhaltStand['zustand']): string {
	return {
		aktuell: t('nis2cockpit', 'up to date'),
		veraltet: t('nis2cockpit', 'review due'),
		abgelaufen: t('nis2cockpit', 'expired'),
		ohne_plus: t('nis2cockpit', 'not in your plan'),
		keins: t('nis2cockpit', 'not fetched yet'),
		ungueltig: t('nis2cockpit', 'invalid'),
	}[z]
}

function chip(z: InhaltStand['zustand']): string {
	return z === 'aktuell' ? 'erledigt' : z === 'veraltet' ? 'knapp' : z === 'keins' || z === 'ohne_plus' ? 'ohne' : 'ueber'
}

async function inhalteHolen() {
	holenLaeuft.value = true
	holenMeldung.value = ''
	try {
		await senden('post', '/lizenz/inhalte')
		holenOk.value = true
		holenMeldung.value = t('nis2cockpit', 'Maintained content fetched.')
	} catch (e) {
		holenOk.value = false
		holenMeldung.value = fehlerText(e)
	} finally {
		holenLaeuft.value = false
		standLaden()
	}
}
</script>

<style scoped>
.n2-karte {
	margin-bottom: 16px;
}

.n2-karte h3 {
	margin: 0 0 6px;
	font-size: 16px;
	font-weight: 700;
}

.n2-fuss {
	margin-top: 14px;
}

.n2-inhalte .n2-tabelle {
	margin-top: 10px;
}
</style>
