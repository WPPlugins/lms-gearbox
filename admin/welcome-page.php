<?php
/**
 * Core Dashboard page.
 *
 * Header and tool navigation, an installation overview, the tools with their
 * real installed/active state, recent bulk changes and a compact site/system
 * summary. Read-only: nothing on this page changes data, and no remote
 * request is made to render it. Administrators only.
 *
 * @since 4.0.0
 * @since 1.0.0 (public numbering) Redesigned.
 * @since 1.1.0 Activity Log overview; other plugins add side panels by hook.
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once LMSGB_PLUGIN_DIR . 'admin/dashboard-data.php';

$active_tab = 'dashboard';
$lmsgb_dash = lmsgb_dash_collect();
if ( null === $lmsgb_dash ) {
	wp_die( esc_html__( 'You do not have permission to access this page.', 'lms-gearbox' ), 403 );
}

$lmsgb_tone_class = function ( $tone ) {
	return 'lmsgb-dash-badge lmsgb-dash-badge--' . sanitize_html_class( $tone );
};

$lmsgb_addons  = $lmsgb_dash['addons'];
$lmsgb_counts  = $lmsgb_dash['counts'];
$lmsgb_dt      = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
$lmsgb_new_tab = '<span class="screen-reader-text">' . esc_html__( '(opens in a new tab)', 'lms-gearbox' ) . '</span>';
$lmsgb_dash_na = '<span aria-label="' . esc_attr__( 'Not recorded', 'lms-gearbox' ) . '">—</span>';
?>

<div class="wrap lmsgb-wrap lmsgb-dash">

	<div class="lmsgb-dash-head">
		<div class="lmsgb-dash-titles">
			<p class="lmsgb-dash-brand">
				<span class="dashicons dashicons-admin-generic" aria-hidden="true"></span>
				<?php esc_html_e( 'LMS Gearbox', 'lms-gearbox' ); ?>
			</p>
			<h1 class="lmsgb-dash-title">
				<?php esc_html_e( 'Dashboard', 'lms-gearbox' ); ?>
				<span class="lmsgb-dash-ver">
					<?php
					/* translators: %s: version number */
					printf( esc_html__( 'Core %s', 'lms-gearbox' ), esc_html( LMSGB_CORE_VERSION ) );
					?>
				</span>
			</h1>
		</div>
		<?php if ( '' !== $lmsgb_dash['editor_url'] ) : ?>
			<a class="button button-primary lmsgb-dash-primary" href="<?php echo esc_url( $lmsgb_dash['editor_url'] ); ?>"><?php esc_html_e( 'Open bulk editor', 'lms-gearbox' ); ?></a>
		<?php endif; ?>
	</div>
	<hr class="wp-header-end">

	<?php include LMSGB_PLUGIN_DIR . 'admin/partials/tab-navigation.php'; ?>

	<section class="lmsgb-dash-overview" aria-labelledby="lmsgb-dash-overview-title">
		<h2 id="lmsgb-dash-overview-title" class="screen-reader-text"><?php esc_html_e( 'Installation overview', 'lms-gearbox' ); ?></h2>
		<dl class="lmsgb-dash-facts">
			<div class="lmsgb-dash-fact" data-fact="lms">
				<dt><?php esc_html_e( 'Supported LMS', 'lms-gearbox' ); ?></dt>
				<dd>
					<?php if ( $lmsgb_dash['ld_active'] ) : ?>
						<strong><?php echo esc_html( '' !== $lmsgb_dash['ld_version'] ? sprintf( /* translators: %s: LearnDash version */ __( 'LearnDash %s', 'lms-gearbox' ), $lmsgb_dash['ld_version'] ) : __( 'LearnDash', 'lms-gearbox' ) ); ?></strong>
						<span class="<?php echo esc_attr( $lmsgb_tone_class( 'ok' ) ); ?>"><?php esc_html_e( 'Detected', 'lms-gearbox' ); ?></span>
					<?php else : ?>
						<strong><?php esc_html_e( 'LearnDash not detected', 'lms-gearbox' ); ?></strong>
					<?php endif; ?>
				</dd>
			</div>
			<div class="lmsgb-dash-fact" data-fact="addons">
				<dt><?php esc_html_e( 'Add-ons running', 'lms-gearbox' ); ?></dt>
				<dd>
					<strong>
						<?php
						/* translators: 1: running add-ons, 2: total add-ons */
						printf( esc_html__( '%1$d of %2$d', 'lms-gearbox' ), (int) $lmsgb_counts['active'], count( $lmsgb_addons ) );
						?>
					</strong>
					<?php
					$lmsgb_parts = array();
					if ( $lmsgb_counts['blocked'] ) {
						/* translators: %d: number of add-ons */
						$lmsgb_parts[] = sprintf( _n( '%d active but not running', '%d active but not running', $lmsgb_counts['blocked'], 'lms-gearbox' ), $lmsgb_counts['blocked'] );
					}
					if ( $lmsgb_counts['inactive'] ) {
						/* translators: %d: number of add-ons */
						$lmsgb_parts[] = sprintf( _n( '%d installed, inactive', '%d installed, inactive', $lmsgb_counts['inactive'], 'lms-gearbox' ), $lmsgb_counts['inactive'] );
					}
					if ( $lmsgb_counts['missing'] ) {
						/* translators: %d: number of add-ons */
						$lmsgb_parts[] = sprintf( _n( '%d not installed', '%d not installed', $lmsgb_counts['missing'], 'lms-gearbox' ), $lmsgb_counts['missing'] );
					}
					?>
					<?php if ( $lmsgb_parts ) : ?>
						<span class="lmsgb-dash-sub"><?php echo esc_html( implode( ' · ', $lmsgb_parts ) ); ?></span>
					<?php endif; ?>
				</dd>
			</div>
			<div class="lmsgb-dash-fact" data-fact="activity-log">
				<dt><?php esc_html_e( 'Activity Log', 'lms-gearbox' ); ?></dt>
				<dd>
					<?php if ( 'off' !== $lmsgb_dash['settings']['activity_log'] ) : ?>
						<strong><?php esc_html_e( 'On', 'lms-gearbox' ); ?></strong>
						<span class="lmsgb-dash-sub">
							<?php
							$lmsgb_days = absint( $lmsgb_dash['settings']['history_retention'] );
							/* translators: %d: number of days */
							echo esc_html( sprintf( _n( 'Entries kept for %d day.', 'Entries kept for %d days.', $lmsgb_days, 'lms-gearbox' ), $lmsgb_days ) );
							?>
						</span>
					<?php else : ?>
						<strong><?php esc_html_e( 'Off', 'lms-gearbox' ); ?></strong>
						<span class="lmsgb-dash-sub"><?php esc_html_e( 'Turned off in Settings.', 'lms-gearbox' ); ?></span>
					<?php endif; ?>
					<?php if ( '' !== $lmsgb_dash['log_url'] ) : ?>
						<span class="lmsgb-dash-sub"><a href="<?php echo esc_url( $lmsgb_dash['log_url'] ); ?>"><?php esc_html_e( 'Open Activity Log', 'lms-gearbox' ); ?></a></span>
					<?php endif; ?>
				</dd>
			</div>
			<div class="lmsgb-dash-fact" data-fact="processing">
				<dt><?php esc_html_e( 'Job processing', 'lms-gearbox' ); ?></dt>
				<dd>
					<?php if ( $lmsgb_dash['background'] ) : ?>
						<strong><?php esc_html_e( 'Background', 'lms-gearbox' ); ?></strong>
						<span class="lmsgb-dash-sub"><?php esc_html_e( 'Action Scheduler is available.', 'lms-gearbox' ); ?></span>
					<?php else : ?>
						<strong><?php esc_html_e( 'Immediate', 'lms-gearbox' ); ?></strong>
						<span class="lmsgb-dash-sub"><?php esc_html_e( 'Action Scheduler not found: changes run while the page waits.', 'lms-gearbox' ); ?></span>
					<?php endif; ?>
				</dd>
			</div>
		</dl>
	</section>

	<div class="lmsgb-dash-grid">

		<div class="lmsgb-dash-col lmsgb-dash-col-main">

			<section class="lmsgb-dash-panel lmsgb-dash-tools" aria-labelledby="lmsgb-dash-tools-title">
				<div class="lmsgb-dash-panel-head">
					<h2 id="lmsgb-dash-tools-title"><?php esc_html_e( 'Your tools', 'lms-gearbox' ); ?></h2>
				</div>
				<ul class="lmsgb-dash-rows">
					<li class="lmsgb-dash-row" data-addon="core" data-state="active">
						<div class="lmsgb-dash-row-main">
							<h3><?php esc_html_e( 'Bulk Settings: Courses', 'lms-gearbox' ); ?></h3>
							<p><?php esc_html_e( 'Apply course settings to many courses at once. Free, included with Core.', 'lms-gearbox' ); ?></p>
						</div>
						<div class="lmsgb-dash-row-state">
							<span class="<?php echo esc_attr( $lmsgb_tone_class( 'ok' ) ); ?>"><?php esc_html_e( 'Included', 'lms-gearbox' ); ?></span>
							<span class="lmsgb-dash-version"><?php echo esc_html( 'v' . LMSGB_CORE_VERSION ); ?></span>
						</div>
						<div class="lmsgb-dash-row-action">
							<?php $lmsgb_courses = lmsgb_dash_page_url( array( 'lmsgb-bulk-editor' ) ); ?>
							<?php if ( '' !== $lmsgb_courses ) : ?>
								<a class="button" href="<?php echo esc_url( $lmsgb_courses ); ?>"><?php esc_html_e( 'Open', 'lms-gearbox' ); ?><span class="screen-reader-text"> <?php esc_html_e( 'Courses editor', 'lms-gearbox' ); ?></span></a>
							<?php endif; ?>
						</div>
					</li>
					<?php if ( $lmsgb_dash['free_tools'] ) : ?>
						<li class="lmsgb-dash-row" data-addon="core-structure" data-state="active">
							<div class="lmsgb-dash-row-main">
								<h3><?php esc_html_e( 'Course structure basics', 'lms-gearbox' ); ?></h3>
								<?php // rev37 (WPORG-8): add-on named in the one style used everywhere. ?>
								<p>
								<?php
								printf(
									/* translators: %s: add-on name */
									esc_html__( 'Read-only structure, orphan and search tools. %s adds the full versions.', 'lms-gearbox' ),
									esc_html( lmsgb_addon_name( 'audit' ) )
								);
								?>
								</p>
								<p class="lmsgb-dash-links">
									<?php foreach ( $lmsgb_dash['free_tools'] as $lmsgb_i => $lmsgb_ft ) : ?>
										<?php echo $lmsgb_i ? '<span aria-hidden="true">·</span>' : ''; ?>
										<a href="<?php echo esc_url( $lmsgb_ft['url'] ); ?>"><?php echo esc_html( $lmsgb_ft['title'] ); ?></a>
									<?php endforeach; ?>
								</p>
							</div>
							<div class="lmsgb-dash-row-state">
								<span class="<?php echo esc_attr( $lmsgb_tone_class( 'ok' ) ); ?>"><?php esc_html_e( 'Included', 'lms-gearbox' ); ?></span>
								<span class="lmsgb-dash-version"><?php echo esc_html( 'v' . LMSGB_CORE_VERSION ); ?></span>
							</div>
							<div class="lmsgb-dash-row-action"></div>
						</li>
					<?php endif; ?>
					<?php
					$lmsgb_words = array(
						'active'   => array( __( 'Active', 'lms-gearbox' ), 'ok' ),
						'blocked'  => array( __( 'Active, not running', 'lms-gearbox' ), 'bad' ),
						'inactive' => array( __( 'Installed, inactive', 'lms-gearbox' ), 'warn' ),
						'missing'  => array( __( 'Not installed', 'lms-gearbox' ), 'muted' ),
					);
					?>
					<?php foreach ( $lmsgb_addons as $lmsgb_key => $lmsgb_a ) : ?>
						<?php $lmsgb_state = $lmsgb_a['install']['state']; ?>
						<li class="lmsgb-dash-row" data-addon="<?php echo esc_attr( $lmsgb_key ); ?>" data-state="<?php echo esc_attr( $lmsgb_state ); ?>">
							<div class="lmsgb-dash-row-main">
								<h3><?php echo esc_html( $lmsgb_a['name'] ); ?></h3>
								<p><?php echo esc_html( $lmsgb_a['desc'] ); ?></p>
								<?php if ( 'blocked' === $lmsgb_state ) : ?>
									<p class="lmsgb-dash-note"><?php echo esc_html( $lmsgb_a['install']['reason'] ); ?></p>
								<?php elseif ( 'active' === $lmsgb_state ) : ?>
									<?php
									$lmsgb_extra = array(
										'audit'   => array( 'lmsgb-orphan-detector' => __( 'Orphan Detector', 'lms-gearbox' ), 'lmsgb-curriculum-search' => __( 'Curriculum Search', 'lms-gearbox' ) ),
									);
									$lmsgb_sub_links = array();
									foreach ( isset( $lmsgb_extra[ $lmsgb_key ] ) ? $lmsgb_extra[ $lmsgb_key ] : array() as $lmsgb_s => $lmsgb_t ) {
										$lmsgb_u = lmsgb_dash_page_url( array( $lmsgb_s ) );
										if ( '' !== $lmsgb_u ) {
											$lmsgb_sub_links[] = '<a href="' . esc_url( $lmsgb_u ) . '">' . esc_html( $lmsgb_t ) . '</a>';
										}
									}
									?>
									<?php if ( $lmsgb_sub_links ) : ?>
										<p class="lmsgb-dash-links"><?php echo implode( ' <span aria-hidden="true">·</span> ', $lmsgb_sub_links ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each part escaped above. ?></p>
									<?php endif; ?>
								<?php endif; ?>
							</div>
							<div class="lmsgb-dash-row-state">
								<span class="<?php echo esc_attr( $lmsgb_tone_class( $lmsgb_words[ $lmsgb_state ][1] ) ); ?>"><?php echo esc_html( $lmsgb_words[ $lmsgb_state ][0] ); ?></span>
								<?php if ( '' !== $lmsgb_a['install']['version'] ) : ?>
									<span class="lmsgb-dash-version"><?php echo esc_html( 'v' . $lmsgb_a['install']['version'] ); ?></span>
								<?php endif; ?>
							</div>
							<div class="lmsgb-dash-row-action">
								<?php if ( 'active' === $lmsgb_state && '' !== $lmsgb_a['open_url'] ) : ?>
									<a class="button" href="<?php echo esc_url( $lmsgb_a['open_url'] ); ?>"><?php echo esc_html( $lmsgb_a['open'] ); ?><span class="screen-reader-text"> <?php echo esc_html( $lmsgb_a['name'] ); ?></span></a>
								<?php elseif ( 'inactive' === $lmsgb_state || 'blocked' === $lmsgb_state ) : ?>
									<a class="button" href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>"><?php esc_html_e( 'Go to Plugins', 'lms-gearbox' ); ?><span class="screen-reader-text"> <?php echo esc_html( $lmsgb_a['name'] ); ?></span></a>
								<?php elseif ( 'missing' === $lmsgb_state ) : ?>
									<a href="<?php echo esc_url( lmsgb_addon_url( $lmsgb_key ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Learn more', 'lms-gearbox' ); ?><span class="screen-reader-text"> <?php echo esc_html( $lmsgb_a['name'] ); ?></span><?php echo $lmsgb_new_tab; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></a>
								<?php endif; ?>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>

			<section class="lmsgb-dash-panel lmsgb-dash-recent" aria-labelledby="lmsgb-dash-recent-title">
				<div class="lmsgb-dash-panel-head">
					<h2 id="lmsgb-dash-recent-title"><?php esc_html_e( 'Recent changes', 'lms-gearbox' ); ?></h2>
					<?php if ( '' !== $lmsgb_dash['history_url'] ) : ?>
						<a href="<?php echo esc_url( $lmsgb_dash['history_url'] ); ?>"><?php esc_html_e( 'Open History', 'lms-gearbox' ); ?></a>
					<?php endif; ?>
				</div>
				<?php if ( ! $lmsgb_dash['recent']['available'] ) : ?>
					<p class="lmsgb-dash-empty" data-recent="unavailable"><?php esc_html_e( 'Recent changes are unavailable: the change records could not be read.', 'lms-gearbox' ); ?></p>
				<?php elseif ( ! $lmsgb_dash['recent']['rows'] ) : ?>
					<p class="lmsgb-dash-empty" data-recent="empty"><?php esc_html_e( 'No bulk changes in the last 7 days.', 'lms-gearbox' ); ?></p>
				<?php else : ?>
					<div class="lmsgb-dash-table-wrap">
						<table class="lmsgb-dash-table">
							<thead>
								<tr>
									<th scope="col"><?php esc_html_e( 'Started', 'lms-gearbox' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Type', 'lms-gearbox' ); ?></th>
									<th scope="col" class="num"><?php esc_html_e( 'Items', 'lms-gearbox' ); ?></th>
									<th scope="col" class="num"><?php esc_html_e( 'Updated', 'lms-gearbox' ); ?></th>
									<th scope="col" class="num"><?php esc_html_e( 'Failed', 'lms-gearbox' ); ?></th>
									<th scope="col" class="num"><?php esc_html_e( 'Waiting', 'lms-gearbox' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Result', 'lms-gearbox' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php
								$lmsgb_results = array(
									'finished'   => array( __( 'Finished', 'lms-gearbox' ), 'ok' ),
									'partial'    => array( __( 'Finished with problems', 'lms-gearbox' ), 'warn' ),
									'failed'     => array( __( 'Failed', 'lms-gearbox' ), 'bad' ),
									'running'    => array( __( 'Not finished', 'lms-gearbox' ), 'info' ),
									'incomplete' => array( __( 'Record incomplete', 'lms-gearbox' ), 'warn' ),
									'norecord'   => array( __( 'No item records', 'lms-gearbox' ), 'muted' ),
								);
								?>
								<?php foreach ( $lmsgb_dash['recent']['rows'] as $lmsgb_r ) : ?>
									<?php $lmsgb_known = 'norecord' !== $lmsgb_r['state']; ?>
									<tr data-state="<?php echo esc_attr( $lmsgb_r['state'] ); ?>">
										<td data-label="<?php esc_attr_e( 'Started', 'lms-gearbox' ); ?>">
											<?php echo esc_html( mysql2date( $lmsgb_dt, $lmsgb_r['created'] ) ); ?>
											<span class="lmsgb-dash-sub">
												<?php echo esc_html( 'sync' === $lmsgb_r['mode'] ? __( 'Immediate', 'lms-gearbox' ) : __( 'Background', 'lms-gearbox' ) ); ?>
												·
												<?php
												/* translators: %s: short batch reference, as shown in History */
												printf( esc_html__( 'Ref %s', 'lms-gearbox' ), '<code>' . esc_html( $lmsgb_r['ref'] ) . '…</code>' );
												?>
											</span>
										</td>
										<td data-label="<?php esc_attr_e( 'Type', 'lms-gearbox' ); ?>"><?php echo esc_html( $lmsgb_r['type'] ); ?></td>
										<td class="num" data-label="<?php esc_attr_e( 'Items', 'lms-gearbox' ); ?>"><?php echo esc_html( number_format_i18n( $lmsgb_r['total'] ) ); ?></td>
										<td class="num" data-label="<?php esc_attr_e( 'Updated', 'lms-gearbox' ); ?>"><?php echo $lmsgb_known ? esc_html( number_format_i18n( $lmsgb_r['updated'] ) ) : $lmsgb_dash_na; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></td>
										<td class="num" data-label="<?php esc_attr_e( 'Failed', 'lms-gearbox' ); ?>"><?php echo $lmsgb_known ? esc_html( number_format_i18n( $lmsgb_r['failed'] ) ) : $lmsgb_dash_na; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></td>
										<td class="num" data-label="<?php esc_attr_e( 'Waiting', 'lms-gearbox' ); ?>"><?php echo $lmsgb_known ? esc_html( number_format_i18n( $lmsgb_r['waiting'] ) ) : $lmsgb_dash_na; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></td>
										<td data-label="<?php esc_attr_e( 'Result', 'lms-gearbox' ); ?>">
											<span class="<?php echo esc_attr( $lmsgb_tone_class( $lmsgb_results[ $lmsgb_r['state'] ][1] ) ); ?>"><?php echo esc_html( $lmsgb_results[ $lmsgb_r['state'] ][0] ); ?></span>
											<?php if ( 'incomplete' === $lmsgb_r['state'] ) : ?>
												<span class="lmsgb-dash-sub">
													<?php
													/* translators: 1: items with a record, 2: items in the change */
													printf( esc_html__( '%1$s of %2$s items have a record.', 'lms-gearbox' ), esc_html( number_format_i18n( $lmsgb_r['recorded'] ) ), esc_html( number_format_i18n( $lmsgb_r['total'] ) ) );
													?>
												</span>
											<?php endif; ?>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
				<p class="lmsgb-dash-foot">
					<?php esc_html_e( 'Bulk changes from the last 7 days. Failed includes canceled or unqueued items; items you cannot edit are skipped before a change starts.', 'lms-gearbox' ); ?>
				</p>
			</section>

		</div>

		<div class="lmsgb-dash-col lmsgb-dash-col-side">

			<?php
			/**
			 * Extra Dashboard panels (side column), added by other plugins.
			 *
			 * @since 1.1.0
			 *
			 * @param array $dash Dashboard data (lmsgb_dash_collect()).
			 */
			do_action( 'lmsgb_dashboard_side_panels', $lmsgb_dash );
			?>

			<section class="lmsgb-dash-panel lmsgb-dash-system" aria-labelledby="lmsgb-dash-system-title">
				<div class="lmsgb-dash-panel-head">
					<h2 id="lmsgb-dash-system-title"><?php esc_html_e( 'Site & system', 'lms-gearbox' ); ?></h2>
				</div>
				<dl class="lmsgb-dash-sys">
					<div><dt><?php esc_html_e( 'LMS Gearbox Core', 'lms-gearbox' ); ?></dt><dd><?php echo esc_html( LMSGB_CORE_VERSION ); ?> · <?php esc_html_e( 'Free', 'lms-gearbox' ); ?></dd></div>
					<div><dt><?php esc_html_e( 'LearnDash', 'lms-gearbox' ); ?></dt><dd><?php echo esc_html( '' !== $lmsgb_dash['ld_version'] ? $lmsgb_dash['ld_version'] : __( 'Version not reported', 'lms-gearbox' ) ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Job processing', 'lms-gearbox' ); ?></dt><dd><?php echo esc_html( $lmsgb_dash['background'] ? __( 'Background (Action Scheduler)', 'lms-gearbox' ) : __( 'Immediate (no Action Scheduler)', 'lms-gearbox' ) ); ?></dd></div>
					<div><dt><?php esc_html_e( 'WordPress / PHP', 'lms-gearbox' ); ?></dt><dd><?php echo esc_html( get_bloginfo( 'version' ) . ' / ' . PHP_VERSION ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Confirm before applying', 'lms-gearbox' ); ?></dt><dd><?php echo esc_html( 'on' === $lmsgb_dash['settings']['confirm_before_apply'] ? __( 'On', 'lms-gearbox' ) : __( 'Off', 'lms-gearbox' ) ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Activity Log', 'lms-gearbox' ); ?></dt><dd><?php echo esc_html( 'off' !== $lmsgb_dash['settings']['activity_log'] ? __( 'On', 'lms-gearbox' ) : __( 'Off', 'lms-gearbox' ) ); ?></dd></div>
				</dl>
				<p class="lmsgb-dash-links">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=lmsgb-settings' ) ); ?>"><?php esc_html_e( 'Settings', 'lms-gearbox' ); ?></a>
					<span aria-hidden="true">·</span>
					<a href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>"><?php esc_html_e( 'Plugins', 'lms-gearbox' ); ?></a>
					<?php if ( '' !== $lmsgb_dash['account_url'] ) : ?>
						<span aria-hidden="true">·</span>
						<a href="<?php echo esc_url( $lmsgb_dash['account_url'] ); ?>"><?php esc_html_e( 'Account', 'lms-gearbox' ); ?></a>
					<?php endif; ?>
				</p>
			</section>

		</div>

	</div>
</div>
