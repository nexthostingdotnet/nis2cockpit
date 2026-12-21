<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div>
		<div class="n2-kopf">
			<div>
				<h2>{{ t('nis2cockpit', 'Austria: self-declaration') }}</h2>
				<p>{{ t('nis2cockpit', 'Checklist to prepare the self-declaration. You submit the self-declaration itself to the authority.') }}</p>
			</div>
		</div>
		<PlusHinweis funktion="at_modul" :text="t('nis2cockpit', 'With Plus you get the maintained checklist for the Austrian self-declaration, with guidance for each point.')" />

		<NcLoadingIcon v-if="laden" :size="32" />
		<NcNoteCard v-else-if="fehler" type="error" :text="fehler" />
		<template v-else-if="daten">
			<p v-if="daten.hinweis" class="n2-leise n2-klein n2-hinweis">
				{{ daten.hinweis }}
			</p>
			<p v-if="daten.stand" class="n2-leise n2-klein">
				{{ t('nis2cockpit', 'Version {v} of {stand}', { v: daten.version ?? '', stand: tag(daten.stand) }) }}
			</p>
			<div v-if="!daten.gruppen.length" class="n2-leer">
				{{ t('nis2cockpit', 'The checklist has not been fetched yet. An administrator can fetch it on the Organisation page.') }}
			</div>
			<div v-else class="n2-fortschritt">
				<strong>{{ erledigt }}/{{ gesamt }}</strong>
				<span class="n2-leise">{{ t('nis2cockpit', 'points assessed') }}</span>
				<div class="n2-balken">
					<i :style="{ width: (gesamt ? erledigt / gesamt * 100 : 0) + '%' }" />
				</div>
			</div>

			<section v-for="g in daten.gruppen" :key="g.id" class="n2-karte n2-gruppe">
				<h3>{{ g.titel }}</h3>
				<div v-for="p in g.punkte" :key="p.id" class="n2-punkt">
					<div class="n2-punkt__text">
						<strong>{{ p.titel }}</strong>
						<p v-if="p.hilfe" class="n2-leise n2-klein">
							{{ p.hilfe }}
						</p>
						<NcTextField v-if="offen === p.id"
							v-model="notiz"
							:label="t('nis2cockpit', 'Note (where is it documented?)')"
							:maxlength="2000"
							@keyup.enter="setzen(p, p.status)" />
						<p v-else-if="p.notiz" class="n2-klein n2-notiz">
							{{ p.notiz }}
						</p>
					</div>
					<div class="n2-punkt__wahl">
						<select :value="p.status"
							:disabled="!darf || !daten.plus"
							:aria-label="t('nis2cockpit', 'Status of {punkt}', { punkt: p.titel })"
							:class="'n2-wahl--' + p.status"
							@change="setzen(p, ($event.target as HTMLSelectElement).value)">
							<option v-for="s in STATI" :key="s.id" :value="s.id">
								{{ s.label }}
							</option>
						</select>
						<NcButton v-if="darf && daten.plus"
							variant="tertiary"
							@click="offen === p.id ? setzen(p, p.status) : notizOeffnen(p)">
							{{ offen === p.id ? t('nis2cockpit', 'Save note') : t('nis2cockpit', 'Note') }}
						</NcButton>
					</div>
				</div>
			</section>
		</template>
	</div>
</template>

<script setup lang="ts">
import { translate as t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcNoteCard from '@nextcloud/vue/components/NcNoteCard'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { computed, onMounted, ref } from 'vue'
import { fehlerText, holen, senden } from './api.ts'
import PlusHinweis from './PlusHinweis.vue'
import { stand } from './store.ts'
import { tag } from './texte.ts'
import type { Oesterreich, OesterreichPunkt } from './typen.ts'

const STATI = [
	{ id: 'offen', label: t('nis2cockpit', 'not assessed') },
	{ id: 'ja', label: t('nis2cockpit', 'in place') },
	{ id: 'teilweise', label: t('nis2cockpit', 'partly') },
	{ id: 'nein', label: t('nis2cockpit', 'not in place') },
	{ id: 'nicht_anwendbar', label: t('nis2cockpit', 'not applicable') },
]

const darf = computed(() => stand.value?.darf_bearbeiten ?? false)
const daten = ref<Oesterreich | null>(null)
const laden = ref(true)
const fehler = ref('')
const offen = ref<string | null>(null)
const notiz = ref('')

const alle = computed(() => daten.value?.gruppen.flatMap((g) => g.punkte) ?? [])
const gesamt = computed(() => alle.value.length)
const erledigt = computed(() => alle.value.filter((p) => p.status !== 'offen').length)

function notizOeffnen(p: OesterreichPunkt) {
	offen.value = p.id
	notiz.value = p.notiz
}

async function setzen(p: OesterreichPunkt, status: string) {
	fehler.value = ''
	try {
		daten.value = await senden<Oesterreich>('put', `/api/oesterreich/${p.id}`, { status, notiz: offen.value === p.id ? notiz.value : p.notiz })
		offen.value = null
	} catch (e) {
		fehler.value = fehlerText(e)
	}
}

onMounted(async () => {
	try {
		daten.value = await holen<Oesterreich>('/api/oesterreich')
	} catch (e) {
		fehler.value = fehlerText(e)
	} finally {
		laden.value = false
	}
})
</script>

<style scoped>
.n2-hinweis {
	max-width: 80ch;
}

.n2-fortschritt {
	display: flex;
	align-items: center;
	gap: 10px;
	margin: 12px 0 18px;
}

.n2-balken {
	flex: 1;
	max-width: 360px;
	height: 8px;
	border-radius: 4px;
	background: var(--color-background-dark);
	overflow: hidden;
}

.n2-balken i {
	display: block;
	height: 100%;
	background: var(--color-primary-element);
}

.n2-gruppe {
	margin-bottom: 14px;
}

.n2-gruppe h3 {
	margin: 0 0 8px;
	font-size: 16px;
	font-weight: 700;
}

.n2-punkt {
	display: flex;
	justify-content: space-between;
	align-items: flex-start;
	gap: 16px;
	padding: 10px 0;
	border-top: 1px solid var(--color-border);
}

.n2-punkt__text {
	flex: 1;
	max-width: 80ch;
}

.n2-punkt__text p {
	margin: 2px 0 0;
}

.n2-notiz {
	font-style: italic;
}

.n2-punkt__wahl {
	display: flex;
	flex-direction: column;
	align-items: flex-end;
	gap: 4px;
}

.n2-punkt__wahl select {
	min-width: 160px;
}

@media (max-width: 700px) {
	.n2-punkt {
		flex-direction: column;
	}

	.n2-punkt__wahl {
		flex-flow: row wrap;
		align-items: center;
	}
}

.n2-wahl--ja {
	border-color: var(--color-element-success, var(--color-success));
}

.n2-wahl--teilweise {
	border-color: var(--color-element-warning, var(--color-warning));
}

.n2-wahl--nein {
	border-color: var(--color-element-error, var(--color-error));
}
</style>
