<?php
/**
 * Emails tab: the sender, the logo, which emails go out, the footer and the social links.
 *
 * Variables from DigiCommerce_Settings::render_tab_content(): $options, $ui.
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template included from a method: its variables are local.

$platforms = array(
	'facebook'  => 'Facebook',
	'twitter'   => 'X',
	'instagram' => 'Instagram',
	'linkedin'  => 'LinkedIn',
	'youtube'   => 'YouTube',
	'pinterest' => 'Pinterest',
	'tiktok'    => 'TikTok',
	'github'    => 'GitHub',
);

$social_row = static function ( $index, $profile ) use ( $platforms ) {
	?>
	<div class="digicommerce-repeater-item digicommerce-social-row" data-repeater-item>
		<select name="social_links[<?php echo esc_attr( $index ); ?>][platform]" aria-label="<?php esc_attr_e( 'Network', 'digicommerce' ); ?>">
			<?php foreach ( $platforms as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $profile['platform'], $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<input type="url" name="social_links[<?php echo esc_attr( $index ); ?>][url]" value="<?php echo esc_url( $profile['url'] ); ?>" placeholder="https://" aria-label="<?php esc_attr_e( 'Address of the profile', 'digicommerce' ); ?>" />
		<button type="button" class="digicommerce-link-button is-danger" data-repeater-remove><?php esc_html_e( 'Remove', 'digicommerce' ); ?></button>
	</div>
	<?php
};

$ui::section_open( __( 'Sender', 'digicommerce' ), __( 'The name and address your customers see in their inbox.', 'digicommerce' ) );

$ui::text(
	array(
		'key'   => 'email_from_name',
		'label' => __( 'Name', 'digicommerce' ),
		'value' => $options['email_from_name'],
	)
);

$ui::text(
	array(
		'key'         => 'email_from_address',
		'type'        => 'email',
		'label'       => __( 'Address', 'digicommerce' ),
		'description' => __( 'An address of your own domain lands in fewer spam folders.', 'digicommerce' ),
		'value'       => $options['email_from_address'],
	)
);

$ui::section_close();

$ui::section_open( __( 'Logo', 'digicommerce' ) );

$ui::image(
	array(
		'key'         => 'email_header_logo',
		'label'       => __( 'Logo on top of each email', 'digicommerce' ),
		'description' => __( 'A PNG shows in every email program.', 'digicommerce' ),
		'value'       => $options['email_header_logo'],
	)
);

$ui::number(
	array(
		'key'         => 'email_header_logo_width',
		'label'       => __( 'Width', 'digicommerce' ),
		'description' => __( 'Half the width of the file keeps it sharp on high density screens, such as 400 for a logo 800 pixels wide.', 'digicommerce' ),
		'value'       => $options['email_header_logo_width'],
		'min'         => 0,
		'max'         => 1200,
		'unit'        => 'px',
	)
);

$ui::section_close();

$ui::section_open( __( 'Emails sent', 'digicommerce' ) );

foreach ( array(
	'email_new_account'        => array( __( 'Welcome', 'digicommerce' ), __( 'To a customer, when their account is created.', 'digicommerce' ) ),
	'email_order_confirmation' => array( __( 'Order confirmation', 'digicommerce' ), __( 'To a customer, when their order is paid.', 'digicommerce' ) ),
	'email_order_cancelled'    => array( __( 'Order cancelled', 'digicommerce' ), __( 'To a customer, when their order is cancelled.', 'digicommerce' ) ),
	'email_order_refunded'     => array( __( 'Order refunded', 'digicommerce' ), __( 'To a customer, when their order is refunded.', 'digicommerce' ) ),
	'email_new_order_admin'    => array( __( 'New order', 'digicommerce' ), __( 'To you, at the address of the site, for each new order.', 'digicommerce' ) ),
) as $key => $texts ) {
	$ui::toggle(
		array(
			'key'         => $key,
			'label'       => $texts[0],
			'description' => $texts[1],
			'checked'     => ! empty( $options[ $key ] ),
		)
	);
}

$ui::section_close();

$ui::section_open( __( 'Footer', 'digicommerce' ) );

$ui::editor(
	array(
		'key'         => 'email_footer_text',
		'label'       => __( 'Text at the bottom of each email', 'digicommerce' ),
		'description' => __( 'Write {year} for the current year and {site} for the name of the site.', 'digicommerce' ),
		'value'       => $options['email_footer_text'],
		'rows'        => 3,
	)
);

$ui::toggle(
	array(
		'key'     => 'show_social_links_in_email',
		'label'   => __( 'Social links', 'digicommerce' ),
		'checked' => ! empty( $options['show_social_links_in_email'] ),
	)
);

$ui::row_start(
	array(
		'id'          => 'digicommerce_social_links',
		'label'       => __( 'Your profiles', 'digicommerce' ),
		'description' => __( 'Shown as icons, in this order.', 'digicommerce' ),
		'show'        => array(
			'when'    => 'show_social_links_in_email',
			'value'   => '1',
			'visible' => ! empty( $options['show_social_links_in_email'] ),
		),
	)
);
?>
<div class="digicommerce-repeater" data-repeater>
	<div data-repeater-list>
		<?php
		foreach ( array_values( (array) $options['social_links'] ) as $index => $profile ) {
			$social_row( $index, $profile );
		}
		?>
	</div>
	<template data-repeater-template>
		<?php
		$social_row(
			'__INDEX__',
			array(
				'platform' => 'facebook',
				'url'      => '',
			)
		);
		?>
	</template>
	<button type="button" class="digicommerce-button-secondary" data-repeater-add><?php esc_html_e( 'Add a profile', 'digicommerce' ); ?></button>
</div>
<?php
$ui::row_end();

$ui::section_close();
