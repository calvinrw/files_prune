<!--
  - SPDX-FileCopyrightText: Joas Schilling <coding@schilljs.com>
  - SPDX-FileCopyrightText: 2026 Calvin Walden
  - SPDX-License-Identifier: AGPL-3.0-only
  -
  - Adapted from https://github.com/nextcloud/files_retention
  -->
<template>
	<NcSettingsSection
		:name="t('files_prune', 'Prune old backups')"
		:description="t('files_prune', 'Once a day, delete older files from folders that collect periodic backups. Only files directly inside the folder whose name matches the pattern are deleted, and the newest ones are always kept.')">
		<ul v-if="rules.length" class="prune-rules">
			<li v-for="rule in rules" :key="rule.id" class="prune-rule">
				<div class="prune-rule__text">
					<strong>{{ rule.folder ?? t('files_prune', 'Folder not available') }}</strong>
					<code>{{ rule.pattern }}</code>
					<span>{{ describe(rule) }}</span>
				</div>
				<NcButton
					:disabled="busy || rule.folder === null"
					@click="showPreview(rule)">
					{{ t('files_prune', 'Preview') }}
				</NcButton>
				<NcButton
					:disabled="busy"
					:aria-label="t('files_prune', 'Edit rule for {folder}', { folder: rule.folder ?? '' }, undefined, { escape: false, sanitize: false })"
					@click="onEdit(rule)">
					{{ t('files_prune', 'Edit') }}
				</NcButton>
				<NcButton
					variant="error"
					:disabled="busy"
					:aria-label="t('files_prune', 'Delete rule for {folder}', { folder: rule.folder ?? '' }, undefined, { escape: false, sanitize: false })"
					@click="onDelete(rule)">
					{{ t('files_prune', 'Delete rule') }}
				</NcButton>
			</li>
		</ul>
		<p v-else-if="!busy" class="prune-hint">
			{{ t('files_prune', 'You have no rules yet.') }}
		</p>

		<h3 ref="formHeading" tabindex="-1">
			{{ editedId === null ? t('files_prune', 'New rule') : t('files_prune', 'Edit rule') }}
		</h3>
		<form class="prune-form" @submit.prevent="onSave">
			<div class="prune-form__folder">
				<NcButton :disabled="busy" @click="onPickFolder">
					{{ t('files_prune', 'Choose folder') }}
				</NcButton>
				<strong>{{ folder || t('files_prune', 'No folder chosen') }}</strong>
			</div>
			<NcTextField
				ref="patternField"
				v-model="pattern"
				:disabled="busy"
				:label="t('files_prune', 'File name pattern (regular expression)')"
				:helperText="t('files_prune', 'Files with other names are never deleted.')" />
			<RegexPalette :disabled="busy" @insert="insertIntoPattern" />
			<NcTextField
				v-model="keepCount"
				type="number"
				min="1"
				:disabled="busy"
				:label="t('files_prune', 'Number of newest files to keep')" />
			<NcTextField
				v-model="minAgeDays"
				type="number"
				min="0"
				:disabled="busy"
				:label="t('files_prune', 'Only delete files older than this many days')"
				:helperText="t('files_prune', 'Use 0 to delete everything except the newest files. Age and order come from the modification date, not from dates in the file name.')" />
			<NcTextField
				v-model="ignoreSmallerPercent"
				type="number"
				min="0"
				max="99"
				:disabled="busy"
				:label="t('files_prune', 'Do not count files this many percent smaller than the others')"
				:helperText="t('files_prune', 'Much smaller files are probably interrupted backups, so another file is kept in their place. Compares with the average size of the other matching files. Use 0 to count all files.')" />
			<div class="prune-form__buttons">
				<NcButton :disabled="busy || !complete" @click="showPreview(newRule)">
					{{ t('files_prune', 'Preview') }}
				</NcButton>
				<NcButton type="submit" variant="primary" :disabled="busy || !complete">
					{{ editedId === null ? t('files_prune', 'Create rule') : t('files_prune', 'Save changes') }}
				</NcButton>
				<NcButton v-if="editedId !== null" :disabled="busy" @click="resetForm">
					{{ t('files_prune', 'Cancel') }}
				</NcButton>
			</div>
		</form>

		<div v-if="preview" class="prune-preview">
			<h3 ref="previewHeading" tabindex="-1">
				{{ t('files_prune', 'Preview for {folder}', { folder: preview.folder }, undefined, { escape: false, sanitize: false }) }}
			</h3>
			<p v-if="!preview.keep.length && !preview.delete.length">
				{{ t('files_prune', 'No file in this folder matches the pattern.') }}
			</p>
			<template v-for="list in previewLists" :key="list.title">
				<h4>{{ list.title }}</h4>
				<ul>
					<li v-for="file in list.files" :key="file.name">
						{{ file.name }} ({{ formatFileSize(file.size) }}, {{ formatDate(file.mtime) }})
						<strong v-if="file.smallerByPercent !== null" class="prune-preview__small">
							{{ t('files_prune', 'Possibly incomplete, not counted: {percent}% smaller than the others', { percent: file.smallerByPercent }) }}
						</strong>
					</li>
				</ul>
			</template>
		</div>
	</NcSettingsSection>
</template>

<script setup>
import { getFilePickerBuilder, showError, showSuccess } from '@nextcloud/dialogs'
import { formatFileSize } from '@nextcloud/files'
import { getCanonicalLocale, n, t } from '@nextcloud/l10n'
import { getLoggerBuilder } from '@nextcloud/logger'
import { computed, nextTick, onMounted, ref, useTemplateRef, watch } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcSettingsSection from '@nextcloud/vue/components/NcSettingsSection'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import RegexPalette from './RegexPalette.vue'
import { createRule, deleteRule, fetchRules, previewRule, updateRule } from './api.js'

const logger = getLoggerBuilder().setApp('files_prune').detectUser().build()

const patternExample = '/^backup-.*\\.zip$/'

const busy = ref(true)
const rules = ref([])
const preview = ref(null)

const formHeading = useTemplateRef('formHeading')
const patternField = useTemplateRef('patternField')
const previewHeading = useTemplateRef('previewHeading')

// ID of the rule in the form, null for a new one
const editedId = ref(null)
const folder = ref('')
const pattern = ref('')
const keepCount = ref('3')
const minAgeDays = ref('0')
const ignoreSmallerPercent = ref('25')

const newRule = computed(() => ({
	folder: folder.value,
	pattern: pattern.value.trim(),
	keepCount: Number(keepCount.value),
	minAgeDays: Number(minAgeDays.value),
	ignoreSmallerPercent: Number(ignoreSmallerPercent.value),
}))

const complete = computed(() => newRule.value.folder !== ''
	&& newRule.value.pattern !== ''
	&& Number.isInteger(newRule.value.keepCount)
	&& newRule.value.keepCount >= 1
	&& minAgeDays.value !== ''
	&& Number.isInteger(newRule.value.minAgeDays)
	&& newRule.value.minAgeDays >= 0
	&& ignoreSmallerPercent.value !== ''
	&& Number.isInteger(newRule.value.ignoreSmallerPercent)
	&& newRule.value.ignoreSmallerPercent >= 0
	&& newRule.value.ignoreSmallerPercent <= 99)

const previewLists = computed(() => [
	{ title: t('files_prune', 'Would be deleted ({size})', { size: totalSize(preview.value.delete) }), files: preview.value.delete },
	{ title: t('files_prune', 'Would be kept ({size})', { size: totalSize(preview.value.keep) }), files: preview.value.keep },
].filter((list) => list.files.length > 0))

// A preview of other settings would be misleading
watch(newRule, () => {
	preview.value = null
})

onMounted(() => run(async () => {
	rules.value = await fetchRules()
}, t('files_prune', 'Could not load your rules')))

/**
 * @param {object[]} files Files to add up
 */
function totalSize(files) {
	return formatFileSize(files.reduce((sum, file) => sum + file.size, 0))
}

/**
 * @param {number} mtime Unix timestamp in seconds
 */
function formatDate(mtime) {
	return new Date(mtime * 1000).toLocaleString(getCanonicalLocale(), { dateStyle: 'medium', timeStyle: 'short' })
}

/**
 * @param {object} rule Saved rule
 */
function describe(rule) {
	const parts = [n('files_prune', 'Keeps the newest file', 'Keeps the newest %n files', rule.keepCount)]
	if (rule.minAgeDays > 0) {
		parts.push(n('files_prune', 'deletes others after %n day', 'deletes others after %n days', rule.minAgeDays))
	}
	if (rule.ignoreSmallerPercent > 0) {
		parts.push(t('files_prune', 'does not count files more than {percent}% smaller', { percent: rule.ignoreSmallerPercent }))
	}
	return parts.join(', ')
}

/**
 * Block the form while a request is running and explain what went wrong when it fails
 *
 * @param {() => Promise<void>} action What to do
 * @param {string} fallback Message for errors that are not about one of the fields
 */
async function run(action, fallback) {
	busy.value = true
	try {
		await action()
	} catch (error) {
		const messages = {
			folder: t('files_prune', 'This folder cannot be used. Rules only work for folders you own, not for shared folders or external storage.'),
			pattern: t('files_prune', 'The pattern is not a valid regular expression. It needs a delimiter at both ends, for example {example}', { example: patternExample }, undefined, { escape: false }),
			keepCount: t('files_prune', 'The number of files to keep is not valid'),
			minAgeDays: t('files_prune', 'The number of days is not valid'),
			ignoreSmallerPercent: t('files_prune', 'The percentage has to be between 0 and 99'),
		}
		showError(messages[error.response?.data?.ocs?.data?.error] ?? fallback)
		logger.error(fallback, { error })
	} finally {
		busy.value = false
	}
}

/**
 * Let the user choose a folder
 */
async function onPickFolder() {
	try {
		folder.value = await getFilePickerBuilder(t('files_prune', 'Choose the folder with the backups'))
			.setMultiSelect(false)
			.setMimeTypeFilter(['httpd/unix-directory'])
			.allowDirectories(true)
			.addButton({
				label: t('files_prune', 'Choose'),
				variant: 'primary',
				callback: () => {},
			})
			.build()
			.pick()
	} catch {
		// Closed without choosing a folder
	}
}

/**
 * @param {object} rule Saved or new rule
 */
function showPreview(rule) {
	return run(async () => {
		preview.value = { folder: rule.folder, ...await previewRule(rule) }

		// The preview is below the form, so it would often open out of sight
		await nextTick()
		previewHeading.value?.focus({ preventScroll: true })
		previewHeading.value?.scrollIntoView({ block: 'start' })
	}, t('files_prune', 'Could not load the preview'))
}

/**
 * Empty the form for a new rule
 */
function resetForm() {
	editedId.value = null
	folder.value = ''
	pattern.value = ''
	keepCount.value = '3'
	minAgeDays.value = '0'
	ignoreSmallerPercent.value = '25'
}

/**
 * Load a saved rule into the form
 *
 * @param {object} rule Saved rule
 */
async function onEdit(rule) {
	editedId.value = rule.id
	folder.value = rule.folder ?? ''
	pattern.value = rule.pattern
	keepCount.value = String(rule.keepCount)
	minAgeDays.value = String(rule.minAgeDays)
	ignoreSmallerPercent.value = String(rule.ignoreSmallerPercent)

	await nextTick()
	formHeading.value.focus()
}

/**
 * Insert a building block at the cursor
 *
 * @param {string} code Part of a regular expression
 */
async function insertIntoPattern(code) {
	const input = patternField.value.$el.querySelector('input')
	if (pattern.value === '') {
		pattern.value = '/^$/'
		await nextTick()
		input.setSelectionRange(2, 2)
	}

	const start = input.selectionStart
	pattern.value = pattern.value.slice(0, start) + code + pattern.value.slice(input.selectionEnd)
	await nextTick()
	input.focus()
	input.setSelectionRange(start + code.length, start + code.length)
}

/**
 * Create the new rule or save the changes to the edited one
 */
function onSave() {
	return run(async () => {
		if (editedId.value === null) {
			rules.value.push(await createRule(newRule.value))
			showSuccess(t('files_prune', 'Rule created'))
		} else {
			const saved = await updateRule(editedId.value, newRule.value)
			rules.value = rules.value.map((rule) => rule.id === saved.id ? saved : rule)
			showSuccess(t('files_prune', 'Rule saved'))
		}
		resetForm()
	}, t('files_prune', 'Could not save the rule'))
}

/**
 * @param {object} rule Saved rule
 */
function onDelete(rule) {
	return run(async () => {
		await deleteRule(rule.id)
		rules.value = rules.value.filter(({ id }) => id !== rule.id)
		if (editedId.value === rule.id) {
			resetForm()
		}
		preview.value = null
	}, t('files_prune', 'Could not delete the rule'))
}
</script>

<style scoped lang="scss">
.prune-hint {
	color: var(--color-text-maxcontrast);
}

.prune-rule {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px;
	max-width: 860px;
	padding-block: 8px;
	border-bottom: 1px solid var(--color-border);

	&__text {
		display: flex;
		flex: 1 1 300px;
		flex-direction: column;
		overflow-wrap: anywhere;
	}
}

.prune-form {
	display: flex;
	flex-direction: column;
	gap: 12px;
	max-width: 500px;

	&__folder,
	&__buttons {
		display: flex;
		align-items: center;
		gap: 8px;
	}
}

.prune-preview {
	overflow-wrap: anywhere;

	&__small {
		display: block;
		color: var(--color-text-warning, var(--color-warning-text));
	}
}
</style>
