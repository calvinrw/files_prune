/*!
 * SPDX-FileCopyrightText: Joas Schilling <coding@schilljs.com>
 * SPDX-FileCopyrightText: 2026 Calvin Walden
 * SPDX-License-Identifier: AGPL-3.0-only
 *
 * Adapted from https://github.com/nextcloud/files_retention
 */

import { getRequestToken } from '@nextcloud/auth'
import { generateFilePath } from '@nextcloud/router'
import { createApp } from 'vue'
import PersonalSettings from './PersonalSettings.vue'

// Styles
import '@nextcloud/dialogs/style.css'

__webpack_nonce__ = btoa(getRequestToken())

// eslint-disable-next-line
__webpack_public_path__ = generateFilePath('files_prune', '', 'js/')

createApp(PersonalSettings)
	.mount('#files_prune')
