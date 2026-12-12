<?php
/**
 * The branches that belong to a closure (R-13.1.2).
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Support;

use PhpParser\Node;
use PhpParser\NodeVisitorAbstract;

/**
 * Records each branch whose innermost function is a closure.
 *
 * Xdebug counts a branch for `if`, a full ternary, `&&`, `||`, `and`, `or`,
 * `match`, `switch`, a loop and `try`/`catch`, and gives none for `??`, `?:`,
 * `??=`, `?->`, `xor`, `instanceof` or `<=>` (measured with Xdebug 3.5.3 on
 * PHP 8.3). A branch of a named function or method is counted by its own
 * name, so it is not recorded here.
 */
final class BranchVisitor extends NodeVisitorAbstract {

	/**
	 * Line and type of each branch, in traversal order.
	 *
	 * @var list<array{line: int, node: string}>
	 */
	public array $branches = array();

	/**
	 * The functions entered and not left yet, outermost first.
	 *
	 * @var list<Node\FunctionLike>
	 */
	private array $scopes = array();

	/**
	 * Records a branch when the innermost function is a closure.
	 *
	 * @param Node $node The node.
	 * @return null Nothing to change.
	 */
	public function enterNode( Node $node ): null {
		if ( $node instanceof Node\FunctionLike ) {
			$this->scopes[] = $node;
			return null;
		}
		$scope = $this->scopes[ count( $this->scopes ) - 1 ] ?? null;
		if ( ( $scope instanceof Node\Expr\Closure || $scope instanceof Node\Expr\ArrowFunction ) && self::is_branch( $node ) ) {
			$this->branches[] = array(
				'line' => $node->getStartLine(),
				'node' => $node->getType(),
			);
		}
		return null;
	}

	/**
	 * Leaves a function.
	 *
	 * @param Node $node The node.
	 * @return null Nothing to change.
	 */
	public function leaveNode( Node $node ): null {
		if ( $node instanceof Node\FunctionLike ) {
			array_pop( $this->scopes );
		}
		return null;
	}

	/**
	 * Whether a node is a branch that Xdebug counts.
	 *
	 * @param Node $node The node.
	 * @return bool True if it is.
	 */
	private static function is_branch( Node $node ): bool {
		return match ( true ) {
			$node instanceof Node\Expr\Ternary => null !== $node->if,
			$node instanceof Node\Expr\BinaryOp\BooleanAnd,
			$node instanceof Node\Expr\BinaryOp\BooleanOr,
			$node instanceof Node\Expr\BinaryOp\LogicalAnd,
			$node instanceof Node\Expr\BinaryOp\LogicalOr,
			$node instanceof Node\Expr\Match_,
			$node instanceof Node\Stmt\If_,
			$node instanceof Node\Stmt\ElseIf_,
			$node instanceof Node\Stmt\Switch_,
			$node instanceof Node\Stmt\For_,
			$node instanceof Node\Stmt\Foreach_,
			$node instanceof Node\Stmt\While_,
			$node instanceof Node\Stmt\Do_,
			$node instanceof Node\Stmt\TryCatch => true,
			default => false,
		};
	}
}
