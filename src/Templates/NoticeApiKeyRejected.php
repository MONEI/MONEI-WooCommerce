<?php

namespace Monei\Templates;

class NoticeApiKeyRejected implements TemplateInterface {

	public function render( $data ): void {
		$settings_link = admin_url(
			add_query_arg(
				array(
					'page' => 'wc-settings',
					'tab'  => 'monei_settings',
				),
				'admin.php'
			)
		);
		?>
		<div class="notice notice-error">
			<p>
				<strong><?php esc_html_e( 'MONEI rejected the API key.', 'monei' ); ?></strong>
				<?php esc_html_e( 'MONEI payment methods may be missing from the checkout until the key is corrected.', 'monei' ); ?>
				<?php esc_html_e( 'The plugin asks MONEI again by itself. You can also correct the key, or click "Refresh payment methods" in the MONEI settings.', 'monei' ); ?>
				<a href="<?php echo esc_url( $settings_link ); ?>"><?php esc_html_e( 'Go to MONEI API Key Settings', 'monei' ); ?></a>
			</p>
		</div>
		<?php
	}
}
