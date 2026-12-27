<!--
  - SPDX-FileCopyrightText: 2026 Calvin Walden
  - SPDX-License-Identifier: AGPL-3.0-or-later
  -->
<template>
	<details class="regex-palette">
		<summary>{{ t('files_prune', 'Pattern building blocks') }}</summary>
		<p>
			{{ t('files_prune', 'A pattern is written as /^…$/, where ^ is the start and $ the end of the file name. Letters, digits, - and _ stand for themselves. Choose a block to insert it.') }}
		</p>
		<ul>
			<li v-for="block in blocks" :key="block.code">
				<NcButton
					class="regex-palette__code"
					:disabled="disabled"
					:aria-label="t('files_prune', 'Insert: {description}', { description: block.description }, undefined, { escape: false })"
					@click="emit('insert', block.code)">
					<code>{{ block.code }}</code>
				</NcButton>
				<span>{{ block.description }}</span>
			</li>
		</ul>
		<p>
			{{ t('files_prune', 'Add i after the last / to ignore upper and lower case.') }}
		</p>
	</details>
</template>

<script setup>
import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'

defineProps({
	/** Whether blocks can be inserted at the moment */
	disabled: {
		type: Boolean,
		default: false,
	},
})

const emit = defineEmits(['insert'])

const blocks = [
	{ code: '\\d{4}-\\d{2}-\\d{2}', description: t('files_prune', 'Date with dashes, like 2026-12-26') },
	{ code: '\\d{8}', description: t('files_prune', 'Exactly 8 digits, like 20261226') },
	{ code: '\\d+', description: t('files_prune', 'Any number of digits, at least one') },
	{ code: '.*', description: t('files_prune', 'Any text, or nothing') },
	{ code: '\\.', description: t('files_prune', 'A dot. Without the backslash it means any character.') },
	{ code: '[a-z]+', description: t('files_prune', 'Lowercase letters, at least one') },
	{ code: '(zip|tar)', description: t('files_prune', 'One of several words') },
	{ code: '( \\(\\d+\\))?', description: t('files_prune', 'Optional copy number, like (1) after a space') },
]
</script>

<style scoped lang="scss">
.regex-palette {
	summary {
		cursor: pointer;
	}

	p {
		margin-block: 8px;
		color: var(--color-text-maxcontrast);
	}

	li {
		display: flex;
		align-items: center;
		gap: 12px;
		margin-block: 4px;
	}

	&__code {
		flex: 0 0 200px;
	}

	code {
		white-space: pre;
	}
}
</style>
