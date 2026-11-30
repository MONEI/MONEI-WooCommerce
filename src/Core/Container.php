<?php

namespace Monei\Core;

use Closure;
use InvalidArgumentException;
use LogicException;

/**
 * Does not implement the PSR-11 interface on purpose: another plugin can load an
 * older psr/container whose signatures do not match, which fatals the store.
 */
final class Container {
	/** @var array<string, Closure> */
	private array $factories;
	/** @var array<string, object> */
	private array $instances = array();
	/** @var array<string, true> */
	private array $resolving = array();

	/**
	 * @param array<string, Closure> $factories Map of id to `fn( Container $c )`.
	 */
	public function __construct( array $factories ) {
		$this->factories = $factories;
	}

	public function has( string $id ): bool {
		return isset( $this->factories[ $id ] );
	}

	/**
	 * @template T of object
	 * @param class-string<T> $id
	 * @return T
	 * @throws InvalidArgumentException When no factory is registered for the id.
	 * @throws LogicException When the id is requested again while its factory runs.
	 */
	public function get( string $id ): object {
		if ( isset( $this->instances[ $id ] ) ) {
			return $this->instances[ $id ];
		}
		if ( ! isset( $this->factories[ $id ] ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- not rendered as HTML.
			throw new InvalidArgumentException( 'No container entry for ' . $id );
		}
		// Gateway constructors run filters, so a third-party callback can request the gateway that is being built.
		if ( isset( $this->resolving[ $id ] ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- not rendered as HTML.
			throw new LogicException( 'Circular container dependency on ' . $id );
		}
		$this->resolving[ $id ] = true;
		try {
			$this->instances[ $id ] = ( $this->factories[ $id ] )( $this );
		} finally {
			unset( $this->resolving[ $id ] );
		}
		return $this->instances[ $id ];
	}
}
