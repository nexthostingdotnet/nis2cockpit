<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div>
		<div class="n2-kopf">
			<div>
				<h2>{{ t('nis2cockpit', 'Emergency handbook') }}</h2>
				<p>
					{{ pruefungen.length ? t('nis2cockpit', 'Last reviewed on {tag}', { tag: tagAusZeit(pruefungen[0]!.zeit) }) : t('nis2cockpit', 'Not reviewed yet') }}
				</p>
			</div>
			<div class="n2-knoepfe">
				<NcButton :href="druckUrl" target="_blank">
					{{ t('nis2cockpit', 'Print') }}
				</NcButton>
				<NcButton :disabled="!abschnitte.length" @click="kopieOffen = true">
					{{ t('nis2cockpit', 'Encrypted offline copy') }}
				</NcButton>
				<NcButton v-if="darf && hat('notfallhandbuch')" :disabled="!abschnitte.length" @click="pruefungOffen = true">
					{{ t('nis2cockpit', 'Record review') }}
				</NcButton>
				<NcButton v-if="darf && hat('notfallhandbuch')" variant="primary" @click="neuOffen = true">
					{{ t('nis2cockpit', 'Add section') }}
				</NcButton>
			</div>
		</div>
		<PlusHinweis funktion="notfallhandbuch" :text="t('nis2cockpit', 'With Plus you build the emergency handbook from maintained templates (contacts, crisis team, checklists for ransomware, power or internet failure and more) and record the annual review. Existing sections always stay readable, printable and editable.')" />

		<NcLoadingIcon v-if="laden" :size="32" />
		<NcNoteCard v-else-if="fehler" type="error" :text="fehler" />
		<div v-else-if="!abschnitte.length" class="n2-leer">
			{{ t('nis2cockpit', 'The handbook is empty. It should answer one question: what do we do when IT fails – and who does it?') }}
		</div>

		<section v-for="(a, i) in abschnitte" :key="a.id" class="n2-karte n2-abschnitt">
			<div class="n2-abschnitt__kopf">
				<h3>{{ i + 1 }}. {{ a.titel }}</h3>
				<div v-if="darf" class="n2-knoepfe">
					<NcButton variant="tertiary"
						:disabled="i === 0"
						:aria-label="t('nis2cockpit', 'Move up')"
						@click="schieben(i, -1)">
						↑
					</NcButton>
					<NcButton variant="tertiary"
						:disabled="i === abschnitte.length - 1"
						:aria-label="t('nis2cockpit', 'Move down')"
						@click="schieben(i, 1)">
						↓
					</NcButton>
					<NcButton v-if="bearbeiten !== a.id" @click="bearbeitenStart(a)">
						{{ t('nis2cockpit', 'Edit') }}
					</NcButton>
				</div>
			</div>

			<!-- Ansicht -->
			<template v-if="bearbeiten !== a.id">
				<p v-if="a.typ === 'text'" class="n2-text">
					{{ a.inhalt.text || '–' }}
				</p>
				<table v-else-if="a.typ === 'kontakte'" class="n2-tabelle">
					<thead>
						<tr>
							<th>{{ t('nis2cockpit', 'Role') }}</th>
							<th>{{ t('nis2cockpit', 'Name') }}</th>
							<th>{{ t('nis2cockpit', 'Deputy') }}</th>
							<th>{{ t('nis2cockpit', 'Reachable') }}</th>
							<th>{{ t('nis2cockpit', 'Alternative channel') }}</th>
						</tr>
					</thead>
					<tbody>
						<tr v-for="(k, j) in a.inhalt.eintraege ?? []" :key="j">
							<td>{{ k.rolle }}</td>
							<td :class="{ 'n2-fehlt': !k.name }">
								{{ k.name || t('nis2cockpit', 'missing') }}
							</td>
							<td>{{ k.vertretung }}</td>
							<td>{{ k.erreichbar }}</td>
							<td>{{ k.alternativ }}</td>
						</tr>
					</tbody>
				</table>
				<div v-else>
					<div v-for="(g, j) in a.inhalt.gruppen ?? []" :key="j">
						<h4 v-if="g.titel">
							{{ g.titel }}
						</h4>
						<ul class="n2-haken">
							<li v-for="(p, k) in g.punkte" :key="k">
								{{ p }}
							</li>
						</ul>
					</div>
				</div>
			</template>

			<!-- Bearbeiten -->
			<template v-else-if="entwurf">
				<NcTextField v-model="entwurf.titel" :label="t('nis2cockpit', 'Title')" :maxlength="200" />
				<NcTextArea v-if="a.typ === 'text'"
					v-model="entwurf.text"
					class="n2-textfeld"
					:label="t('nis2cockpit', 'Text')"
					:maxlength="50000"
					resize="vertical" />
				<div v-else-if="a.typ === 'kontakte'" class="n2-kontakte">
					<div v-for="(k, j) in entwurf.eintraege" :key="j" class="n2-kontakt">
						<NcTextField v-model="k.rolle" :label="t('nis2cockpit', 'Role')" />
						<NcTextField v-model="k.name" :label="t('nis2cockpit', 'Name')" />
						<NcTextField v-model="k.vertretung" :label="t('nis2cockpit', 'Deputy')" />
						<NcTextField v-model="k.erreichbar" :label="t('nis2cockpit', 'Reachable')" />
						<NcTextField v-model="k.alternativ" :label="t('nis2cockpit', 'Alternative channel')" />
						<NcButton variant="tertiary" :aria-label="t('nis2cockpit', 'Remove')" @click="entwurf.eintraege.splice(j, 1)">
							✕
						</NcButton>
					</div>
					<NcButton @click="entwurf.eintraege.push({ rolle: '', name: '', vertretung: '', erreichbar: '', alternativ: '' })">
						{{ t('nis2cockpit', 'Add contact') }}
					</NcButton>
				</div>
				<div v-else>
					<div v-for="(g, j) in entwurf.gruppen" :key="j" class="n2-gruppe-bearb">
						<NcTextField v-model="g.titel" :label="t('nis2cockpit', 'Group title')" />
						<NcTextArea v-model="g.text"
							:label="t('nis2cockpit', 'Items (one per line)')"
							resize="vertical"
							:rows="Math.min(12, g.text.split('\n').length + 1)" />
					</div>
					<NcButton @click="entwurf.gruppen.push({ titel: '', text: '' })">
						{{ t('nis2cockpit', 'Add group') }}
					</NcButton>
				</div>
				<NcNoteCard v-if="formFehler" type="error" :text="formFehler" />
				<div class="n2-knoepfe n2-abschnitt__fuss">
					<NcButton variant="error" @click="loeschen(a)">
						{{ t('nis2cockpit', 'Delete section') }}
					</NcButton>
					<span class="n2-luecke" />
					<NcButton @click="bearbeiten = null">
						{{ t('nis2cockpit', 'Cancel') }}
					</NcButton>
					<NcButton variant="primary" :disabled="speichern" @click="sichern(a)">
						{{ t('nis2cockpit', 'Save') }}
					</NcButton>
				</div>
			</template>
		</section>

		<!-- Neuer Abschnitt -->
		<NcDialog v-if="neuOffen"
			:name="t('nis2cockpit', 'Add section')"
			size="large"
			@closing="neuOffen = false">
			<p v-if="vorlagen.hinweis" class="n2-leise n2-klein">
				{{ vorlagen.hinweis }}
			</p>
			<div class="n2-vorlagen">
				<button v-for="v in vorlagen.vorlagen"
					:key="v.id"
					class="n2-vorlage"
					:disabled="speichern"
					@click="anlegen({ vorlage: v.id })">
					<strong>{{ v.titel }}</strong>
					<span class="n2-leise n2-klein">{{ v.beschreibung }}</span>
				</button>
			</div>
			<p v-if="!vorlagen.vorlagen.length" class="n2-leise">
				{{ t('nis2cockpit', 'The templates have not been fetched yet. Use “Fetch maintained content now” on the Organisation page.') }}
			</p>
			<h4>{{ t('nis2cockpit', 'Or an empty section') }}</h4>
			<div class="n2-knoepfe">
				<NcButton :disabled="speichern" @click="anlegen({ typ: 'text', titel: t('nis2cockpit', 'New text') })">
					{{ t('nis2cockpit', 'Text') }}
				</NcButton>
				<NcButton :disabled="speichern" @click="anlegen({ typ: 'kontakte', titel: t('nis2cockpit', 'Contacts') })">
					{{ t('nis2cockpit', 'Contact list') }}
				</NcButton>
				<NcButton :disabled="speichern" @click="anlegen({ typ: 'checkliste', titel: t('nis2cockpit', 'New checklist') })">
					{{ t('nis2cockpit', 'Checklist') }}
				</NcButton>
			</div>
			<NcNoteCard v-if="formFehler" type="error" :text="formFehler" />
		</NcDialog>

		<!-- Prüfung -->
		<NcDialog v-if="pruefungOffen" :name="t('nis2cockpit', 'Record review')" @closing="pruefungOffen = false">
			<p>{{ t('nis2cockpit', 'Confirm that contacts, phone numbers and checklists have been checked and are up to date.') }}</p>
			<NcTextField v-model="pruefNotiz" :label="t('nis2cockpit', 'Note (optional, for example who took part)')" :maxlength="2000" />
			<ul v-if="pruefungen.length" class="n2-leise n2-klein n2-pruefungen">
				<li v-for="p in pruefungen" :key="p.id">
					{{ tagAusZeit(p.zeit) }}{{ p.notiz ? ' – ' + p.notiz : '' }}
				</li>
			</ul>
			<template #actions>
				<NcButton variant="primary" :disabled="speichern" @click="pruefen">
					{{ t('nis2cockpit', 'Record review') }}
				</NcButton>
			</template>
		</NcDialog>

		<!-- Verschlüsselte Kopie -->
		<NcDialog v-if="kopieOffen" :name="t('nis2cockpit', 'Encrypted offline copy')" @closing="kopieOffen = false">
			<p>{{ t('nis2cockpit', 'Creates a single HTML file that opens in any browser without internet or Nextcloud. Keep it outside your own IT, for example on a USB stick in the safe or with the managing director. The file is encrypted in your browser; the password never leaves it.') }}</p>
			<p class="n2-leise n2-klein">
				{{ t('nis2cockpit', 'Only open the file from safe storage: whoever can replace the file could capture the password when it is entered.') }}
			</p>
			<NcPasswordField v-model="kennwort"
				:label="t('nis2cockpit', 'Password (at least 12 characters)')"
				:error="kennwortSchwach"
				:helper-text="kennwortSchwach ? t('nis2cockpit', 'This password is too simple. Use several words or more different characters.') : t('nis2cockpit', 'Several words are easy to remember and hard to guess, for example four random words.')"
				autocomplete="new-password" />
			<NcPasswordField v-model="kennwort2" :label="t('nis2cockpit', 'Repeat password')" autocomplete="new-password" />
			<NcNoteCard type="warning" :text="t('nis2cockpit', 'Without the password the copy cannot be opened. Keep the password separately, for example in a sealed envelope.')" />
			<template #actions>
				<NcButton variant="primary" :disabled="!kennwortGut(kennwort) || kennwort !== kennwort2 || erzeugen" @click="kopieErzeugen">
					{{ erzeugen ? t('nis2cockpit', 'Encrypting …') : t('nis2cockpit', 'Download') }}
				</NcButton>
			</template>
		</NcDialog>
	</div>
</template>

<script setup lang="ts">
import { showConfirmation, showSuccess } from '@nextcloud/dialogs'
import { getLanguage, translate as t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcPasswordField from '@nextcloud/vue/components/NcPasswordField'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { computed, onMounted, ref } from 'vue'
import { usePlus } from '../lizenz/usePlus.ts'
import { fehlerText, holen, senden, url } from './api.ts'
import { entschluesseln, htmlDatei, kennwortGut, kopieInhalt, verschluesseln } from './handbuchKopie.ts'
import PlusHinweis from './PlusHinweis.vue'
import { stand, standLaden } from './store.ts'
import { tagAusZeit, zeit } from './texte.ts'
import type { Abschnitt, Nachweis, Vorlage } from './typen.ts'

interface Entwurf {
	titel: string
	text: string
	eintraege: Array<{ rolle: string, name: string, vertretung: string, erreichbar: string, alternativ: string }>
	gruppen: Array<{ titel: string, text: string }>
}

const { hat } = usePlus()
const darf = computed(() => stand.value?.darf_bearbeiten ?? false)
const druckUrl = url('/handbuch/druck')
const abschnitte = ref<Abschnitt[]>([])
const vorlagen = ref<{ hinweis: string, vorlagen: Vorlage[] }>({ hinweis: '', vorlagen: [] })
const pruefungen = ref<Nachweis[]>([])
const laden = ref(true)
const fehler = ref('')
const formFehler = ref('')
const speichern = ref(false)
const bearbeiten = ref<number | null>(null)
const entwurf = ref<Entwurf | null>(null)
const neuOffen = ref(false)
const pruefungOffen = ref(false)
const pruefNotiz = ref('')
const kopieOffen = ref(false)
const kennwort = ref('')
const kennwort2 = ref('')
const erzeugen = ref(false)
const kennwortSchwach = computed(() => kennwort.value.length >= 12 && !kennwortGut(kennwort.value))

async function ladenAlles() {
	const r = await holen<{ abschnitte: Abschnitt[], vorlagen: { hinweis: string, vorlagen: Vorlage[] }, pruefungen: Nachweis[] }>('/api/handbuch')
	abschnitte.value = r.abschnitte
	vorlagen.value = r.vorlagen
	pruefungen.value = r.pruefungen
}

function bearbeitenStart(a: Abschnitt) {
	formFehler.value = ''
	bearbeiten.value = a.id
	entwurf.value = {
		titel: a.titel,
		text: a.inhalt.text ?? '',
		eintraege: (a.inhalt.eintraege ?? []).map((k) => ({ ...k })),
		gruppen: (a.inhalt.gruppen ?? []).map((g) => ({ titel: g.titel, text: g.punkte.join('\n') })),
	}
}

function inhaltAus(a: Abschnitt, e: Entwurf): Abschnitt['inhalt'] {
	if (a.typ === 'text') {
		return { text: e.text }
	}
	if (a.typ === 'kontakte') {
		return { eintraege: e.eintraege }
	}
	return { gruppen: e.gruppen.map((g) => ({ titel: g.titel, punkte: g.text.split('\n').map((p) => p.trim()).filter((p) => p !== '') })) }
}

async function sichern(a: Abschnitt) {
	speichern.value = true
	formFehler.value = ''
	try {
		const neu = await senden<Abschnitt>('put', `/api/handbuch/${a.id}`, { titel: entwurf.value!.titel, inhalt: inhaltAus(a, entwurf.value!) })
		abschnitte.value = abschnitte.value.map((x) => x.id === neu.id ? neu : x)
		bearbeiten.value = null
	} catch (e) {
		formFehler.value = fehlerText(e)
	} finally {
		speichern.value = false
	}
}

async function anlegen(daten: Record<string, string>) {
	speichern.value = true
	formFehler.value = ''
	try {
		const neu = await senden<Abschnitt>('post', '/api/handbuch', daten)
		abschnitte.value.push(neu)
		neuOffen.value = false
		bearbeitenStart(neu)
		standLaden()
	} catch (e) {
		formFehler.value = fehlerText(e)
	} finally {
		speichern.value = false
	}
}

async function loeschen(a: Abschnitt) {
	if (!await showConfirmation({ name: t('nis2cockpit', 'Delete section'), text: a.titel, labelConfirm: t('nis2cockpit', 'Delete'), labelReject: t('nis2cockpit', 'Cancel'), severity: 'error' })) {
		return
	}
	try {
		await senden('delete', `/api/handbuch/${a.id}`)
		abschnitte.value = abschnitte.value.filter((x) => x.id !== a.id)
		bearbeiten.value = null
		standLaden()
	} catch (e) {
		formFehler.value = fehlerText(e)
	}
}

async function schieben(i: number, richtung: number) {
	const neu = [...abschnitte.value]
	const [a] = neu.splice(i, 1)
	neu.splice(i + richtung, 0, a!)
	abschnitte.value = neu
	try {
		abschnitte.value = await senden<Abschnitt[]>('post', '/api/handbuch/reihenfolge', { ids: neu.map((x) => x.id) })
	} catch (e) {
		fehler.value = fehlerText(e)
	}
}

async function pruefen() {
	speichern.value = true
	try {
		const r = await senden<{ pruefungen: Nachweis[] }>('post', '/api/handbuch/pruefung', { notiz: pruefNotiz.value })
		pruefungen.value = r.pruefungen
		pruefungOffen.value = false
		pruefNotiz.value = ''
		showSuccess(t('nis2cockpit', 'Review recorded'))
		standLaden()
	} catch (e) {
		fehler.value = fehlerText(e)
	} finally {
		speichern.value = false
	}
}

async function kopieErzeugen() {
	erzeugen.value = true
	try {
		// Name der Einrichtung und Datum nur im verschlüsselten Teil; die Datei selbst trägt einen neutralen Titel
		const name = stand.value?.lage.einrichtung.name || ''
		const titel = t('nis2cockpit', 'Emergency handbook') + (name ? ' – ' + name : '')
		const erstellt = t('nis2cockpit', 'Created on {zeit}', { zeit: zeit(Math.floor(Date.now() / 1000)) })
		const klartext = kopieInhalt(titel, erstellt, abschnitte.value)
		const paket = await verschluesseln(klartext, kennwort.value)
		// Kontrolle: lässt sich die Kopie wieder öffnen?
		if (await entschluesseln(paket, kennwort.value) !== klartext) {
			throw new Error('kontrolle')
		}
		const html = htmlDatei(paket, {
			titel: t('nis2cockpit', 'Emergency handbook'),
			kennwort: t('nis2cockpit', 'Password'),
			oeffnen: t('nis2cockpit', 'Open'),
			falsch: t('nis2cockpit', 'The password is not correct.'),
			rolle: t('nis2cockpit', 'Role'),
			name: t('nis2cockpit', 'Name'),
			vertretung: t('nis2cockpit', 'Deputy'),
			erreichbar: t('nis2cockpit', 'Reachable'),
			alternativ: t('nis2cockpit', 'Alternative channel'),
		}, getLanguage())
		const a = document.createElement('a')
		a.href = URL.createObjectURL(new Blob([html], { type: 'text/html' }))
		a.download = 'notfallhandbuch-' + new Date().toISOString().slice(0, 10) + '.html'
		a.click()
		window.setTimeout(() => URL.revokeObjectURL(a.href), 10000)
		kopieOffen.value = false
		kennwort.value = ''
		kennwort2.value = ''
	} catch {
		fehler.value = t('nis2cockpit', 'The copy could not be created in this browser.')
	} finally {
		erzeugen.value = false
	}
}

onMounted(async () => {
	try {
		await ladenAlles()
	} catch (e) {
		fehler.value = fehlerText(e)
	} finally {
		laden.value = false
	}
})
</script>

<style scoped>
.n2-abschnitt {
	margin-bottom: 14px;
}

.n2-abschnitt__kopf {
	display: flex;
	justify-content: space-between;
	align-items: center;
	gap: 12px;
	margin-bottom: 8px;
}

.n2-abschnitt__kopf h3 {
	margin: 0;
	font-size: 16px;
	font-weight: 700;
}

.n2-abschnitt__fuss {
	margin-top: 12px;
}

.n2-luecke {
	flex: 1;
}

.n2-text {
	white-space: pre-wrap;
	margin: 0;
	max-width: 80ch;
}

.n2-textfeld :deep(textarea) {
	min-height: 260px;
}

h4 {
	margin: 12px 0 4px;
	font-weight: 700;
}

.n2-haken {
	margin: 0 0 8px;
}

.n2-haken li {
	position: relative;
	padding-left: 26px;
	margin: 4px 0;
}

.n2-haken li::before {
	content: "";
	position: absolute;
	left: 2px;
	top: 4px;
	width: 13px;
	height: 13px;
	border: 2px solid var(--color-border-dark);
	border-radius: 3px;
}

.n2-fehlt {
	color: var(--color-error-text, var(--color-error));
	font-style: italic;
}

.n2-kontakte {
	display: flex;
	flex-direction: column;
	gap: 10px;
	margin: 10px 0;
}

.n2-kontakt {
	display: grid;
	grid-template-columns: repeat(5, 1fr) auto;
	gap: 8px;
	align-items: end;
}

@media (max-width: 1000px) {
	.n2-kontakt {
		grid-template-columns: 1fr 1fr;
	}
}

.n2-gruppe-bearb {
	display: flex;
	flex-direction: column;
	gap: 6px;
	margin: 10px 0;
	padding: 10px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
}

.n2-vorlagen {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
	gap: 10px;
	margin: 12px 0;
}

.n2-vorlage {
	display: flex;
	flex-direction: column;
	gap: 4px;
	align-items: flex-start;
	text-align: left;
	height: auto;
	padding: 12px 14px;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large);
	background: var(--color-main-background);
	white-space: normal;
	cursor: pointer;
}

.n2-vorlage:hover {
	border-color: var(--color-primary-element);
}

.n2-pruefungen {
	margin-top: 12px;
}
</style>
