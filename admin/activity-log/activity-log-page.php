<?php
/**
 * Activity Log page (free Core feature).
 *
 * @since 1.1.0 In Core (was the Activity & Recovery Activity Logs page).
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$active_tab = 'activity-logs'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- read by the tab partial.
?>

<div class="wrap lmsgb-wrap">

	<h1 class="lmsgb-page-title">
		<span class="dashicons dashicons-clipboard"></span>
		<?php esc_html_e( 'LMS Gearbox', 'lms-gearbox' ); ?>
	</h1>

	<?php include LMSGB_PLUGIN_DIR . 'admin/partials/tab-navigation.php'; ?>

	<div id="lmsgb-response" class="lmsgb-response" style="display:none;"></div>

	<div class="lmsgb-card" style="margin-top:16px;">
		<div class="lmsgb-card-header" style="display:flex;justify-content:space-between;align-items:center;">
			<h2><?php echo current_user_can( 'manage_options' ) ? esc_html__( 'Activity Log', 'lms-gearbox' ) : esc_html__( 'Your Activity Log', 'lms-gearbox' ); /* rev35g: non-admins see only their own entries */ ?></h2>
			<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
				<select id="lmsgb-log-filter" class="sa-filter" aria-label="<?php esc_attr_e( 'Filter by action', 'lms-gearbox' ); ?>">
					<option value=""><?php esc_html_e( 'All Actions', 'lms-gearbox' ); ?></option>
					<?php
					// rev35c: every logged action (names shared with the log table).
					foreach ( lmsgb_activity_action_labels() as $lmsgb_act => $lmsgb_act_label ) :
						?>
					<option value="<?php echo esc_attr( $lmsgb_act ); ?>"><?php echo esc_html( $lmsgb_act_label ); ?></option>
					<?php endforeach; ?>
				</select>
				<select id="lmsgb-log-user-filter" class="sa-filter" aria-label="<?php esc_attr_e( 'Filter by user', 'lms-gearbox' ); ?>">
					<option value=""><?php esc_html_e( 'All Users', 'lms-gearbox' ); ?></option>
					<?php
					// Non-administrators only ever see their own entries.
					$lmsgb_log_users = current_user_can( 'manage_options' ) ? LMSGB_DB_Activity_Log::get_distinct_users() : array( (object) array( 'user_id' => get_current_user_id(), 'user_name' => wp_get_current_user()->display_name ) );
					foreach ( $lmsgb_log_users as $lmsgb_lu ) :
					?>
						<option value="<?php echo esc_attr( $lmsgb_lu->user_id ); ?>"><?php echo esc_html( $lmsgb_lu->user_name ); ?></option>
					<?php endforeach; ?>
				</select>
				<label for="lmsgb-log-from" class="screen-reader-text"><?php esc_html_e( 'From date', 'lms-gearbox' ); ?></label><input type="date" id="lmsgb-log-from" class="sa-filter" placeholder="<?php esc_attr_e( 'From', 'lms-gearbox' ); ?>" title="<?php esc_attr_e( 'From date', 'lms-gearbox' ); ?>">
				<label for="lmsgb-log-to" class="screen-reader-text"><?php esc_html_e( 'To date', 'lms-gearbox' ); ?></label><input type="date" id="lmsgb-log-to" class="sa-filter" placeholder="<?php esc_attr_e( 'To', 'lms-gearbox' ); ?>" title="<?php esc_attr_e( 'To date', 'lms-gearbox' ); ?>">
				<?php
				/**
				 * Extra buttons in the Activity Log toolbar.
				 *
				 * @since 1.1.0
				 */
				do_action( 'lmsgb_activity_log_toolbar' );
				?>
				<?php if ( current_user_can( 'manage_options' ) ) : // rev35d: administrators only (the server allows only them). ?>
				<button type="button" id="lmsgb-clear-logs" class="button button-small button-link-delete">
					<?php esc_html_e( 'Clear All', 'lms-gearbox' ); ?>
				</button>
				<?php endif; ?>
			</div>
		</div>
		<div class="lmsgb-card-body" id="lmsgb-logs-output" style="padding:0;" tabindex="0" role="region" aria-label="<?php esc_attr_e( 'Activity log', 'lms-gearbox' ); ?>">
			<p style="padding:20px;text-align:center;color:#5b6576;"><?php esc_html_e( 'Loading logs…', 'lms-gearbox' ); ?></p>
		</div>
		<div id="lmsgb-logs-pagination" style="padding:10px 18px;border-top:1px solid #f0f0f1;display:none;">
			<button type="button" id="lmsgb-logs-prev" class="button button-small" disabled>← <?php esc_html_e( 'Previous', 'lms-gearbox' ); ?></button>
			<span id="lmsgb-logs-page-info" style="margin:0 10px;font-size:13px;color:#646970;"></span>
			<button type="button" id="lmsgb-logs-next" class="button button-small">→ <?php esc_html_e( 'Next', 'lms-gearbox' ); ?></button>
		</div>
	</div>

</div>

