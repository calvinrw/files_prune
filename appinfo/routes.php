<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Calvin Walden
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

return [
	'ocs' => [
		['name' => 'Rule#index', 'url' => '/api/v1/rules', 'verb' => 'GET'],
		['name' => 'Rule#create', 'url' => '/api/v1/rules', 'verb' => 'POST'],
		['name' => 'Rule#preview', 'url' => '/api/v1/preview', 'verb' => 'POST'],
		['name' => 'Rule#update', 'url' => '/api/v1/rules/{id}', 'verb' => 'PUT'],
		['name' => 'Rule#destroy', 'url' => '/api/v1/rules/{id}', 'verb' => 'DELETE'],
	],
];
