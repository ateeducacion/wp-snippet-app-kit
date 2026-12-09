<?php
/**
 * Loads the sync with one `require`, without Composer's autoload: under
 * `wp eval-file` and under `runPHP` of WordPress Playground (R-6.1).
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Dev;

require_once __DIR__ . '/SnippetHeader.php';
require_once __DIR__ . '/ManagedState.php';
require_once __DIR__ . '/Plugin.php';
require_once __DIR__ . '/Sync.php';
require_once __DIR__ . '/Report.php';
require_once __DIR__ . '/Check.php';
require_once __DIR__ . '/CodeSnippets.php';
