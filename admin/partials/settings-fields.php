<?php
/**
 * Reusable partial: Renders one settings section.
 *
 * Expects these variables to be set before inclusion:
 *   $lmsgb_section_key  (string) — e.g. 'display_content'
 *   $lmsgb_section      (array)  — with keys 'label', 'icon', 'fields'.
 *
 * Only sections present in the settings map are rendered; a plugin adds its
 * own sections to the map through the fields filter.
 *
 * Requires lmsgb_render_field() (field-renderer.php).
 *
 * @since 1.0.0
 * @since 1.1.0 No section states other than the fields themselves.
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// rev37 (WPORG-10): reads $lmsgb_section_key / $lmsgb_section (Core's Courses editor only; add-ons ship their own copy of this partial).

$lmsgb_section_class = 'lmsgb-settings-section';
?>
<div class="<?php echo esc_attr( $lmsgb_section_class ); ?>">
	<h3 class="lmsgb-section-title" data-section="<?php echo esc_attr( $lmsgb_section_key ); ?>">
		<?php if ( ! empty( $lmsgb_section['icon'] ) ) : ?>
			<span class="dashicons <?php echo esc_attr( $lmsgb_section['icon'] ); ?>"></span>
		<?php endif; ?>
		<span class="lmsgb-section-label"><?php echo esc_html( $lmsgb_section['label'] ); ?></span>
		<span class="dashicons dashicons-arrow-down-alt2 lmsgb-toggle-icon"></span>
	</h3>

	<div class="lmsgb-section-body" id="lmsgb-section-<?php echo esc_attr( $lmsgb_section_key ); ?>">

		<table class="lmsgb-fields-table">
			<?php foreach ( $lmsgb_section['fields'] as $lmsgb_field_key => $lmsgb_field ) :
				$field_key = $lmsgb_field_key; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template-local; consumed by the field renderer below.
				$field     = $lmsgb_field; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template-local.
			?>
				<?php $lmsgb_unavailable = ! empty( $field['unavailable'] ) ? (string) $field['unavailable'] : ''; // rev29 ?>
				<tr class="lmsgb-field-row<?php echo $lmsgb_unavailable ? ' lmsgb-field-unavailable' : ''; ?>"<?php
				if ( ! empty( $field['depends'] ) && ! $lmsgb_unavailable ) {
					echo ' data-depends="' . esc_attr( $field['depends'] ) . '"';
				}
				if ( ! empty( $field['exclusive'] ) ) {
					echo ' data-exclusive="' . esc_attr( $field['exclusive'] ) . '"';
				}
				?>>
					<td class="lmsgb-enable-col">
						<input
							type="checkbox"
							class="lmsgb-enable-checkbox"
							name="enabled_fields[]"
							value="<?php echo esc_attr( $field_key ); ?>"
							<?php disabled( '' !== $lmsgb_unavailable ); ?>
							title="<?php echo $lmsgb_unavailable ? esc_attr__( 'Not available — see the note', 'lms-gearbox' ) : esc_attr__( 'Include this setting in bulk update', 'lms-gearbox' ); ?>"
						/>
					</td>
					<td class="lmsgb-label-col">
						<label for="lmsgb-field-<?php echo esc_attr( $field_key ); ?>">
							<?php echo esc_html( $field['label'] ); ?>
							<?php if ( ! empty( $field['desc'] ) ) : ?>
								<span class="lmsgb-tooltip" title="<?php echo esc_attr( $field['desc'] ); ?>">?</span>
							<?php endif; ?>
						</label>
						<?php if ( $lmsgb_unavailable ) : ?>
							<p class="lmsgb-field-unavailable-note"><?php echo esc_html( $lmsgb_unavailable ); ?></p>
						<?php endif; ?>
					</td>
					<td class="lmsgb-value-col">
						<?php if ( $lmsgb_unavailable ) : ?>
							<fieldset disabled class="lmsgb-unavailable-value"><?php lmsgb_render_field( $field_key, $field ); ?></fieldset>
						<?php else : ?>
							<?php lmsgb_render_field( $field_key, $field ); ?>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</table>
	</div>
</div>
