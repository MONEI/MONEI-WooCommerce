<?php
/**
 * Every payment_complete() call names the MONEI payment.
 *
 * @package Monei
 */

namespace Monei\Tests;

use PHPUnit\Framework\TestCase;

class PaymentCompleteTransactionIdTest extends TestCase {

	use SourceCode;

	/**
	 * Bug: payment_complete() with no argument leaves the order transaction ID empty. The order then shows no
	 * MONEI payment, and the redirect path, which no behaviour test runs, could lose the ID again unnoticed.
	 *
	 * @dataProvider callers
	 */
	public function test_payment_complete_gets_the_payment_id( string $file ) {
		$code = $this->code( $file );
		$this->assertStringContainsString( '->payment_complete(', $code );
		$this->assertStringNotContainsString( '->payment_complete()', $code );
	}

	public function callers() {
		return array(
			'IPN'      => array( 'includes/class-wc-monei-ipn.php' ),
			'redirect' => array( 'includes/class-wc-monei-redirect-hooks.php' ),
		);
	}
}
