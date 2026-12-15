<?php
/**
 * A failure of the kit itself, not of the input.
 *
 * @package SnippetAppKit
 */

declare(strict_types=1);

namespace SnippetAppKit\Build;

/**
 * What a broken postcondition or an impossible internal state throws (R-2.5.2).
 *
 * The CLI answers it with exit code 3, the one for an internal error. Any
 * other RuntimeException is an environment or operational failure, and it gets
 * code 1 with its own actionable message, so a lock that cannot be taken is
 * not reported as a bug of the kit.
 */
final class InternalFailure extends \RuntimeException {
}
