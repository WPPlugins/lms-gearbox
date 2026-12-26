<?php
/**
 * Reusable partial: Preview/dry-run modal.
 *
 * @since 3.0.4
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div id="lmsgb-preview-modal" class="lmsgb-modal-overlay" style="display:none;">
	<div class="lmsgb-modal-box lmsgb-preview-box" role="dialog" aria-modal="true" aria-labelledby="lmsgb-preview-title" tabindex="-1">
		<div class="lmsgb-modal-header">
			<h3 id="lmsgb-preview-title"><?php esc_html_e( 'Preview Changes', 'lms-gearbox' ); ?></h3>
			<button type="button" id="lmsgb-preview-cancel" class="lmsgb-modal-close" aria-label="<?php esc_attr_e( 'Close preview', 'lms-gearbox' ); ?>">&times;</button>
		</div>
		<div class="lmsgb-modal-body" id="lmsgb-preview-body">
		</div>
		<div class="lmsgb-modal-footer">
			<button type="button" id="lmsgb-preview-confirm" class="button button-primary"><?php esc_html_e( 'Confirm & Apply', 'lms-gearbox' ); ?></button>
			<?php // rev37 (B3-cancel): no inline onclick; admin-script.js binds Cancel like × (stale-preview guard). ?>
			<button type="button" id="lmsgb-preview-cancel-btn" class="button"><?php esc_html_e( 'Cancel', 'lms-gearbox' ); ?></button>
		</div>
	</div>
</div>
