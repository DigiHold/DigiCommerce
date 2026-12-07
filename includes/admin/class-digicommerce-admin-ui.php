<?php
/**
 * Rows of the settings screens: one method per kind of control, each printing a whole row.
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Prints the sections and rows of the settings tabs of DigiCommerce and DigiCommerce Pro, so every tab shares one markup.
 */
class DigiCommerce_Admin_UI {

	/**
	 * Tags allowed in the sentence under a label.
	 *
	 * @var array
	 */
	const DESCRIPTION_TAGS = array(
		'a'      => array(
			'href'   => true,
			'target' => true,
			'rel'    => true,
		),
		'code'   => array(),
		'strong' => array(),
		'em'     => array(),
	);

	/**
	 * Open a section: a title and one sentence.
	 *
	 * @param string $title       Section title.
	 * @param string $description One sentence under the title.
	 * @param array  $show        Optional condition, see show_attributes().
	 * @param string $state       State of the section in a few words, shown at the far end of its title.
	 */
	public static function section_open( $title, $description = '', array $show = array(), $state = '' ) {
		printf( '<div class="digicommerce-form-section%s"%s>', ! empty( $show['visible'] ) ? ' digicommerce-field-visible' : '', self::show_attributes( $show ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in show_attributes().
		if ( $state ) {
			printf( '<div class="digicommerce-section-head"><h2>%1$s</h2><span class="digicommerce-section-state">%2$s</span></div>', esc_html( $title ), esc_html( $state ) );
		} else {
			printf( '<h2>%s</h2>', esc_html( $title ) );
		}
		if ( $description ) {
			printf( '<p class="description">%s</p>', wp_kses( $description, self::DESCRIPTION_TAGS ) );
		}
	}

	/**
	 * Close a section.
	 */
	public static function section_close() {
		echo '</div>';
	}

	/**
	 * Name of a field of the settings option.
	 *
	 * @param array $args Field arguments: name, or key of the option.
	 * @return string
	 */
	private static function name( array $args ) {
		return isset( $args['name'] ) ? $args['name'] : $args['key'];
	}

	/**
	 * Id of a field.
	 *
	 * @param array $args Field arguments.
	 * @return string
	 */
	private static function id( array $args ) {
		return isset( $args['id'] ) ? $args['id'] : 'digicommerce_' . $args['key'];
	}

	/**
	 * Attributes that show a row or a section only while another field has a value.
	 *
	 * @param array $show when (field key), value (shown when equal), not (shown when different), visible (state on load).
	 * @return string
	 */
	private static function show_attributes( array $show ) {
		if ( empty( $show['when'] ) ) {
			return '';
		}

		$attributes = ' data-show-when="' . esc_attr( $show['when'] ) . '"';
		if ( isset( $show['value'] ) ) {
			$attributes .= ' data-show-value="' . esc_attr( $show['value'] ) . '"';
		}
		if ( isset( $show['not'] ) ) {
			$attributes .= ' data-show-not="' . esc_attr( $show['not'] ) . '"';
		}

		return $attributes;
	}

	/**
	 * Open a row: the label and its sentence on the left, then the field column.
	 *
	 * @param array $args label, description, show, and the id the label points to (empty for a group).
	 * @param bool  $for  Whether the label points to one field.
	 */
	private static function row_open( array $args, $for = true ) {
		$show  = isset( $args['show'] ) ? $args['show'] : array();
		$class = 'digicommerce-form-row' . ( ! empty( $show['visible'] ) ? ' digicommerce-field-visible' : '' );

		printf( '<div class="%s"%s>', esc_attr( $class ), self::show_attributes( $show ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in show_attributes().
		echo '<div class="digicommerce-row-label">';
		if ( $for ) {
			printf( '<label for="%s">%s</label>', esc_attr( self::id( $args ) ), esc_html( $args['label'] ) );
		} else {
			printf( '<span class="digicommerce-row-title" id="%s-label">%s</span>', esc_attr( self::id( $args ) ), esc_html( $args['label'] ) );
		}
		if ( ! empty( $args['description'] ) ) {
			printf( '<p class="description">%s</p>', wp_kses( $args['description'], self::DESCRIPTION_TAGS ) );
		}
		echo '</div><div class="digicommerce-field-wrap">';
	}

	/**
	 * Close a row, with an optional note under the field.
	 *
	 * @param array $args Field arguments, note.
	 */
	private static function row_close( array $args ) {
		if ( ! empty( $args['note'] ) ) {
			printf( '<p class="description">%s</p>', wp_kses( $args['note'], self::DESCRIPTION_TAGS ) );
		}
		echo '</div></div>';
	}

	/**
	 * Extra attributes of an input, already escaped.
	 *
	 * @param array $attributes Name => value.
	 * @return string
	 */
	private static function attributes( array $attributes ) {
		$html = '';
		foreach ( $attributes as $name => $value ) {
			$html .= ' ' . esc_attr( $name ) . '="' . esc_attr( $value ) . '"';
		}
		return $html;
	}

	/**
	 * A text field.
	 *
	 * @param array $args key or name, label, description, value, placeholder, type, attributes, show, note.
	 */
	public static function text( array $args ) {
		self::row_open( $args );
		printf(
			'<input type="%1$s" id="%2$s" name="%3$s" value="%4$s"%5$s%6$s />',
			esc_attr( isset( $args['type'] ) ? $args['type'] : 'text' ),
			esc_attr( self::id( $args ) ),
			esc_attr( self::name( $args ) ),
			esc_attr( isset( $args['value'] ) ? $args['value'] : '' ),
			! empty( $args['placeholder'] ) ? ' placeholder="' . esc_attr( $args['placeholder'] ) . '"' : '',
			self::attributes( isset( $args['attributes'] ) ? $args['attributes'] : array() ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in attributes().
		);
		self::row_close( $args );
	}

	/**
	 * A text area.
	 *
	 * @param array $args key or name, label, description, value, rows, attributes, show, note.
	 */
	public static function textarea( array $args ) {
		self::row_open( $args );
		printf(
			'<textarea id="%1$s" name="%2$s" rows="%3$d"%4$s>%5$s</textarea>',
			esc_attr( self::id( $args ) ),
			esc_attr( self::name( $args ) ),
			isset( $args['rows'] ) ? (int) $args['rows'] : 3,
			self::attributes( isset( $args['attributes'] ) ? $args['attributes'] : array() ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in attributes().
			esc_textarea( isset( $args['value'] ) ? $args['value'] : '' )
		);
		self::row_close( $args );
	}

	/**
	 * A number with its unit inside the field.
	 *
	 * @param array $args key or name, label, description, value, min, max, step, unit, attributes, show, note.
	 */
	public static function number( array $args ) {
		self::row_open( $args );
		echo '<div class="digicommerce-unit-field">';
		printf(
			'<input type="number" id="%1$s" name="%2$s" value="%3$s" min="%4$s"%5$s step="%6$s" inputmode="%7$s"%8$s />',
			esc_attr( self::id( $args ) ),
			esc_attr( self::name( $args ) ),
			esc_attr( isset( $args['value'] ) ? $args['value'] : '' ),
			esc_attr( isset( $args['min'] ) ? $args['min'] : 0 ),
			isset( $args['max'] ) ? ' max="' . esc_attr( $args['max'] ) . '"' : '',
			esc_attr( isset( $args['step'] ) ? $args['step'] : 1 ),
			( isset( $args['step'] ) && floor( (float) $args['step'] ) !== (float) $args['step'] ) ? 'decimal' : 'numeric',
			self::attributes( isset( $args['attributes'] ) ? $args['attributes'] : array() ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in attributes().
		);
		if ( ! empty( $args['unit'] ) ) {
			printf( '<span>%s</span>', esc_html( $args['unit'] ) );
		}
		echo '</div>';
		self::row_close( $args );
	}

	/**
	 * The switch itself, with a hidden 0 so an unchecked switch is posted too.
	 *
	 * @param array $args key or name, checked, label (for screen readers), attributes.
	 */
	public static function switch_control( array $args ) {
		printf( '<input type="hidden" name="%s" value="0" />', esc_attr( self::name( $args ) ) );
		printf(
			'<label class="digicommerce-toggle-switch"><input type="checkbox" id="%1$s" name="%2$s" value="1"%3$s%4$s%5$s /><span class="digicommerce-toggle-slider"></span></label>',
			esc_attr( self::id( $args ) ),
			esc_attr( self::name( $args ) ),
			checked( ! empty( $args['checked'] ), true, false ),
			! empty( $args['aria_label'] ) ? ' aria-label="' . esc_attr( $args['aria_label'] ) . '"' : '',
			self::attributes( isset( $args['attributes'] ) ? $args['attributes'] : array() ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in attributes().
		);
	}

	/**
	 * A switch.
	 *
	 * @param array $args key or name, label, description, checked, attributes, show, note.
	 */
	public static function toggle( array $args ) {
		self::row_open( $args );
		self::switch_control( $args );
		self::row_close( $args );
	}

	/**
	 * A switch with the text it turns on beside it. The text field is disabled while the switch is off.
	 *
	 * @param array $args key, label, description, checked, text_key, text, show.
	 */
	public static function toggle_text( array $args ) {
		$text_args = array(
			'key' => $args['text_key'],
		);

		self::row_open( array_merge( $args, array( 'key' => $args['text_key'] ) ) );
		echo '<div class="digicommerce-toggle-field">';
		self::switch_control(
			array(
				'key'        => $args['key'],
				'checked'    => $args['checked'],
				'aria_label' => isset( $args['aria_label'] ) ? $args['aria_label'] : $args['label'],
				'attributes' => array( 'data-enables' => self::id( $text_args ) ),
			)
		);
		printf(
			'<input type="text" id="%1$s" name="%2$s" value="%3$s"%4$s%5$s />',
			esc_attr( self::id( $text_args ) ),
			esc_attr( self::name( $text_args ) ),
			esc_attr( $args['text'] ),
			empty( $args['checked'] ) ? ' readonly' : '',
			self::attributes( isset( $args['text_attributes'] ) ? $args['text_attributes'] : array() ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in attributes().
		);
		echo '</div>';
		self::row_close( $args );
	}

	/**
	 * A choice among a few modes, as segmented buttons.
	 *
	 * @param array $args key or name, label, description, value, options (value => label), attributes, show, note.
	 */
	public static function choice( array $args ) {
		self::row_open( $args, false );
		printf( '<div class="digicommerce-button-group" role="radiogroup" aria-labelledby="%s-label">', esc_attr( self::id( $args ) ) );
		foreach ( $args['options'] as $value => $label ) {
			printf(
				'<label><input type="radio" name="%1$s" value="%2$s"%3$s%4$s /><span>%5$s</span></label>',
				esc_attr( self::name( $args ) ),
				esc_attr( $value ),
				checked( (string) $args['value'], (string) $value, false ),
				self::attributes( isset( $args['attributes'] ) ? $args['attributes'] : array() ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in attributes().
				esc_html( $label )
			);
		}
		echo '</div>';
		self::row_close( $args );
	}

	/**
	 * A select.
	 *
	 * @param array $args key or name, label, description, value, options (value => label), attributes, show, note.
	 */
	public static function select( array $args ) {
		self::row_open( $args );
		printf(
			'<select id="%1$s" name="%2$s"%3$s>',
			esc_attr( self::id( $args ) ),
			esc_attr( self::name( $args ) ),
			self::attributes( isset( $args['attributes'] ) ? $args['attributes'] : array() ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in attributes().
		);
		foreach ( $args['options'] as $value => $label ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $value ), selected( (string) $args['value'], (string) $value, false ), esc_html( $label ) );
		}
		echo '</select>';
		self::row_close( $args );
	}

	/**
	 * A select of the published pages.
	 *
	 * @param array $args key or name, label, description, value, none (label of the empty choice), show, note.
	 */
	public static function page_select( array $args ) {
		$pages   = get_pages(
			array(
				'sort_column' => 'post_title',
				'post_status' => 'publish',
			)
		);
		$options = array( '0' => isset( $args['none'] ) ? $args['none'] : __( 'No page', 'digicommerce' ) );
		foreach ( $pages as $page ) {
			$options[ $page->ID ] = $page->post_title ? $page->post_title : '#' . $page->ID;
		}

		self::select( array_merge( $args, array( 'options' => $options ) ) );
	}

	/**
	 * The colour field itself: the native picker and the value it holds.
	 *
	 * @param array $args key or name, value, default, aria_label.
	 */
	public static function color_control( array $args ) {
		$value = $args['value'] ? $args['value'] : $args['default'];
		printf(
			'<label class="digicommerce-color-field"><input type="color" id="%1$s" name="%2$s" value="%3$s" data-default="%4$s"%5$s /><span>%6$s</span></label>',
			esc_attr( self::id( $args ) ),
			esc_attr( self::name( $args ) ),
			esc_attr( $value ),
			esc_attr( $args['default'] ),
			! empty( $args['aria_label'] ) ? ' aria-label="' . esc_attr( $args['aria_label'] ) . '"' : '',
			esc_html( strtoupper( $value ) )
		);
	}

	/**
	 * A colour.
	 *
	 * @param array $args key, label, description, value, default, show.
	 */
	public static function color( array $args ) {
		self::row_open( $args );
		self::color_control( $args );
		self::row_close( $args );
	}

	/**
	 * Several colours of one element in a grid, each with a small caption.
	 *
	 * @param array $args id, label, description, colors (list of key, caption, value, default, alpha), show.
	 */
	public static function color_grid( array $args ) {
		self::row_open( $args, false );
		echo '<div class="digicommerce-color-grid">';
		foreach ( $args['colors'] as $color ) {
			echo '<div>';
			printf( '<span>%s</span>', esc_html( $color['caption'] ) );
			self::color_control( array_merge( $color, array( 'aria_label' => $args['label'] . ', ' . $color['caption'] ) ) );
			echo '</div>';
		}
		echo '</div>';
		self::row_close( $args );
	}

	/**
	 * An image from the media library, stored as its attachment id.
	 *
	 * @param array $args key, label, description, value (attachment id), show, note.
	 */
	public static function image( array $args ) {
		$id    = self::id( $args );
		$value = absint( $args['value'] );

		self::row_open( $args, false );
		echo '<div class="digicommerce-media" data-media>';
		printf( '<input type="hidden" id="%1$s" name="%2$s" value="%3$s" data-media-input />', esc_attr( $id ), esc_attr( self::name( $args ) ), esc_attr( $value ? $value : '' ) );
		printf( '<div class="digicommerce-media-preview" data-media-preview %1$s>%2$s</div>', $value ? '' : 'hidden', $value ? wp_get_attachment_image( $value, 'medium' ) : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_get_attachment_image() escapes its attributes.
		echo '<div class="digicommerce-media-buttons">';
		printf( '<button type="button" class="digicommerce-button-secondary" data-media-choose>%s</button>', esc_html__( 'Choose an image', 'digicommerce' ) );
		printf( '<button type="button" class="digicommerce-link-button" data-media-remove %1$s>%2$s</button>', $value ? '' : 'hidden', esc_html__( 'Remove', 'digicommerce' ) );
		echo '</div></div>';
		self::row_close( $args );
	}

	/**
	 * A secret (API key, signing secret): hidden as dots, with a Show button in the same box.
	 *
	 * @param array $args key, label, description, value, show, note.
	 */
	public static function secret( array $args ) {
		self::row_open( $args );
		printf(
			'<div class="digicommerce-joined-field"><input type="password" id="%1$s" name="%2$s" value="%3$s" autocomplete="off" spellcheck="false" /><button type="button" data-show-secret="%1$s" aria-pressed="false" %4$s>%5$s</button></div>',
			esc_attr( self::id( $args ) ),
			esc_attr( self::name( $args ) ),
			esc_attr( isset( $args['value'] ) ? $args['value'] : '' ),
			empty( $args['value'] ) ? 'hidden' : '',
			esc_html__( 'Show', 'digicommerce' )
		);
		self::row_close( $args );
	}

	/**
	 * A rich text field, with the small editor of WordPress.
	 *
	 * @param array $args key, label, description, value, rows, show, note.
	 */
	public static function editor( array $args ) {
		self::row_open( $args );
		wp_editor(
			(string) $args['value'],
			self::id( $args ),
			array(
				'textarea_name' => self::name( $args ),
				'textarea_rows' => isset( $args['rows'] ) ? (int) $args['rows'] : 4,
				'media_buttons' => false,
				'teeny'         => true,
				'quicktags'     => array( 'buttons' => 'strong,em,link' ),
			)
		);
		self::row_close( $args );
	}

	/**
	 * A number and its unit of time, chosen in a select beside it.
	 *
	 * @param array $args key or name, unit_key or unit_name, label, description, value, unit, units (value => label), min, show, note.
	 */
	public static function interval( array $args ) {
		$unit_args = array(
			'key'  => isset( $args['unit_key'] ) ? $args['unit_key'] : '',
			'name' => isset( $args['unit_name'] ) ? $args['unit_name'] : ( isset( $args['unit_key'] ) ? $args['unit_key'] : '' ),
			'id'   => isset( $args['unit_id'] ) ? $args['unit_id'] : 'digicommerce_' . ( isset( $args['unit_key'] ) ? $args['unit_key'] : '' ),
		);

		self::row_open( $args );
		echo '<div class="digicommerce-inline-fields">';
		printf(
			'<input type="number" id="%1$s" name="%2$s" value="%3$s" min="%4$s" step="1" inputmode="numeric" />',
			esc_attr( self::id( $args ) ),
			esc_attr( self::name( $args ) ),
			esc_attr( isset( $args['value'] ) ? $args['value'] : '' ),
			esc_attr( isset( $args['min'] ) ? $args['min'] : 1 )
		);
		printf( '<select id="%1$s" name="%2$s" aria-label="%3$s">', esc_attr( $unit_args['id'] ), esc_attr( $unit_args['name'] ), esc_attr__( 'Unit', 'digicommerce' ) );
		foreach ( $args['units'] as $value => $label ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $value ), selected( (string) $args['unit'], (string) $value, false ), esc_html( $label ) );
		}
		echo '</select></div>';
		self::row_close( $args );
	}

	/**
	 * A row whose control another method prints. Call row_end() after the control.
	 *
	 * @param array $args id, label, description, show.
	 */
	public static function row_start( array $args ) {
		self::row_open( $args, ! empty( $args['for'] ) );
	}

	/**
	 * End of a row opened by row_start().
	 *
	 * @param array $args note.
	 */
	public static function row_end( array $args = array() ) {
		self::row_close( $args );
	}

	/**
	 * A text to copy, shown whole, with a Copy button in the same box.
	 *
	 * @param array $args id, label, description, value.
	 */
	public static function copy( array $args ) {
		self::row_open( $args, false );
		printf(
			'<div class="digicommerce-joined-field"><output id="%1$s">%2$s</output><button type="button" data-copy="%1$s">%3$s</button></div>',
			esc_attr( self::id( $args ) ),
			esc_html( $args['value'] ),
			esc_html__( 'Copy', 'digicommerce' )
		);
		self::row_close( $args );
	}
}
