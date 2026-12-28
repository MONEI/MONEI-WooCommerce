<?php

namespace Monei\Templates;

class NoticeGatewayNotEnabledMonei implements TemplateInterface {

	public function render( $data ): void {
		?>
		<div class="notice notice-<?php echo esc_attr( $data['type'] ); ?> inline">
			<p>
				<?php echo esc_html( $data['text'] ); ?>
				<?php if ( $data['has_dashboard_link'] ) : ?>
					<a href="https://dashboard.monei.com/?action=signIn"><?php esc_html_e( 'Go to Dashboard', 'monei' ); ?></a>
				<?php endif; ?>
			</p>
		</div>
		<?php
	}
}