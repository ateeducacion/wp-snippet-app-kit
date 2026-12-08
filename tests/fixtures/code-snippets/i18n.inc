<?php
/**
 * The one WordPress function the validators call.
 *
 * @package SnippetAppKit
 */

/**
 * Returns the text untranslated.
 *
 * @param string $text   Text.
 * @param string $domain Text domain.
 * @return string The text.
 */
function __( string $text, string $domain = 'default' ): string {
	return $text;
}
