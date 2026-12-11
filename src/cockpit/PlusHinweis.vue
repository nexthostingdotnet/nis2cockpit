<!--
  - SPDX-FileCopyrightText: 2026 Friedl & Friedl GbR (Nexthosting)
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
<template>
	<div v-if="!hat(funktion)" class="n2-plus">
		<span class="n2-plus__marke">Plus</span>
		<span>{{ text }}</span>
		<a v-if="start.admin" :href="einstellungen" class="n2-plus__link">{{ t('nis2cockpit', 'Start trial or enter key') }}</a>
	</div>
</template>

<script setup lang="ts">
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { usePlus } from '../lizenz/usePlus.ts'
import { start } from './store.ts'

defineProps<{ funktion: string, text: string }>()
const { hat } = usePlus()
const einstellungen = generateUrl('/settings/admin/nis2cockpit')
</script>

<style scoped>
.n2-plus {
	display: flex;
	flex-wrap: wrap;
	gap: 8px 10px;
	align-items: center;
	padding: 10px 14px;
	margin: 8px 0 16px;
	border-radius: var(--border-radius-large);
	background: color-mix(in srgb, var(--color-primary-element) 7%, transparent);
	color: var(--color-main-text);
}

.n2-plus__marke {
	flex: none;
	padding: 0 8px;
	border-radius: var(--border-radius-pill);
	background: var(--color-primary-element);
	color: var(--color-primary-element-text);
	font-size: 0.8em;
	font-weight: 700;
	letter-spacing: 0.03em;
}

.n2-plus__link {
	margin-left: auto;
	color: var(--color-primary-element);
	font-weight: 600;
	text-decoration: underline;
}
</style>
