<?php

namespace Monei\Core;

class ContainerProvider {
	private static ?Container $container = null;

	public static function getContainer(): Container {
		if ( self::$container === null ) {
			self::$container = new Container( require __DIR__ . '/container-definitions.php' );
		}
		return self::$container;
	}
}
