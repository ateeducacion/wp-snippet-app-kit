<?php
/**
 * Branches inside closures, which the path gate cannot count (R-13.1.2).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Support;

use PhpParser\NodeTraverser;
use PhpParser\ParserFactory;

/**
 * Finds the branches inside closures of some PHP code.
 *
 * Xdebug names each closure `{closure:/path/File.php:start-end}`, and
 * php-code-coverage strips what is between the last braces, so all the
 * closures of a file end up under one key and only the last one survives. A
 * branch there is never measured, so src/ keeps its branches in named
 * methods (ADR-0016).
 */
final class Closures {

	/**
	 * One line per branch inside a closure of each file.
	 *
	 * @param array<string, string> $files Code, by path.
	 * @return list<string> The problems.
	 */
	public static function problems( array $files ): array {
		$problems = array();
		foreach ( $files as $path => $code ) {
			foreach ( self::branches( $code ) as $branch ) {
				$problems[] = "{$path}:{$branch['line']}: {$branch['node']} en una closure";
			}
		}
		return $problems;
	}

	/**
	 * The branches inside closures, each once, in traversal order.
	 *
	 * @param string $code PHP code.
	 * @return list<array{line: int, node: string}> Line of each branch and its type.
	 */
	public static function branches( string $code ): array {
		$ast     = ( new ParserFactory() )->createForHostVersion()->parse( $code ) ?? array();
		$visitor = new BranchVisitor();
		( new NodeTraverser( $visitor ) )->traverse( $ast );
		return $visitor->branches;
	}
}
