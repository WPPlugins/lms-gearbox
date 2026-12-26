<?php
/**
 * Field renderer function.
 *
 * Renders a single settings field HTML element.
 * Loaded once via require_once, then called by the settings-fields partial.
 *
 * @since 1.0.0
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render a single settings field.
 *
 * @since 1.0.0
 *
 * @param string $key   Field key.
 * @param array  $field Field meta (type, default, options, desc, etc.).
 */
if ( ! function_exists( 'lmsgb_render_field' ) ) :
function lmsgb_render_field( $key, $field ) {
	$id      = 'lmsgb-field-' . esc_attr( $key );
	$name    = 'settings[' . esc_attr( $key ) . ']';
	$default = isset( $field['default'] ) ? $field['default'] : '';

	switch ( $field['type'] ) {

		case 'checkbox':
			printf(
				'<label class="lmsgb-switch">
					<input type="hidden" name="%1$s" value="" />
					<input type="checkbox" id="%2$s" name="%1$s" value="on" class="lmsgb-setting-input" />
					<span class="lmsgb-slider"></span>
				</label>',
				esc_attr( $name ),
				esc_attr( $id )
			);
			break;

		case 'number':
			printf(
				'<input type="number" id="%1$s" name="%2$s" value="%3$s" class="small-text lmsgb-setting-input"%4$s%5$s%6$s />',
				esc_attr( $id ),
				esc_attr( $name ),
				esc_attr( $default ),
				isset( $field['min'] ) ? ' min="' . esc_attr( $field['min'] ) . '"' : '',
				isset( $field['max'] ) ? ' max="' . esc_attr( $field['max'] ) . '"' : '',
				isset( $field['step'] ) ? ' step="' . esc_attr( $field['step'] ) . '"' : ''
			);
			break;

		case 'select':
			printf( '<select id="%1$s" name="%2$s" class="lmsgb-setting-input">', esc_attr( $id ), esc_attr( $name ) );
			if ( ! empty( $field['options'] ) ) {
				foreach ( $field['options'] as $val => $label ) {
					printf(
						'<option value="%1$s"%2$s>%3$s</option>',
						esc_attr( $val ),
						selected( $default, $val, false ),
						esc_html( $label )
					);
				}
			}
			echo '</select>';
			break;

		case 'textarea':
			printf(
				'<textarea id="%1$s" name="%2$s" rows="4" cols="50" class="large-text lmsgb-setting-input">%3$s</textarea>',
				esc_attr( $id ),
				esc_attr( $name ),
				esc_textarea( $default )
			);
			break;

		default:
			if ( isset( $field['format'] ) && 'date' === $field['format'] ) {
				// rev32: a date picker (value is always YYYY-MM-DD).
				printf(
					'<input type="date" id="%1$s" name="%2$s" value="%3$s" min="1970-01-01" max="9999-12-31" class="regular-text lmsgb-setting-input" />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( $default )
				);
				break;
			}
			printf(
				'<input type="text" id="%1$s" name="%2$s" value="%3$s" class="regular-text lmsgb-setting-input" />',
				esc_attr( $id ),
				esc_attr( $name ),
				esc_attr( $default )
			);
			break;
	}
}
endif;
