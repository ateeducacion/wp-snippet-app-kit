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
	 * STDERR goes to a temporary file, so a child that writes a lot to it cannot
	 * block while STDOUT is read.
	 *
	 * @param list<string>               $command Program and arguments.
	 * @param string|null                $cwd     Working directory.
	 * @param array<string, string>|null $env     Environment, or null to inherit it.
	 * @return array{code: int, stdout: string, stderr: string} Exit code and output.
	 * @throws \RuntimeException When the process cannot start.
	 */
	public static function run( array $command, ?string $cwd = null, ?array $env = null ): array {
		$pipes   = array();
		$errors  = (string) tempnam( sys_get_temp_dir(), 'snippet-app-stderr-' );
		$process = proc_open(
			$command,
			array(
				1 => array( 'pipe', 'w' ),
				2 => array( 'file', $errors, 'w' ),
			),
			$pipes,
			$cwd,
			$env
		);
		if ( ! is_resource( $process ) ) {
			throw new \RuntimeException( 'Cannot start ' . implode( ' ', $command ) );
		}
		$stdout = (string) stream_get_contents( $pipes[1] );
		fclose( $pipes[1] );
		$code   = proc_close( $process );
		$stderr = (string) file_get_contents( $errors );
		unlink( $errors );
		return array(
			'code'   => $code,
			'stdout' => $stdout,
			'stderr' => $stderr,
		);
	}
}
