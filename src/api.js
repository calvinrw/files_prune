/*!
 * SPDX-FileCopyrightText: 2026 Calvin Walden
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import axios from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'

const base = 'apps/files_prune/api/v1'

/**
 * @return {Promise<object[]>} The rules of the current user
 */
export async function fetchRules() {
	const { data } = await axios.get(generateOcsUrl(`${base}/rules`))
	return data.ocs.data
}

/**
 * @param {object} rule Rule with folder, pattern, keepCount, minAgeDays and ignoreSmallerPercent
 * @return {Promise<object>} The saved rule
 */
export async function createRule(rule) {
	const { data } = await axios.post(generateOcsUrl(`${base}/rules`), rule)
	return data.ocs.data
}

/**
 * @param {number} id ID of the rule
 * @param {object} rule Rule with folder, pattern, keepCount, minAgeDays and ignoreSmallerPercent
 * @return {Promise<object>} The saved rule
 */
export async function updateRule(id, rule) {
	const { data } = await axios.put(generateOcsUrl(`${base}/rules/{id}`, { id }), rule)
	return data.ocs.data
}

/**
 * @param {number} id ID of the rule
 */
export async function deleteRule(id) {
	await axios.delete(generateOcsUrl(`${base}/rules/{id}`, { id }))
}

/**
 * @param {object} rule Rule with folder, pattern, keepCount, minAgeDays and ignoreSmallerPercent
 * @return {Promise<{keep: object[], delete: object[]}>} Files the rule would keep and delete right now
 */
export async function previewRule(rule) {
	const { data } = await axios.post(generateOcsUrl(`${base}/preview`), rule)
	return data.ocs.data
}
