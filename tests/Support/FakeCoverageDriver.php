<?php
/**
 * A coverage driver that records nothing, to build reports by hand.
 *
 * @package SnippetAppKit
 */

namespace SnippetAppKit\Tests\Support;

use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;
use SebastianBergmann\CodeCoverage\Driver\Driver;

/**
 * Lets tests write `.cov` reports without PCOV or Xdebug. It is a named class
 * because the report serializes its driver and the gate unserializes it.
 */
final class FakeCoverageDriver extends Driver {

	/**
	 * Driver name.
	 *
	 * @return string Name.
	 */
	public function nameAndVersion(): string {
		return 'fake';
	}

	/**
	 * Does nothing: the data is appended by hand.
	 */
	public function start(): void {
	}

	/**
	 * Returns no data.
	 *
	 * @return RawCodeCoverageData Empty data.
	 */
	public function stop(): RawCodeCoverageData {
		return RawCodeCoverageData::fromXdebugWithoutPathCoverage( array() );
	}
}
