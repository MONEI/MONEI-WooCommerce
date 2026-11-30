<?php
/**
 * The plugin's own container and its definitions.
 *
 * @package Monei
 */

namespace Monei\Tests;

use LogicException;
use Monei\Core\Container;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use stdClass;

class ContainerTest extends TestCase {

	use SourceCode;

	const AJAX_HANDLER = 'src/Services/express/ExpressCheckoutAjaxHandler.php';
	const ASSETS       = 'src/Services/express/ExpressCheckoutAssets.php';

	/**
	 * Each id the plugin requests must have an entry: get() throws for an unknown id, and most calls run on every
	 * request (includes(), init_hooks(), admin notices). Only has() is called: get() would load WooCommerce classes.
	 */
	public function test_every_requested_id_has_an_entry() {
		$container = new Container( require dirname( __DIR__, 2 ) . '/src/Core/container-definitions.php' );

		$ids            = array();
		$variable_sites = array();
		foreach ( $this->php_files() as $file ) {
			$code = $this->code( $file );
			preg_match_all( '/(?:getContainer\(\)|\$container|\$this->container|\$c)->get\(([^()]*)\)/', $code, $calls );
			foreach ( $calls[1] as $arg ) {
				if ( preg_match( "/^'([^']+)'$/", $arg, $m ) ) {
					$ids[] = $m[1];
				} elseif ( preg_match( '/^([\w\\\\]+)::class$/', $arg, $m ) ) {
					$ids[] = $this->resolve( $code, $m[1] );
				} else {
					$variable_sites[] = "$file: variable id $arg";
				}
			}
		}

		// The only variable ids. A new one must be added here with the list it reads from.
		$variable = array(
			'class-woocommerce-gateway-monei.php: variable id $className', // Guarded by has().
			self::AJAX_HANDLER . ': variable id $class_name',
			self::ASSETS . ': variable id $class_name',
		);
		$this->assertEqualsCanonicalizing( $variable, array_unique( $variable_sites ) );

		$code = $this->code( self::AJAX_HANDLER );
		$this->assertSame( 1, preg_match( '/constEXPRESS_GATEWAY_CLASSES=array\(([^)]*)\)/', $code, $list ) );
		preg_match_all( "/'([^']+)'/", $list[1], $m );
		array_push( $ids, ...$m[1] );

		$code = $this->code( self::ASSETS );
		$this->assertSame( 1, preg_match( '/\$classes=array\(([^)]*)\)/', $code, $list ) );
		preg_match_all( '/=>([\w\\\\]+)::class/', $list[1], $m );
		foreach ( $m[1] as $name ) {
			$ids[] = $this->resolve( $code, $name );
		}

		$this->assertSame( array(), array_values( array_filter( array_unique( $ids ), fn( $id ) => ! $container->has( $id ) ) ) );
	}

	/**
	 * Most block constructors type-hint the abstract gateway, so neither has() nor PHPStan sees a block built with
	 * another method's gateway. Block checkout would then show one method with the other method's settings.
	 */
	public function test_each_block_gets_its_own_gateway() {
		preg_match_all(
			'/Monei(\w+)BlocksSupport::class=>fn\(Container\$c\)=>newMonei(\w+)BlocksSupport\(\$c->get\(WCGatewayMonei(\w+)::class\)/',
			$this->code( 'src/Core/container-definitions.php' ),
			$entries,
			PREG_SET_ORDER
		);

		$this->assertCount( count( glob( dirname( __DIR__, 2 ) . '/src/Gateways/Blocks/*BlocksSupport.php' ) ), $entries );
		foreach ( $entries as $entry ) {
			$this->assertSame( array( $entry[1], $entry[1] ), array( $entry[2], $entry[3] ), $entry[0] );
		}
	}

	/**
	 * add_gateways() and each block class get a gateway from the container. Without the cache, WooCommerce would
	 * register one gateway object and the block would read settings and hooks from another.
	 */
	public function test_get_returns_the_same_instance() {
		$container = new Container( array( 'id' => fn() => new stdClass() ) );

		$this->assertSame( $container->get( 'id' ), $container->get( 'id' ) );
	}

	/**
	 * Gateway constructors run filters. A third-party callback that requests the gateway being built must get an
	 * error, not recurse until PHP runs out of memory.
	 */
	public function test_get_of_an_id_that_is_being_built_throws() {
		$container = new Container( array( 'id' => fn( Container $c ) => $c->get( 'id' ) ) );

		$this->expectException( LogicException::class );
		$container->get( 'id' );
	}

	/**
	 * Plugin PHP files, relative to the plugin root.
	 *
	 * @return string[]
	 */
	private function php_files(): array {
		$root  = dirname( __DIR__, 2 ) . '/';
		$files = array( 'class-woocommerce-gateway-monei.php', 'woocommerce-gateway-monei.php' );
		foreach ( array( 'src', 'includes' ) as $dir ) {
			foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . $dir ) ) as $file ) {
				if ( $file->getExtension() === 'php' ) {
					$files[] = substr( $file->getPathname(), strlen( $root ) );
				}
			}
		}
		return $files;
	}

	/**
	 * Fully qualified name of a class name in whitespace-free source, from its use statements or its namespace.
	 */
	private function resolve( string $code, string $name ): string {
		if ( $name[0] === '\\' ) {
			return substr( $name, 1 );
		}
		if ( preg_match( '/(?<![\w$])use([\w\\\\]*\\\\' . preg_quote( $name, '/' ) . ');/', $code, $m ) ) {
			return $m[1];
		}
		return preg_match( '/namespace([\w\\\\]+);/', $code, $m ) ? $m[1] . '\\' . $name : $name;
	}
}
