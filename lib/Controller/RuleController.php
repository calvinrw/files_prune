<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2017 Nextcloud GmbH and Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 Calvin Walden
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * Adapted from https://github.com/nextcloud/files_retention
 */

namespace OCA\FilesPrune\Controller;

use OCA\FilesPrune\Exception\InvalidRuleException;
use OCA\FilesPrune\Service\RuleService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\IRequest;

/**
 * Every endpoint only works on the rules and files of the current user.
 */
class RuleController extends OCSController {
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly RuleService $ruleService,
		private readonly string $userId,
	) {
		parent::__construct($appName, $request);
	}

	#[NoAdminRequired]
	public function index(): DataResponse {
		return new DataResponse($this->ruleService->getRules($this->userId));
	}

	/**
	 * @param string $folder Path of the folder, relative to the files of the user
	 * @param string $pattern Regular expression with delimiters that file names have to match
	 * @param int $keepCount Number of newest matching files to keep regardless of their age
	 * @param int $minAgeDays Only delete files that are at least this old
	 * @param int $ignoreSmallerPercent Do not count files as kept that are more than this much smaller than the average of the others, 0 to count all
	 */
	#[NoAdminRequired]
	public function create(string $folder, string $pattern, int $keepCount, int $minAgeDays = 0, int $ignoreSmallerPercent = 0): DataResponse {
		try {
			$rule = $this->ruleService->addRule($this->userId, $folder, $pattern, $keepCount, $minAgeDays, $ignoreSmallerPercent);
		} catch (InvalidRuleException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return new DataResponse($rule, Http::STATUS_CREATED);
	}

	/**
	 * Replaces all settings of the rule, same parameters as create()
	 */
	#[NoAdminRequired]
	public function update(int $id, string $folder, string $pattern, int $keepCount, int $minAgeDays = 0, int $ignoreSmallerPercent = 0): DataResponse {
		try {
			$rule = $this->ruleService->updateRule($this->userId, $id, $folder, $pattern, $keepCount, $minAgeDays, $ignoreSmallerPercent);
		} catch (DoesNotExistException) {
			return new DataResponse([], Http::STATUS_NOT_FOUND);
		} catch (InvalidRuleException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return new DataResponse($rule);
	}

	/**
	 * Same parameters as create(), but nothing is saved or deleted
	 */
	#[NoAdminRequired]
	public function preview(string $folder, string $pattern, int $keepCount, int $minAgeDays = 0, int $ignoreSmallerPercent = 0): DataResponse {
		try {
			$preview = $this->ruleService->preview($this->userId, $folder, $pattern, $keepCount, $minAgeDays, $ignoreSmallerPercent);
		} catch (InvalidRuleException $e) {
			return new DataResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return new DataResponse($preview);
	}

	#[NoAdminRequired]
	public function destroy(int $id): DataResponse {
		$deleted = $this->ruleService->deleteRule($this->userId, $id);

		return new DataResponse([], $deleted ? Http::STATUS_NO_CONTENT : Http::STATUS_NOT_FOUND);
	}
}
