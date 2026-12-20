<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div class="n2-vf">
		<a href="#/vorfaelle" class="n2-zurueck">← {{ t('nis2cockpit', 'All incidents') }}</a>
		<div class="n2-kopf">
			<div>
				<span class="n2-vf__art">{{ artText(vorfall.art) }}</span>
				<h2>{{ vorfall.titel }}</h2>
				<p>{{ t('nis2cockpit', 'Aware since {zeit}', { zeit: zeit(vorfall.kenntnis) }) }} · {{ einschaetzungText(vorfall.einschaetzung) }}</p>
			</div>
			<div v-if="darf" class="n2-knoepfe">
				<NcButton @click="bearbeiten = true">
					{{ t('nis2cockpit', 'Edit') }}
				</NcButton>
				<NcButton v-if="vorfall.status === 'offen'" @click="abschliessen(true)">
					{{ t('nis2cockpit', 'Close incident') }}
				</NcButton>
				<NcButton v-else @click="abschliessen(false)">
					{{ t('nis2cockpit', 'Reopen') }}
				</NcButton>
			</div>
		</div>

		<NcNoteCard v-if="vorfall.einschaetzung === 'offen' && vorfall.status === 'offen'" type="warning">
			{{ t('nis2cockpit', 'Assess as soon as possible whether the incident is significant. The deadlines already run from the moment you became aware.') }}
		</NcNoteCard>
		<NcNoteCard v-if="fehler" type="error" :text="fehler" />

		<div v-if="profil" class="n2-vf__profil n2-karte">
			<div>
				<strong>{{ profil.titel }}</strong>
				<div class="n2-leise n2-klein">
					{{ profil.norm }}<template v-if="profil.stelle">
						· {{ profil.stelle }}
					</template>
				</div>
				<p v-if="profil.hinweis" class="n2-klein n2-vf__hinweis">
					{{ profil.hinweis }}
				</p>
			</div>
			<a v-if="profil.portal"
				class="n2-vf__portal"
				:href="profil.portal.url"
				target="_blank"
				rel="noopener noreferrer">
				{{ profil.portal.titel || t('nis2cockpit', 'Reporting channel') }} ↗
				<span class="n2-vf__host">{{ host(profil.portal.url) }}</span>
			</a>
		</div>

		<ol v-if="profil" class="n2-zeitleiste">
			<li v-for="s in profil.schritte"
				:key="s.id"
				class="n2-schritt"
				:class="'n2-schritt--' + ampelVon(s.id)">
				<button :id="'n2-kopf-' + s.id"
					type="button"
					class="n2-schritt__kopf"
					data-test="schritt-kopf"
					:aria-expanded="offen === s.id ? 'true' : 'false'"
					:aria-controls="'n2-schritt-' + s.id"
					@click="offen = offen === s.id ? null : s.id">
					<span class="n2-schritt__punkt" />
					<span class="n2-schritt__titel">
						<strong>{{ s.titel }}</strong>
						<span class="n2-leise n2-klein">
							{{ fristDauer(s.frist) }}<template v-if="s.bezug !== 'kenntnis'">
								· {{ t('nis2cockpit', 'after “{schritt}”', { schritt: titelVon(s.bezug) }) }}
							</template>
							<template v-if="s.optional">
								· {{ t('nis2cockpit', 'only if needed') }}
							</template>
						</span>
					</span>
					<span class="n2-schritt__uhr">
						<template v-if="f(s.id).erledigt">
							<span class="n2-chip n2-chip--erledigt">✓ {{ t('nis2cockpit', 'done') }}</span>
							<span class="n2-leise n2-klein">{{ zeit(f(s.id).erledigt!) }}</span>
						</template>
						<template v-else-if="f(s.id).faellig !== null">
							<span class="n2-schritt__rest">
								<NcIconSvgWrapper :svg="ICONS.vorfall" :size="18" inline />
								{{ restText(f(s.id).faellig!, uhr) }}
							</span>
							<span class="n2-leise n2-klein">
								{{ f(s.id).vorlaeufig ? t('nis2cockpit', 'provisionally') + ' ' : '' }}{{ t('nis2cockpit', 'due {zeit}', { zeit: zeit(f(s.id).faellig!) }) }}
							</span>
						</template>
						<span v-else class="n2-leise n2-klein">{{ t('nis2cockpit', 'no fixed deadline') }}</span>
					</span>
				</button>
				<div v-if="f(s.id).faellig !== null && !f(s.id).erledigt" class="n2-schritt__fortschritt">
					<i :style="{ width: (anteil(f(s.id), uhr) * 100).toFixed(1) + '%' }" />
				</div>

				<div v-show="offen === s.id"
					:id="'n2-schritt-' + s.id"
					class="n2-schritt__inhalt">
					<p v-if="s.beschreibung" class="n2-vf__beschreibung">
						{{ s.beschreibung }}
					</p>
					<div class="n2-formular">
						<NcTextArea v-for="feld in s.felder"
							:key="feld.id"
							v-model="entwurf[s.id]!.werte[feld.id]"
							class="n2-breit"
							:label="feld.titel"
							:helper-text="feld.hilfe"
							:disabled="!darf"
							:maxlength="10000"
							resize="vertical" />
						<NcTextField v-model="entwurf[s.id]!.referenz"
							:label="t('nis2cockpit', 'Reference of the authority (optional)')"
							:disabled="!darf"
							:maxlength="200" />
						<NcTextArea v-model="entwurf[s.id]!.notiz"
							:label="t('nis2cockpit', 'Internal note')"
							:disabled="!darf"
							:maxlength="10000"
							resize="vertical" />
					</div>
					<div class="n2-schritt__aktionen">
						<NcButton v-if="s.felder.length" @click="kopieren(s.id)">
							{{ kopiert === s.id ? t('nis2cockpit', 'Copied') : t('nis2cockpit', 'Copy text for the report') }}
						</NcButton>
						<template v-if="darf">
							<NcButton :disabled="speichern" @click="schrittSpeichern(s.id, null)">
								{{ t('nis2cockpit', 'Save') }}
							</NcButton>
							<NcButton v-if="!f(s.id).erledigt"
								variant="primary"
								:disabled="speichern"
								@click="schrittSpeichern(s.id, true)">
								{{ t('nis2cockpit', 'Mark as submitted') }}
							</NcButton>
							<NcButton v-else :disabled="speichern" @click="schrittSpeichern(s.id, false)">
								{{ t('nis2cockpit', 'Mark as not done') }}
							</NcButton>
						</template>
					</div>
					<p class="n2-leise n2-klein">
						{{ t('nis2cockpit', 'Submit the report yourself through the reporting channel of the authority. The cockpit only prepares the text and records when it was done.') }}
					</p>
				</div>
			</li>
		</ol>

		<section v-if="vorfall.beschreibung" class="n2-karte n2-vf__intern">
			<h3>{{ t('nis2cockpit', 'Internal description') }}</h3>
			<p>{{ vorfall.beschreibung }}</p>
		</section>

		<NcDialog v-if="bearbeiten"
			:name="t('nis2cockpit', 'Edit incident')"
			size="normal"
			@closing="bearbeiten = false">
			<div class="n2-formular">
				<NcTextField v-model="form.titel"
					class="n2-breit"
					:label="t('nis2cockpit', 'Short title')"
					:maxlength="200" />
				<NcDateTimePickerNative id="n2-kenntnis-aendern"
					v-model="form.kenntnis"
					type="datetime-local"
					:label="t('nis2cockpit', 'Aware since')" />
				<NcSelect v-model="form.einschaetzung"
					:options="einschaetzungen"
					:input-label="t('nis2cockpit', 'Own assessment')"
					:clearable="false"
					label="label" />
				<NcTextArea v-model="form.beschreibung"
					class="n2-breit"
					:label="t('nis2cockpit', 'What happened? (internal)')"
					:maxlength="20000"
					resize="vertical" />
			</div>
			<template #actions>
				<NcButton variant="error" @click="loeschen">
					{{ t('nis2cockpit', 'Delete incident') }}
				</NcButton>
				<NcButton variant="primary" :disabled="speichern || !form.titel.trim()" @click="vorfallSpeichern()">
					{{ t('nis2cockpit', 'Save') }}
				</NcButton>
			</template>
		</NcDialog>
	</div>
</template>

<script setup lang="ts">
import { showConfirmation } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import { confirmPassword, PasswordConfirmationCancelledError } from '@nextcloud/password-confirmation'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDateTimePickerNative from '@nextcloud/vue/components/NcDateTimePickerNative'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcSelect from '@nextcloud/vue/components/NcSelect'
import NcTextArea from '@nextcloud/vue/components/NcTextArea'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { computed, reactive, ref, watch } from 'vue'
import { fehlerText, senden } from './api.ts'
import { ICONS } from './icons.ts'
import { stand, useUhr } from './store.ts'
import { artText, einschaetzungText, fristDauer, restText, zeit } from './texte.ts'
import type { Frist, SchrittStand, Vorfall } from './typen.ts'
import { alsDatum, alsSekunden, ampel, anteil } from './uhr.ts'

const props = defineProps<{ vorfall: Vorfall }>()
const emit = defineEmits<{ geaendert: [v: Vorfall], geloescht: [id: number] }>()
const uhr = useUhr()
const darf = computed(() => stand.value?.darf_bearbeiten ?? false)
const profil = computed(() => props.vorfall.profil)
const offen = ref<string | null>(null)
const speichern = ref(false)
const fehler = ref('')
const kopiert = ref<string | null>(null)
const bearbeiten = ref(false)
const entwurf = reactive<Record<string, SchrittStand>>({})

const einschaetzungen = ['offen', 'ja', 'nein'].map((id) => ({ id, label: einschaetzungText(id) }))
const form = ref(formAus(props.vorfall))

function formAus(v: Vorfall) {
	return { titel: v.titel, beschreibung: v.beschreibung, kenntnis: alsDatum(v.kenntnis), einschaetzung: einschaetzungen.find((e) => e.id === v.einschaetzung)! }
}

const LEER: Frist = { faellig: null, ab: null, vorlaeufig: false, erledigt: null, optional: false }

function f(id: string): Frist {
	return props.vorfall.fristen[id] ?? LEER
}

function ampelVon(id: string) {
	return ampel(f(id), uhr.value)
}

/** Ziel des Portal-Links sichtbar machen (nur der Rechnername). */
function host(adresse: string): string {
	try {
		return new URL(adresse).host
	} catch {
		return ''
	}
}

function titelVon(id: string): string {
	return profil.value?.schritte.find((s) => s.id === id)?.titel ?? id
}

// Entwürfe der Schritte aus dem gespeicherten Stand (neu, wenn sich der Vorfall ändert)
watch(() => props.vorfall, (v) => {
	for (const s of v.profil?.schritte ?? []) {
		const st = v.schritte[s.id]
		entwurf[s.id] = { erledigt: st?.erledigt ?? null, referenz: st?.referenz ?? '', notiz: st?.notiz ?? '', werte: { ...(st?.werte ?? {}) } }
	}
	form.value = formAus(v)
	// erster offener Pflichtschritt aufgeklappt
	if (offen.value === null && v.status === 'offen') {
		offen.value = v.profil?.schritte.find((s) => !s.optional && !v.fristen[s.id]?.erledigt)?.id ?? null
	}
}, { immediate: true })

async function schrittSpeichern(id: string, erledigt: boolean | null) {
	const e = entwurf[id]!
	speichern.value = true
	fehler.value = ''
	try {
		const neu = await senden<Vorfall>('put', `/api/vorfaelle/${props.vorfall.id}/schritte/${id}`, {
			erledigt: erledigt ?? f(id).erledigt !== null,
			referenz: e.referenz,
			notiz: e.notiz,
			werte: e.werte,
		})
		emit('geaendert', neu)
	} catch (err) {
		fehler.value = fehlerText(err)
	} finally {
		speichern.value = false
	}
}

async function kopieren(id: string) {
	const s = profil.value?.schritte.find((x) => x.id === id)
	if (!s) {
		return
	}
	const teile = [s.titel, '']
	for (const feld of s.felder) {
		teile.push(feld.titel, (entwurf[id]!.werte[feld.id] ?? '').trim() || '–', '')
	}
	try {
		await navigator.clipboard.writeText(teile.join('\n').trim())
		kopiert.value = id
		window.setTimeout(() => { kopiert.value = null }, 2500)
	} catch {
		fehler.value = t('nis2cockpit', 'The browser did not allow copying. Select the text and copy it by hand.')
	}
}

async function vorfallSpeichern(status?: 'offen' | 'abgeschlossen') {
	speichern.value = true
	fehler.value = ''
	try {
		const neu = await senden<Vorfall>('put', `/api/vorfaelle/${props.vorfall.id}`, {
			titel: form.value.titel,
			beschreibung: form.value.beschreibung,
			kenntnis: alsSekunden(form.value.kenntnis),
			einschaetzung: form.value.einschaetzung.id,
			status: status ?? props.vorfall.status,
		})
		bearbeiten.value = false
		emit('geaendert', neu)
	} catch (err) {
		fehler.value = fehlerText(err)
	} finally {
		speichern.value = false
	}
}

function abschliessen(zu: boolean) {
	vorfallSpeichern(zu ? 'abgeschlossen' : 'offen')
}

async function loeschen() {
	const ja = await showConfirmation({
		name: t('nis2cockpit', 'Delete incident'),
		text: t('nis2cockpit', 'Delete this incident with all notes? The activity log keeps the title, the time of awareness and the completed steps. You will be asked for your password.'),
		labelConfirm: t('nis2cockpit', 'Delete'),
		labelReject: t('nis2cockpit', 'Cancel'),
		severity: 'error',
	})
	if (!ja) {
		return
	}
	try {
		await confirmPassword()
		await senden('delete', `/api/vorfaelle/${props.vorfall.id}`)
		bearbeiten.value = false
		emit('geloescht', props.vorfall.id)
	} catch (err) {
		if (err instanceof PasswordConfirmationCancelledError) {
			return
		}
		fehler.value = fehlerText(err)
	}
}
</script>

<style scoped>
.n2-zurueck {
	display: inline-block;
	margin: 4px 0 0;
	color: var(--color-text-maxcontrast);
}

.n2-vf__art {
	font-size: 0.8em;
	text-transform: uppercase;
	letter-spacing: 0.05em;
	color: var(--color-text-maxcontrast);
}

/* Auf schmalen Flächen rutscht der Behördenlink unter den Profiltext (flex-wrap). */
.n2-vf__profil {
	display: flex;
	flex-wrap: wrap;
	justify-content: space-between;
	align-items: flex-start;
	gap: 12px 16px;
	margin-bottom: 20px;
}

.n2-vf__profil > div {
	flex: 1 1 20rem;
	min-width: 0;
	overflow-wrap: anywhere;
}

.n2-vf__hinweis {
	margin: 8px 0 0;
	max-width: 70ch;
}

.n2-vf__portal {
	flex: 0 1 auto;
	max-width: 100%;
	box-sizing: border-box;
	overflow-wrap: anywhere;
	padding: 8px 14px;
	border-radius: var(--border-radius-element, 8px);
	border: 1px solid var(--color-primary-element);
	color: var(--color-primary-element);
	font-weight: 600;
}

.n2-vf__host {
	display: block;
	font-size: 0.8em;
	font-weight: 400;
	color: var(--color-text-maxcontrast);
}

.n2-zeitleiste {
	display: flex;
	flex-direction: column;
	gap: 10px;
	margin: 0 0 24px;
	padding: 0;
	list-style: none;
	container-type: inline-size;
}

.n2-schritt {
	border: 1px solid var(--color-border);
	border-left: 5px solid var(--color-border-dark);
	border-radius: var(--border-radius-container-large, 12px);
	background: var(--color-main-background);
	overflow: hidden;
}

.n2-schritt--laeuft {
	border-left-color: var(--color-primary-element);
}

.n2-schritt--knapp {
	border-left-color: var(--color-element-warning, var(--color-warning));
}

.n2-schritt--ueber {
	border-left-color: var(--color-element-error, var(--color-error));
}

.n2-schritt--erledigt {
	border-left-color: var(--color-element-success, var(--color-success));
}

/* Schaltfläche mit aria-expanded; die Nextcloud-Grundregeln für button werden zurückgesetzt. */
.n2-schritt__kopf {
	display: grid;
	grid-template-columns: 14px minmax(0, 1fr) auto;
	gap: 14px;
	align-items: center;
	width: 100%;
	min-height: 0;
	margin: 0;
	padding: 14px 18px;
	border: 0;
	border-radius: 0;
	background: transparent;
	color: var(--color-main-text);
	font: inherit;
	font-weight: normal;
	text-align: start;
	white-space: normal;
	cursor: pointer;
}

.n2-schritt__kopf:hover {
	background: var(--color-background-hover);
}

.n2-schritt__kopf:focus-visible {
	outline: 2px solid var(--color-main-text);
	outline-offset: -4px;
	box-shadow: none;
}

@container (max-width: 520px) {
	.n2-schritt__kopf {
		grid-template-columns: 14px minmax(0, 1fr);
		gap: 6px 12px;
	}

	.n2-schritt__kopf .n2-schritt__uhr {
		grid-column: 2;
		align-items: flex-start;
		text-align: start;
	}

	.n2-schritt .n2-schritt__inhalt {
		padding-inline-start: 18px;
	}
}

.n2-schritt__punkt {
	width: 12px;
	height: 12px;
	border-radius: 50%;
	background: var(--color-border-dark);
}

.n2-schritt--laeuft .n2-schritt__punkt {
	background: var(--color-primary-element);
}

.n2-schritt--knapp .n2-schritt__punkt {
	background: var(--color-element-warning, var(--color-warning));
}

.n2-schritt--ueber .n2-schritt__punkt {
	background: var(--color-element-error, var(--color-error));
	box-shadow: 0 0 0 4px color-mix(in srgb, var(--color-error) 20%, transparent);
}

.n2-schritt--erledigt .n2-schritt__punkt {
	background: var(--color-element-success, var(--color-success));
}

.n2-schritt__titel {
	display: flex;
	flex-direction: column;
}

.n2-schritt__uhr {
	display: flex;
	flex-direction: column;
	align-items: flex-end;
	text-align: right;
}

.n2-schritt__rest {
	display: inline-flex;
	align-items: center;
	gap: 6px;
	font-size: 20px;
	font-weight: 700;
	font-variant-numeric: tabular-nums;
	letter-spacing: -0.01em;
}

.n2-schritt--ueber .n2-schritt__rest {
	color: var(--color-error-text, var(--color-error));
}

.n2-schritt--knapp .n2-schritt__rest {
	color: var(--color-warning-text, var(--color-warning));
}

.n2-schritt__fortschritt {
	height: 3px;
	background: var(--color-background-dark);
}

.n2-schritt__fortschritt i {
	display: block;
	height: 100%;
	background: currentColor;
	color: var(--color-primary-element);
}

.n2-schritt--knapp .n2-schritt__fortschritt i {
	color: var(--color-warning-text, var(--color-warning));
}

.n2-schritt--ueber .n2-schritt__fortschritt i {
	color: var(--color-error-text, var(--color-error));
}

.n2-schritt__inhalt {
	padding: 12px 18px 18px 46px;
	border-top: 1px solid var(--color-border);
}

.n2-vf__beschreibung {
	margin: 0 0 12px;
	max-width: 75ch;
}

.n2-schritt__aktionen {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
	margin: 14px 0 8px;
}

.n2-vf__intern p {
	white-space: pre-wrap;
	margin: 6px 0 0;
}

.n2-vf__intern h3 {
	margin: 0;
	font-size: 16px;
}
</style>
