<?php
/**
 * Runs subprocesses for tests.
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Support;

/**
 * Runs a command without a shell and captures its output.
 */
final class Process {

	/**
	 * Runs a command and waits for it.
	 *
	 * @param list<string>               $command Program and arguments.
	 * @param string|null                $cwd     Working directory.
	 * @param array<string, string>|null $env     Environment, or null to inherit it.
	 * @return array{code: int, stdout: string, stderr: string} Exit code and output.
	 * @throws \RuntimeException When the process cannot start.
	 */
	public static function run( array $command, ?string $cwd = null, ?array $env = null ): array {
		$pipes   = array();
		$process = proc_open(
			$command,
			array(
				1 => array( 'pipe', 'w' ),
				2 => array( 'pipe', 'w' ),
			),
			$pipes,
			$cwd,
			$env
		);
		if ( ! is_resource( $process ) ) {
			throw new \RuntimeException( 'Cannot start ' . implode( ' ', $command ) );
		}
		$stdout = (string) stream_get_contents( $pipes[1] );
		$stderr = (string) stream_get_contents( $pipes[2] );
		fclose( $pipes[1] );
		fclose( $pipes[2] );
		return array(
			'code'   => proc_close( $process ),
			'stdout' => $stdout,
			'stderr' => $stderr,
		);
	}
}
