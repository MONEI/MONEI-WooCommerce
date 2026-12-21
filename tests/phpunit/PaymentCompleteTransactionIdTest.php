<?php
/**
 * The redirect check names the MONEI payment when it completes an order.
 *
 * @package Monei
 */

namespace Monei\Tests;

use PHPUnit\Framework\TestCase;

class PaymentCompleteTransactionIdTest extends TestCase {

	use SourceCode;

	/**
	 * Bug: payment_complete() with no ID leaves the order transaction ID empty, so the order shows no MONEI payment.
	 * AgentContractTest covers the IPN; no unit test runs the redirect path, so this scan guards it.
	 */
	public function test_the_redirect_check_completes_the_order_with_the_verified_payment_id() {
		$this->assertStringContainsString(
			'$order->payment_complete($payment->getId());',
			$this->code( 'includes/class-wc-monei-redirect-hooks.php' )
		);
	}
}
