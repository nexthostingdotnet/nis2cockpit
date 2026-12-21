<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div>
		<div class="n2-kopf">
			<div>
				<h2>{{ t('nis2cockpit', 'Security warnings') }}</h2>
				<p>{{ t('nis2cockpit', 'List the software you use. The cockpit compares it with current security warnings – only here, on your server.') }}</p>
			</div>
			<div v-if="darf" class="n2-knoepfe">
				<NcButton v-if="lage?.plus && lage.software.length" :disabled="abgleich" @click="abgleichen">
					{{ t('nis2cockpit', 'Compare now') }}
				</NcButton>
				<NcButton variant="primary" @click="softwareOeffnen(null)">
					{{ t('nis2cockpit', 'Add software') }}
				</NcButton>
			</div>
		</div>

		<PlusHinweis funktion="warnungen" :text="t('nis2cockpit', 'With Plus the cockpit receives a signed list of current security warnings every day and tells you when one matches your software. Your software list never leaves this Nextcloud.')" />

		<NcLoadingIcon v-if="laden" :size="32" />
		<NcNoteCard v-else-if="fehler" type="error" :text="fehler" />
		<template v-else-if="lage">
			<p v-if="lage.plus" class="n2-leise n2-klein n2-stand">
				<template v-if="lage.paket.anzahl">
					{{ standText }}
				</template>
				<template v-else>
					{{ t('nis2cockpit', 'The list of warnings has not arrived yet. It is fetched once a day together with the maintained content.') }}
				</template>
				<span v-for="q in lage.paket.quellen" :key="q.id" class="n2-quelle">
					<a v-if="q.url"
						:href="q.url"
						target="_blank"
						rel="noopener noreferrer">{{ quelleText(q.id) }}</a>
					<span v-else>{{ quelleText(q.id) }}</span>
					<span v-if="!q.ok"
						role="img"
						:aria-label="t('nis2cockpit', 'This source could not be reached at the last update. The previous state is used.')"
						:title="t('nis2cockpit', 'This source could not be reached at the last update. The previous state is used.')"> ⚠</span>
				</span>
			</p>
			<NcNoteCard v-if="meldung" :type="meldungArt" :text="meldung" />

			<div class="n2-reiter" role="tablist">
				<button role="tab"
					:aria-selected="reiter === 'treffer'"
					:class="{ aktiv: reiter === 'treffer' }"
					@click="reiter = 'treffer'">
					{{ t('nis2cockpit', 'Warnings') }} <span class="n2-leise">{{ offen }}</span>
				</button>
				<button role="tab"
					:aria-selected="reiter === 'software'"
					:class="{ aktiv: reiter === 'software' }"
					@click="reiter = 'software'">
					{{ t('nis2cockpit', 'Your software') }} <span class="n2-leise">{{ lage.software.length }}</span>
				</button>
			</div>

			<template v-if="reiter === 'treffer'">
				<div v-if="lage.treffer.length" class="n2-filter">
					<NcSelect v-model="filterZeit"
						:options="zeitOptionen"
						:input-label="t('nis2cockpit', 'Period')"
						:clearable="false"
						:searchable="false"
						label="label" />
					<NcSelect v-model="filterSoftware"
						:options="softwareOptionen"
						:input-label="t('nis2cockpit', 'Your software')"
						:placeholder="t('nis2cockpit', 'All')"
						label="label" />
					<NcCheckboxRadioSwitch v-model="nurOffen">
						{{ t('nis2cockpit', 'Only open') }}
					</NcCheckboxRadioSwitch>
					<NcButton v-if="darf && gefiltert.length > 1" class="n2-filter__alle" @click="vieleOeffnen">
						{{ t('nis2cockpit', 'Set status for all {anzahl}', { anzahl: String(gefiltert.length) }) }}
					</NcButton>
				</div>
				<p v-if="aeltereOffen" class="n2-leise n2-klein n2-aeltere">
					{{ t('nis2cockpit', '{anzahl} open warnings are older than 12 months. Go through them once per system: if it is up to date, set them to “done” in one step.', { anzahl: String(aeltereOffen) }) }}
					<button type="button" class="n2-textlink" @click="aeltereZeigen">
						{{ t('nis2cockpit', 'Show older warnings') }}
					</button>
				</p>
				<div v-if="!gefiltert.length" class="n2-leer">
					{{ leerText }}
				</div>
				<div v-else class="n2-rahmen">
					<table class="n2-tabelle">
						<thead>
							<tr>
								<th>{{ t('nis2cockpit', 'Warning') }}</th>
								<th>{{ t('nis2cockpit', 'Your software') }}</th>
								<th>{{ t('nis2cockpit', 'Severity') }}</th>
								<th>{{ t('nis2cockpit', 'Date') }}</th>
								<th>{{ t('nis2cockpit', 'Status') }}</th>
							</tr>
						</thead>
						<tbody>
							<tr v-for="w in sichtbar"
								:key="w.id"
								class="n2-klickbar"
								@click="trefferOeffnen(w)">
								<td>
									<button type="button" class="n2-titel" @click.stop="trefferOeffnen(w)">
										{{ w.titel }}
									</button>
									<div class="n2-leise n2-klein">
										{{ quelleText(w.quelle) }} · {{ w.wid }}
										<span v-if="w.ausgenutzt" class="n2-chip n2-chip--ueber n2-klein">{{ ausgenutztText(w.ausgenutzt) }}</span>
									</div>
								</td>
								<td :data-spalte="t('nis2cockpit', 'Your software')">
									{{ w.software }}
								</td>
								<td :data-spalte="t('nis2cockpit', 'Severity')">
									<span class="n2-schwere" :class="'n2-schwere--' + (w.schwere ?? 'ohne')">{{ schwereText(w.schwere) }}</span>
									<span v-if="w.cvss !== null" class="n2-leise n2-klein">{{ w.cvss.toFixed(1) }}</span>
								</td>
								<td class="n2-nowrap" :data-spalte="t('nis2cockpit', 'Date')">
									{{ tag(w.datum) }}
								</td>
								<td :data-spalte="t('nis2cockpit', 'Status')">
									<span class="n2-chip" :class="'n2-chip--' + (w.status === 'nicht_betroffen' ? 'nicht_anwendbar' : w.status)">{{ warnStatusText(w.status) }}</span>
								</td>
							</tr>
						</tbody>
					</table>
				</div>
				<div v-if="gefiltert.length > sichtbar.length" class="n2-mehr">
					<NcButton @click="grenze += SEITE">
						{{ t('nis2cockpit', 'Show more ({anzahl})', { anzahl: String(gefiltert.length - sichtbar.length) }) }}
					</NcButton>
				</div>
			</template>

			<template v-else>
				<div v-if="!lage.software.length" class="n2-leer">
					{{ t('nis2cockpit', 'No software yet. Add the products that are reachable from the internet first: firewall, VPN, mail server, web server, remote access.') }}
				</div>
				<div v-else class="n2-rahmen">
					<table class="n2-tabelle">
						<thead>
							<tr>
								<th>{{ t('nis2cockpit', 'Vendor') }}</th>
								<th>{{ t('nis2cockpit', 'Product') }}</th>
								<th>{{ t('nis2cockpit', 'Version') }}</th>
								<th>{{ t('nis2cockpit', 'Owner') }}</th>
								<th>{{ t('nis2cockpit', 'Open warnings') }}</th>
							</tr>
						</thead>
						<tbody>
							<tr v-for="s in softwareSortiert"
								:key="s.id"
								class="n2-klickbar"
								@click="softwareOeffnen(s)">
								<td>
									<button type="button" class="n2-titel" @click.stop="softwareOeffnen(s)">
										{{ s.hersteller }}
									</button>
									<div v-if="s.eintrag_name" class="n2-leise n2-klein">
										{{ t('nis2cockpit', 'System: {name}', { name: s.eintrag_name }) }}
									</div>
								</td>
								<td :data-spalte="t('nis2cockpit', 'Product')">
									{{ s.produkt || t('nis2cockpit', 'all products') }}
									<div v-if="s.bekannt === false" class="n2-unbekannt n2-klein">
										{{ t('nis2cockpit', 'This name does not occur in the current list of warnings. Check whether a suggestion fits better. If none does, there is currently no warning for it.') }}
									</div>
								</td>
								<td :data-spalte="t('nis2cockpit', 'Version')">
									{{ s.version || '–' }}
								</td>
								<td :data-spalte="t('nis2cockpit', 'Owner')">
									{{ s.verantwortlich_name ?? '–' }}
								</td>
								<td :data-spalte="t('nis2cockpit', 'Open warnings')">
									<span v-if="s.offen" class="n2-chip n2-chip--offen">{{ s.offen }}</span>
									<span v-else class="n2-leise">0</span>
								</td>
							</tr>
						</tbody>
					</table>
				</div>
				<p class="n2-leise n2-klein n2-hinweis">
					{{ t('nis2cockpit', 'Tip: leave the product empty to get all warnings of a vendor. Enter a version to filter out warnings that only affect other versions. If in doubt, a warning is shown rather than hidden.') }}
				</p>
			</template>
		</template>

		<!-- Treffer -->
		<NcDialog v-if="treffer"
			:name="treffer.titel"
			size="normal"
			@closing="trefferSchliessen">
			<dl class="n2-angaben">
				<dt>{{ t('nis2cockpit', 'Your software') }}</dt>
				<dd>{{ treffer.software }}</dd>
				<dt>{{ t('nis2cockpit', 'Affected product') }}</dt>
				<dd>
					{{ treffer.produkt }}<span v-if="treffer.versionen" class="n2-leise"> ({{ treffer.versionen }})</span>
				</dd>
				<dt>{{ t('nis2cockpit', 'Severity') }}</dt>
				<dd>
					<span class="n2-schwere" :class="'n2-schwere--' + (treffer.schwere ?? 'ohne')">{{ schwereText(treffer.schwere) }}</span>
					<span v-if="treffer.cvss !== null" class="n2-leise">(CVSS {{ treffer.cvss.toFixed(1) }})</span>
					<span v-if="treffer.ausgenutzt" class="n2-chip n2-chip--ueber">{{ ausgenutztText(treffer.ausgenutzt) }}</span>
				</dd>
				<dt>{{ t('nis2cockpit', 'Source') }}</dt>
				<dd>
					{{ quelleText(treffer.quelle) }} · {{ treffer.wid }} · {{ tag(treffer.datum) }}
					<a v-if="treffer.link"
						:href="treffer.link"
						target="_blank"
						rel="noopener noreferrer"
						class="n2-link">{{ t('nis2cockpit', 'Open the original warning') }} ↗</a>
				</dd>
				<template v-if="treffer.cves.length && treffer.cves[0] !== treffer.wid">
					<dt>CVE</dt>
					<dd class="n2-klein">
						{{ treffer.cves.join(', ') }}
					</dd>
				</template>
				<template v-if="!treffer.im_paket">
					<dt />
					<dd class="n2-leise n2-klein">
						{{ t('nis2cockpit', 'This warning is no longer in the current list. The match stays here as a record.') }}
					</dd>
				</template>
			</dl>
			<div class="n2-formular">
				<NcSelect v-model="trefferForm.status"
					:options="statusOptionen"
					:input-label="t('nis2cockpit', 'Status')"
					:clearable="false"
					:disabled="!darf"
					label="label" />
				<div class="n2-massnahme">
					<span class="n2-leise n2-klein">{{ t('nis2cockpit', 'Measure') }}</span>
					<a v-if="treffer.massnahme_id" href="#/massnahmen">{{ treffer.massnahme_titel }}</a>
					<NcButton v-else-if="darf" :disabled="speichern" @click="massnahmeAnlegen">
						{{ t('nis2cockpit', 'Create measure') }}
					</NcButton>
					<span v-else>–</span>
				</div>
				<NcTextArea v-model="trefferForm.notiz"
					class="n2-breit"
					:label="t('nis2cockpit', 'Note (for example: checked, update installed on …)')"
					:maxlength="2000"
					resize="vertical"
					:disabled="!darf" />
			</div>
			<NcNoteCard v-if="formFehler" type="error" :text="formFehler" />
			<template v-if="darf" #actions>
				<NcButton variant="primary" :disabled="speichern" @click="trefferSichern">
					{{ t('nis2cockpit', 'Save') }}
				</NcButton>
			</template>
		</NcDialog>

		<!-- Mehrere auf einmal -->
		<NcDialog v-if="viele"
			:name="t('nis2cockpit', 'Set status for {anzahl} warnings', { anzahl: String(viele.ids.length) })"
			size="normal"
			@closing="viele = null">
			<p>{{ t('nis2cockpit', 'This applies to all warnings that match the current filter, including those further down the list.') }}</p>
			<NcNoteCard v-if="viele.dringend && viele.status.id !== 'offen'"
				type="warning"
				:text="t('nis2cockpit', '{anzahl} of them are actively exploited or critical. Only set them to “done” or “not affected” if you have checked it.', { anzahl: String(viele.dringend) })" />
			<div class="n2-formular">
				<NcSelect v-model="viele.status"
					class="n2-breit"
					:options="statusOptionen"
					:input-label="t('nis2cockpit', 'Status')"
					:clearable="false"
					label="label" />
				<NcTextArea v-model="viele.notiz"
					class="n2-breit"
					:label="t('nis2cockpit', 'Note (for example: checked, update installed on …)')"
					:maxlength="500"
					resize="vertical" />
			</div>
			<NcNoteCard v-if="formFehler" type="error" :text="formFehler" />
			<template #actions>
				<NcButton variant="primary" :disabled="speichern" @click="vieleSichern">
					{{ t('nis2cockpit', 'Save') }}
				</NcButton>
			</template>
		</NcDialog>

		<!-- Software -->
		<NcDialog v-if="form"
			:name="form.id ? t('nis2cockpit', 'Edit software') : t('nis2cockpit', 'Add software')"
			size="normal"
			@closing="form = null">
			<div class="n2-formular">
				<div>
					<NcTextField v-model="form.hersteller"
						:label="t('nis2cockpit', 'Vendor')"
						:maxlength="80"
						:disabled="!darf"
						@update:model-value="produkteLaden" />
					<div v-if="darf && herstellerVorschlaege.length" class="n2-vorschlaege">
						<button v-for="v in herstellerVorschlaege"
							:key="v"
							type="button"
							@click="herstellerWaehlen(v)">
							{{ v }}
						</button>
					</div>
				</div>
				<div>
					<NcTextField v-model="form.produkt"
						:label="t('nis2cockpit', 'Product (optional)')"
						:maxlength="80"
						:disabled="!darf" />
					<div v-if="darf && produktVorschlaege.length" class="n2-vorschlaege">
						<button v-for="v in produktVorschlaege"
							:key="v"
							type="button"
							@click="form.produkt = v">
							{{ v }}
						</button>
					</div>
				</div>
				<NcTextField v-model="form.version"
					:label="t('nis2cockpit', 'Version (optional)')"
					:maxlength="60"
					:disabled="!darf" />
				<NcTextField v-model="form.verantwortlich" :label="t('nis2cockpit', 'Owner (user ID, optional)')" :disabled="!darf" />
				<NcSelect v-model="form.eintrag"
					class="n2-breit"
					:options="systeme"
					:input-label="t('nis2cockpit', 'System in the register (optional)')"
					:disabled="!darf"
					label="label" />
			</div>
			<p class="n2-leise n2-klein">
				{{ t('nis2cockpit', 'Suggestions come from the current list of warnings. You can also enter any other name.') }}
			</p>
			<NcNoteCard v-if="formFehler" type="error" :text="formFehler" />
			<template v-if="darf" #actions>
				<NcButton v-if="form.id" variant="error" @click="softwareLoeschen">
					{{ t('nis2cockpit', 'Delete') }}
				</NcButton>
				<NcButton variant="primary" :disabled="speichern || !form.hersteller.trim()" @click="softwareSichern">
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
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { computed, onMounted, ref, watch } from 'vue'
import { fehlerText, holen, senden } from './api.ts'
import PlusHinweis from './PlusHinweis.vue'
import { gehe, stand, standLaden } from './store.ts'
import { tag } from './texte.ts'
import type { Eintrag, Software, Treffer, WarnLage, WarnStatus } from './typen.ts'
import { ausgenutztText, dringend, filtern, passendeVorschlaege, quelleText, schwereText, sortieren, WARN_STATUS, warnStatusText, type Zeitraum } from './warnungen.ts'

const props = defineProps<{ id: number | null }>()

type Option<T> = { id: T, label: string }
interface SoftwareForm {
	id: number | null
	hersteller: string
	produkt: string
	version: string
	verantwortlich: string
	eintrag: Option<number> | null
}

const darf = computed(() => stand.value?.darf_bearbeiten ?? false)
const lage = ref<WarnLage | null>(null)
const laden = ref(true)
const fehler = ref('')
const meldung = ref('')
const meldungArt = ref<'success' | 'warning'>('success')
const reiter = ref<'treffer' | 'software'>('treffer')
/** So viele Zeilen zeigt die Liste auf einmal; so viele Treffer nimmt der Server je Sammeländerung an. */
const SEITE = 50
const MAX_VIELE = 1000

const nurOffen = ref(true)
const zeitOptionen: Option<Zeitraum>[] = [
	{ id: 'jahr', label: t('nis2cockpit', 'Last 12 months') },
	{ id: 'aelter', label: t('nis2cockpit', 'Older than 12 months') },
	{ id: 'alle', label: t('nis2cockpit', 'Any time') },
]
const filterZeit = ref<Option<Zeitraum>>(zeitOptionen[0]!)
const filterSoftware = ref<Option<number> | null>(null)
const grenze = ref(SEITE)
const viele = ref<{ ids: number[], dringend: number, status: Option<WarnStatus>, notiz: string } | null>(null)
const abgleich = ref(false)
const speichern = ref(false)
const formFehler = ref('')

const treffer = ref<Treffer | null>(null)
const trefferForm = ref<{ status: Option<WarnStatus>, notiz: string }>({ status: { id: 'offen', label: '' }, notiz: '' })
const statusOptionen = WARN_STATUS.map((id) => ({ id, label: warnStatusText(id) }))

const form = ref<SoftwareForm | null>(null)
const systeme = ref<Option<number>[]>([])
const hersteller = ref<string[]>([])
const produkte = ref<string[]>([])
let produkteFuer = ''

const offen = computed(() => lage.value?.treffer.filter((w) => w.status === 'offen').length ?? 0)
const gefiltert = computed(() => sortieren(filtern(lage.value?.treffer ?? [], { nurOffen: nurOffen.value, software: filterSoftware.value?.id ?? null, zeitraum: filterZeit.value.id })))
const sichtbar = computed(() => gefiltert.value.slice(0, grenze.value))
/** Offene ältere Treffer, die der Zeitraum gerade verbirgt */
const aeltereOffen = computed(() => filterZeit.value.id === 'jahr'
	? filtern(lage.value?.treffer ?? [], { nurOffen: true, software: filterSoftware.value?.id ?? null, zeitraum: 'aelter' }).length
	: 0)
const softwareOptionen = computed<Option<number>[]>(() => softwareSortiert.value.map((s) => ({
	id: s.id,
	label: (s.produkt.toLowerCase().startsWith(s.hersteller.toLowerCase()) ? [s.produkt, s.version] : [s.hersteller, s.produkt, s.version]).filter((x) => x !== '').join(' ') + (s.eintrag_name ? ' – ' + s.eintrag_name : '') + ' (' + s.offen + ')',
})))
const softwareSortiert = computed(() => [...(lage.value?.software ?? [])].sort((a, b) => b.offen - a.offen || (a.hersteller + a.produkt).localeCompare(b.hersteller + b.produkt)))
const herstellerVorschlaege = computed(() => form.value ? passendeVorschlaege(hersteller.value, form.value.hersteller, form.value.hersteller.trim() ? 8 : 0) : [])
const produktVorschlaege = computed(() => form.value ? passendeVorschlaege(produkte.value, form.value.produkt, 8) : [])

const leerText = computed(() => {
	if (!lage.value?.software.length) {
		return t('nis2cockpit', 'Add your software first. Then matching warnings appear here.')
	}
	if (!lage.value.plus && !lage.value.treffer.length) {
		return t('nis2cockpit', 'New warnings need Plus.')
	}
	if (lage.value.plus && lage.value.abgleich_noetig) {
		return t('nis2cockpit', 'Your software has not been compared with the latest list yet. This happens within the hour.')
	}
	return lage.value.treffer.length
		? t('nis2cockpit', 'No warnings match this filter.')
		: t('nis2cockpit', 'No warnings for your software so far.')
})

const standText = computed(() => {
	const p = lage.value!.paket
	const text = t('nis2cockpit', '{anzahl} current warnings, as of {datum}.', { anzahl: String(p.anzahl), datum: p.stand ? tag(p.stand) : '–' })
	return p.gekuerzt
		? text + ' ' + t('nis2cockpit', '{anzahl} further warnings did not fit into the list.', { anzahl: String(p.gekuerzt) })
		: text
})

async function neuLaden(): Promise<void> {
	lage.value = await holen<WarnLage>('/api/warnungen')
}

function trefferOeffnen(w: Treffer) {
	formFehler.value = ''
	treffer.value = w
	trefferForm.value = { status: statusOptionen.find((o) => o.id === w.status)!, notiz: w.notiz }
	if (props.id !== w.id) {
		gehe('warnungen', w.id)
	}
}

function trefferSchliessen() {
	treffer.value = null
	if (props.id !== null) {
		gehe('warnungen')
	}
}

function ersetzen(neu: Treffer) {
	if (lage.value) {
		lage.value.treffer = lage.value.treffer.map((w) => w.id === neu.id ? neu : w)
	}
	treffer.value = neu
}

async function trefferSichern() {
	const w = treffer.value!
	speichern.value = true
	formFehler.value = ''
	try {
		const neu = await senden<Treffer>('put', `/api/warnungen/${w.id}`, { status: trefferForm.value.status.id, notiz: trefferForm.value.notiz })
		ersetzen(neu)
		await softwareNeu()
		trefferSchliessen()
		standLaden()
	} catch (e) {
		formFehler.value = fehlerText(e)
	} finally {
		speichern.value = false
	}
}

function aeltereZeigen() {
	filterZeit.value = zeitOptionen[1]!
	nurOffen.value = true
}

function vieleOeffnen() {
	formFehler.value = ''
	viele.value = {
		ids: gefiltert.value.map((w) => w.id),
		dringend: gefiltert.value.filter(dringend).length,
		status: statusOptionen.find((o) => o.id === 'erledigt')!,
		notiz: '',
	}
}

async function vieleSichern() {
	const v = viele.value!
	speichern.value = true
	formFehler.value = ''
	try {
		let geaendert = 0
		for (let i = 0; i < v.ids.length; i += MAX_VIELE) {
			geaendert += (await senden<{ geaendert: number }>('put', '/api/warnungen', { ids: v.ids.slice(i, i + MAX_VIELE), status: v.status.id, notiz: v.notiz })).geaendert
		}
		viele.value = null
		await neuLaden()
		standLaden()
		meldungArt.value = 'success'
		meldung.value = t('nis2cockpit', 'Changed warnings: {anzahl}', { anzahl: String(geaendert) })
	} catch (e) {
		formFehler.value = fehlerText(e)
	} finally {
		speichern.value = false
	}
}

async function massnahmeAnlegen() {
	const w = treffer.value!
	speichern.value = true
	formFehler.value = ''
	try {
		ersetzen(await senden<Treffer>('post', `/api/warnungen/${w.id}/massnahme`))
		standLaden()
	} catch (e) {
		formFehler.value = fehlerText(e)
	} finally {
		speichern.value = false
	}
}

async function softwareNeu() {
	if (lage.value) {
		const l = await holen<WarnLage>('/api/warnungen')
		lage.value.software = l.software
	}
}

async function vorschlaegeLaden(h: string | null): Promise<string[]> {
	if (!lage.value?.plus) {
		return []
	}
	try {
		const pfad = '/api/warnungen/vorschlaege' + (h ? '?hersteller=' + encodeURIComponent(h) : '')
		return (await holen<{ vorschlaege: string[] }>(pfad)).vorschlaege
	} catch {
		return []
	}
}

let zeitgeber: number | undefined
function produkteLaden() {
	window.clearTimeout(zeitgeber)
	zeitgeber = window.setTimeout(async () => {
		const h = form.value?.hersteller.trim() ?? ''
		if (h === produkteFuer) {
			return
		}
		produkteFuer = h
		produkte.value = h ? await vorschlaegeLaden(h) : []
	}, 400)
}

function herstellerWaehlen(v: string) {
	form.value!.hersteller = v
	produkteLaden()
}

async function softwareOeffnen(s: Software | null) {
	formFehler.value = ''
	form.value = {
		id: s?.id ?? null,
		hersteller: s?.hersteller ?? '',
		produkt: s?.produkt ?? '',
		version: s?.version ?? '',
		verantwortlich: s?.verantwortlich ?? '',
		eintrag: null,
	}
	produkteFuer = ''
	produkte.value = []
	if (s) {
		produkteLaden()
	}
	const [eintraege, liste] = await Promise.all([
		holen<Eintrag[]>('/api/register').catch(() => [] as Eintrag[]),
		hersteller.value.length ? Promise.resolve(hersteller.value) : vorschlaegeLaden(null),
	])
	hersteller.value = liste
	systeme.value = eintraege.filter((e) => e.typ === 'system').map((e) => ({ id: e.id, label: e.name }))
	if (form.value && s?.eintrag_id) {
		form.value.eintrag = systeme.value.find((o) => o.id === s.eintrag_id) ?? null
	}
}

async function softwareSichern() {
	const f = form.value!
	speichern.value = true
	formFehler.value = ''
	const daten = { hersteller: f.hersteller.trim(), produkt: f.produkt.trim(), version: f.version.trim(), verantwortlich: f.verantwortlich.trim() || null, eintrag_id: f.eintrag?.id ?? null }
	try {
		await senden<Software>(f.id ? 'put' : 'post', f.id ? `/api/software/${f.id}` : '/api/software', daten)
		form.value = null
		await neuLaden()
		standLaden()
	} catch (e) {
		formFehler.value = fehlerText(e)
	} finally {
		speichern.value = false
	}
}

async function softwareLoeschen() {
	const f = form.value!
	if (!await showConfirmation({ name: t('nis2cockpit', 'Delete software'), text: t('nis2cockpit', 'Its matches and notes are deleted as well.'), labelConfirm: t('nis2cockpit', 'Delete'), labelReject: t('nis2cockpit', 'Cancel'), severity: 'error' })) {
		return
	}
	try {
		await senden('delete', `/api/software/${f.id}`)
		form.value = null
		await neuLaden()
		standLaden()
	} catch (e) {
		formFehler.value = fehlerText(e)
	}
}

async function abgleichen() {
	abgleich.value = true
	meldung.value = ''
	try {
		const r = await senden<{ ergebnis: { neu: number, gesamt: number } | null }>('post', '/api/warnungen/abgleichen')
		await neuLaden()
		standLaden()
		meldungArt.value = 'success'
		meldung.value = r.ergebnis === null
			? t('nis2cockpit', 'The list of warnings has not arrived yet.')
			: r.ergebnis.neu === 0
				? t('nis2cockpit', 'Compared. No new matches.')
				: t('nis2cockpit', 'Compared. New matches: {anzahl}', { anzahl: String(r.ergebnis.neu) })
	} catch (e) {
		// Die Liste bleibt stehen, auch wenn der Abgleich gerade nicht geht (zum Beispiel zu oft geklickt)
		meldungArt.value = 'warning'
		meldung.value = fehlerText(e)
	} finally {
		abgleich.value = false
	}
}

watch([nurOffen, filterZeit, filterSoftware], () => {
	grenze.value = SEITE
})

/** Adresse #/warnungen/12 öffnet den Treffer (zum Beispiel aus einem Hinweis). */
watch(() => [props.id, lage.value] as const, ([id]) => {
	if (id === null) {
		treffer.value = null
		return
	}
	const w = lage.value?.treffer.find((x) => x.id === id)
	if (w && treffer.value?.id !== id) {
		reiter.value = 'treffer'
		trefferOeffnen(w)
	}
})

onMounted(async () => {
	try {
		await neuLaden()
		if (!lage.value?.software.length) {
			reiter.value = 'software'
		} else if (lage.value.plus && lage.value.abgleich_noetig && darf.value) {
			// Neue Liste, noch nicht abgeglichen: gleich nachholen statt „keine Warnungen“ zu melden
			await abgleichen()
		}
	} catch (e) {
		fehler.value = fehlerText(e)
	} finally {
		laden.value = false
	}
})
</script>

<style scoped>
.n2-stand {
	display: flex;
	flex-wrap: wrap;
	gap: 4px 12px;
	margin: -8px 0 12px;
}

.n2-quelle a {
	color: inherit;
	text-decoration: underline;
}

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

.n2-filter {
	display: flex;
	flex-wrap: wrap;
	align-items: flex-end;
	gap: 8px 16px;
	margin-bottom: 12px;
}

.n2-filter > .select {
	min-width: 0;
	width: 260px;
	max-width: 100%;
	margin: 0;
}

.n2-filter__alle {
	margin-inline-start: auto;
}

.n2-aeltere {
	margin-bottom: 12px;
}

.n2-textlink {
	display: inline;
	min-height: 0;
	padding: 0;
	margin: 0;
	border: none;
	border-radius: 0;
	background: none;
	font: inherit;
	color: var(--color-main-text);
	text-decoration: underline;
	cursor: pointer;
}

.n2-mehr {
	margin: 16px 0;
}

.n2-unbekannt {
	max-width: 48ch;
	color: var(--color-text-maxcontrast);
}

.n2-nowrap {
	white-space: nowrap;
}

.n2-schwere {
	white-space: nowrap;
}

.n2-schwere + .n2-leise {
	margin-inline-start: 6px;
}

.n2-schwere::before {
	content: "";
	display: inline-block;
	width: 9px;
	height: 9px;
	border-radius: 50%;
	margin-inline-end: 8px;
	background: var(--color-border-dark);
}

.n2-schwere--kritisch::before {
	background: var(--color-element-error, var(--color-error));
}

.n2-schwere--hoch::before {
	background: var(--color-element-warning, var(--color-warning));
}

.n2-schwere--mittel::before {
	background: color-mix(in srgb, var(--color-element-warning, var(--color-warning)) 50%, transparent);
}

.n2-hinweis {
	margin-top: 12px;
}

.n2-angaben {
	display: grid;
	grid-template-columns: max-content 1fr;
	gap: 6px 16px;
	margin: 0 0 16px;
}

.n2-angaben dt {
	padding: 0;
	text-align: start;
	color: var(--color-text-maxcontrast);
}

.n2-angaben dd {
	margin: 0;
	padding: 0;
	overflow-wrap: anywhere;
}

.n2-angaben .n2-chip {
	margin-inline-start: 6px;
}

.n2-link {
	display: block;
	width: fit-content;
	color: var(--color-primary-element);
	text-decoration: underline;
}

.n2-massnahme {
	display: flex;
	flex-direction: column;
	gap: 4px;
	justify-content: flex-end;
}

.n2-massnahme a {
	color: var(--color-primary-element);
	text-decoration: underline;
}

.n2-vorschlaege {
	display: flex;
	flex-wrap: wrap;
	gap: 4px;
	margin-top: 6px;
}

.n2-vorschlaege button {
	min-height: 0;
	padding: 2px 10px;
	margin: 0;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-pill);
	background: var(--color-main-background);
	font-size: 0.85em;
	font-weight: normal;
	cursor: pointer;
}

.n2-vorschlaege button:hover,
.n2-vorschlaege button:focus-visible {
	background: var(--color-background-hover);
}

@media (max-width: 700px) {
	.n2-angaben {
		grid-template-columns: 1fr;
	}
}
</style>
