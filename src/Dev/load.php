<?php
/**
 * Loads the sync with one `require`, without Composer's autoload: under
 * `wp eval-file` and under `runPHP` of WordPress Playground (R-6.1). It
 * returns Code Snippets, which is how `sync-snippets` gets it without naming
 * the adapter outside WordPress (ADR-0008).
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Dev;

// Sync reads the snippet files with Build\Files, and this runs without the
// autoload (R-6.1).
require_once __DIR__ . '/../Build/Files.php';
require_once __DIR__ . '/SnippetHeader.php';
require_once __DIR__ . '/ManagedState.php';
require_once __DIR__ . '/Plugin.php';
require_once __DIR__ . '/Sync.php';
require_once __DIR__ . '/Report.php';
require_once __DIR__ . '/Check.php';
require_once __DIR__ . '/CodeSnippets.php';

return new CodeSnippets();
