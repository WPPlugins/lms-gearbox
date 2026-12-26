<?php
/**
 * Settings page.
 *
 * @since 2.2.0
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// rev37 (WPORG-10): template variables carry the lmsgb_ prefix (Plugin Check). $active_tab keeps its name: tab-navigation.php reads it, also from add-on pages.

$active_tab     = 'settings';
$lmsgb_settings = get_option( 'lmsgb_settings', array() );

$lmsgb_defaults = array(
	'history_retention'    => 30,
	'activity_log'         => 'on',
	'uninstall_cleanup'    => '',
	'confirm_before_apply' => 'on',
);

$lmsgb_settings = wp_parse_args( $lmsgb_settings, $lmsgb_defaults );
?>

<div class="wrap lmsgb-wrap">

	<h1 class="lmsgb-page-title">
		<span class="dashicons dashicons-admin-generic"></span>
		<?php esc_html_e( 'LMS Gearbox', 'lms-gearbox' ); ?>
	</h1>

	<?php include LMSGB_PLUGIN_DIR . 'admin/partials/tab-navigation.php'; ?>

	<div id="lmsgb-response" class="lmsgb-response" style="display:none;"></div>

	<form id="lmsgb-settings-form" method="post" class="lmsgb-settings-form">

		<div class="lmsgb-card">
			<div class="lmsgb-card-header">
				<h2><?php esc_html_e( 'General', 'lms-gearbox' ); ?></h2>
			</div>
			<div class="lmsgb-card-body">
				<table class="lmsgb-form-table">
					<tr>
						<th>
							<label for="lmsgb-confirm-before-apply">
								<?php esc_html_e( 'Confirm Before Apply', 'lms-gearbox' ); ?>
							</label>
						</th>
						<td>
							<label class="lmsgb-switch">
								<input type="hidden" name="confirm_before_apply" value="" />
								<input type="checkbox" id="lmsgb-confirm-before-apply"
									   name="confirm_before_apply" value="on"
									   <?php checked( $lmsgb_settings['confirm_before_apply'], 'on' ); ?> />
								<span class="lmsgb-slider"></span>
							</label>
							<p class="description">
								<?php esc_html_e( 'Show a confirmation dialog before applying bulk settings.', 'lms-gearbox' ); ?>
							</p>
						</td>
					</tr>
				</table>
			</div>
		</div>

		<div class="lmsgb-card">
			<div class="lmsgb-card-header">
				<h2><?php esc_html_e( 'Activity Log', 'lms-gearbox' ); ?></h2>
			</div>
			<div class="lmsgb-card-body">
				<table class="lmsgb-form-table">
					<tr>
						<th>
							<label for="lmsgb-activity-log">
								<?php esc_html_e( 'Keep an Activity Log', 'lms-gearbox' ); ?>
							</label>
						</th>
						<td>
							<label class="lmsgb-switch">
								<input type="hidden" name="activity_log" value="off" />
								<input type="checkbox" id="lmsgb-activity-log"
									   name="activity_log" value="on"
									   <?php checked( 'off' !== $lmsgb_settings['activity_log'] ); ?> />
								<span class="lmsgb-slider"></span>
							</label>
							<p class="description">
								<?php esc_html_e( 'Record who changed which LearnDash course, lesson, topic, quiz or question, when, and which settings changed. Shown in LMS Gearbox → Activity Log. No IP address or browser is recorded.', 'lms-gearbox' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th>
							<label for="lmsgb-history-retention">
								<?php esc_html_e( 'Keep Entries For (days)', 'lms-gearbox' ); ?>
							</label>
						</th>
						<td>
							<input type="number" id="lmsgb-history-retention"
								   name="history_retention"
								   value="<?php echo esc_attr( $lmsgb_settings['history_retention'] ); ?>"
								   min="1" max="365" class="small-text" />
							<p class="description">
								<?php esc_html_e( 'Entries older than this many days are deleted automatically (1–365).', 'lms-gearbox' ); ?>
							</p>
						</td>
					</tr>
				</table>
			</div>
		</div>

		<div class="lmsgb-card">
			<div class="lmsgb-card-header">
				<h2><?php esc_html_e( 'Data', 'lms-gearbox' ); ?></h2>
			</div>
			<div class="lmsgb-card-body">
				<table class="lmsgb-form-table">
					<tr>
						<th>
							<label for="lmsgb-uninstall-cleanup">
								<?php esc_html_e( 'Delete Data on Uninstall', 'lms-gearbox' ); ?>
							</label>
						</th>
						<td>
							<label class="lmsgb-switch">
								<input type="hidden" name="uninstall_cleanup" value="" />
								<input type="checkbox" id="lmsgb-uninstall-cleanup"
									   name="uninstall_cleanup" value="on"
									   <?php checked( $lmsgb_settings['uninstall_cleanup'], 'on' ); ?> />
								<span class="lmsgb-slider"></span>
							</label>
							<p class="description">
								<?php
								// rev37 (WPORG-11): Core no longer owns a history table; this says what lmsgb_uninstall_cleanup() removes.
								esc_html_e( 'When LMS Gearbox is deleted, also delete its data: the activity log, the records of bulk updates, its settings and its scheduled tasks. LearnDash content is never deleted. Data that LMS Gearbox add-ons leave behind is deleted too; each add-on describes its own data.', 'lms-gearbox' );
								?>
							</p>
						</td>
					</tr>
				</table>
			</div>
		</div>




		<?php
		/**
		 * Settings cards added by other plugins (rendered inside the form; the
		 * plugin saves its own fields through the `lmsgb_settings_save` filter).
		 *
		 * @since 1.1.0
		 *
		 * @param array $lmsgb_settings Stored lmsgb_settings (with Core defaults).
		 */
		do_action( 'lmsgb_settings_cards', $lmsgb_settings );

		?>

		<!-- Permissions (#0) -->
		<div class="lmsgb-card">
			<div class="lmsgb-card-header">
				<h2><?php esc_html_e( 'Permissions', 'lms-gearbox' ); ?></h2>
			</div>
			<div class="lmsgb-card-body">
				<p class="description" style="margin-bottom:12px;">
					<?php esc_html_e( 'Choose which roles can access each tool. Administrator always has full access. Granted users still need the ability to edit posts, and each tool only acts on items they are allowed to edit. Settings and data purges remain administrator-only.', 'lms-gearbox' ); ?>
				</p>
				<?php
				$lmsgb_caps      = get_option( 'lmsgb_capabilities', array() );
				$lmsgb_all_roles = wp_roles()->get_names();
				unset( $lmsgb_all_roles['administrator'] );
				// Only list tools that actually exist right now (installed add-ons
				// + Core's free pages), derived from the registered pages.
				$lmsgb_tabs_list = function_exists( 'lmsgb_available_tools' ) ? lmsgb_available_tools() : array();
				if ( isset( $lmsgb_tabs_list['lmsgb-bulk-editor'] ) ) {
					$lmsgb_tabs_list['lmsgb-bulk-editor'] = __( 'Bulk Settings: Courses', 'lms-gearbox' ); // rev35d: the Lessons/Topics/Quizzes editors have their own rows.
				}
				?>
				<?php if ( empty( $lmsgb_tabs_list ) ) : ?>
					<p class="description"><?php esc_html_e( 'No tools are available yet. Install an add-on (or use the free tools) and they will appear here for per-role access control.', 'lms-gearbox' ); ?></p>
				<?php else : ?>
				<div style="overflow-x:auto;">
				<table class="lmsgb-form-table" style="border:1px solid var(--lmsgb-border);border-radius:6px;">
					<thead><tr>
						<th scope="col" style="font-weight:700;font-size:11px;text-transform:uppercase;"><?php esc_html_e( 'Tool', 'lms-gearbox' ); ?></th>
						<?php foreach ( $lmsgb_all_roles as $lmsgb_rs => $lmsgb_rn ) : ?>
							<th scope="col" style="text-align:center;font-size:11px;"><?php echo esc_html( translate_user_role( $lmsgb_rn ) ); ?></th>
						<?php endforeach; ?>
					</tr></thead>
					<tbody>
					<?php foreach ( $lmsgb_tabs_list as $lmsgb_ts => $lmsgb_tl ) : ?>
						<tr>
							<th scope="row" style="font-weight:500;"><?php echo esc_html( $lmsgb_tl ); ?></th>
							<?php foreach ( $lmsgb_all_roles as $lmsgb_rs => $lmsgb_rn ) :
								$lmsgb_chk = isset( $lmsgb_caps[ $lmsgb_ts ] ) && in_array( $lmsgb_rs, (array) $lmsgb_caps[ $lmsgb_ts ], true );
							?>
								<td style="text-align:center;">
									<input type="checkbox" name="lmsgb_caps[<?php echo esc_attr( $lmsgb_ts ); ?>][]" value="<?php echo esc_attr( $lmsgb_rs ); ?>" <?php checked( $lmsgb_chk ); ?> style="accent-color:var(--lmsgb-primary);"
										aria-label="<?php echo esc_attr( sprintf( /* translators: 1: role name 2: tool name */ __( 'Allow %1$s to use %2$s', 'lms-gearbox' ), translate_user_role( $lmsgb_rn ), $lmsgb_tl ) ); ?>" />
								</td>
							<?php endforeach; ?>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				</div>
				<?php endif; ?>
			</div>
		</div>

		<div class="lmsgb-card">
			<div class="lmsgb-card-header">
				<h2><?php esc_html_e( 'Plugin Info', 'lms-gearbox' ); ?></h2>
			</div>
			<div class="lmsgb-card-body">
				<table class="lmsgb-form-table">
					<tr>
						<th><?php esc_html_e( 'Version', 'lms-gearbox' ); ?></th>
						<td><code><?php echo esc_html( LMSGB_CORE_VERSION ); ?></code></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Database Version', 'lms-gearbox' ); ?></th>
						<td><code><?php echo esc_html( LMSGB_DB_VERSION ); ?></code></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Action Scheduler', 'lms-gearbox' ); ?></th>
						<td>
							<?php if ( LMSGB_Background_Processor::has_action_scheduler() ) : ?>
								<span class="lmsgb-status-badge lmsgb-status-active"><?php esc_html_e( 'Available', 'lms-gearbox' ); ?></span>
							<?php else : ?>
								<span class="lmsgb-status-badge lmsgb-status-inactive"><?php esc_html_e( 'Not Installed', 'lms-gearbox' ); ?></span>
							<?php endif; ?>
						</td>
					</tr>
				</table>
			</div>
		</div>

		<div class="lmsgb-submit-bar">
			<button type="submit" id="lmsgb-save-settings" class="button button-primary">
				<span class="dashicons dashicons-yes-alt"></span>
				<?php esc_html_e( 'Save Settings', 'lms-gearbox' ); ?>
			</button>
		</div>

	</form>

</div>
