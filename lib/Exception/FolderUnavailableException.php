<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Calvin Walden
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\FilesPrune\Exception;

/**
 * The folder is gone, or does not belong to the user.
 */
class FolderUnavailableException extends \RuntimeException {
}
