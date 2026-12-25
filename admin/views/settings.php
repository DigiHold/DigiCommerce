<?php
/**
 * Settings screen: the tabs in a side list, the form of the current tab beside it.
 *
 * Variables from DigiCommerce_Settings::render_settings_page(): $groups, $active_tab, $schema, $options.
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template included from a method: its variables are local.

$can_save = isset( $schema[ $active_tab ] );
?>

<div class="wrap digicommerce-admin-wrap">
	<?php require DIGICOMMERCE_PLUGIN_DIR . 'admin/views/partials/header.php'; ?>

	<?php if ( isset( $_GET['settings-updated'] ) && 'true' === $_GET['settings-updated'] ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a notice. ?>
		<div class="digicommerce-notice" role="status"><p><?php esc_html_e( 'The settings of this tab are saved.', 'digicommerce' ); ?></p></div>
	<?php endif; ?>

	<?php DigiCommerce_Optin::render( 'settings' ); ?>

	<div class="digicommerce-sheet digicommerce-settings">
		<div class="digicommerce-settings-select">
			<select aria-label="<?php esc_attr_e( 'Settings tab', 'digicommerce' ); ?>" data-tab-select>
				<?php foreach ( $groups as $group ) : ?>
					<optgroup label="<?php echo esc_attr( $group['title'] ); ?>">
						<?php foreach ( $group['tabs'] as $tab_id => $tab_label ) : ?>
							<option value="<?php echo esc_url( admin_url( 'admin.php?page=digicommerce-settings&tab=' . $tab_id ) ); ?>" <?php selected( $active_tab, $tab_id ); ?>><?php echo esc_html( $tab_label ); ?></option>
						<?php endforeach; ?>
					</optgroup>
				<?php endforeach; ?>
			</select>
		</div>

		<nav class="digicommerce-settings-nav" aria-label="<?php esc_attr_e( 'Settings tabs', 'digicommerce' ); ?>">
			<?php foreach ( $groups as $group ) : ?>
				<h2><?php echo esc_html( $group['title'] ); ?></h2>
				<ul>
					<?php foreach ( $group['tabs'] as $tab_id => $tab_label ) : ?>
						<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=digicommerce-settings&tab=' . $tab_id ) ); ?>" <?php echo $active_tab === $tab_id ? 'class="is-current" aria-current="page"' : ''; ?>><?php echo esc_html( $tab_label ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			<?php endforeach; ?>

			<?php if ( ! defined( 'DIGICOMMERCE_PRO_VERSION' ) && ! get_user_meta( get_current_user_id(), 'digicommerce_hide_upgrade', true ) ) : ?>
				<aside class="digicommerce-upgrade" aria-label="<?php esc_attr_e( 'DigiCommerce Pro', 'digicommerce' ); ?>">
					<p class="digicommerce-upgrade-title"><?php esc_html_e( 'DigiCommerce Pro', 'digicommerce' ); ?></p>
					<p><?php esc_html_e( 'For shops that sell subscriptions, licenses or courses.', 'digicommerce' ); ?></p>
					<p class="digicommerce-upgrade-price"><?php esc_html_e( 'In DigiBundle with 11 other Pro plugins, from $129 a year, with a full refund within 30 days.', 'digicommerce' ); ?></p>
					<a class="digicommerce-button" href="https://digihold.me/pricing/?utm_source=digicommerce&amp;utm_medium=settings" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See DigiBundle', 'digicommerce' ); ?></a>
					<a class="digicommerce-upgrade-hide" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=digicommerce_hide_upgrade' ), 'digicommerce_hide_upgrade' ) ); ?>"><?php esc_html_e( 'Hide this box', 'digicommerce' ); ?></a>
				</aside>
			<?php endif; ?>
		</nav>

		<form method="post" action="" class="digicommerce-form" data-digicommerce-form>
			<?php if ( $can_save ) : ?>
				<?php wp_nonce_field( 'digicommerce_settings_nonce' ); ?>
				<input type="hidden" name="active_tab" value="<?php echo esc_attr( $active_tab ); ?>" />
				<?php DigiCommerce_Settings::instance()->render_tab_content( $active_tab, $options ); ?>

				<div class="digicommerce-form-actions">
					<span class="digicommerce-save-status" role="status" data-save-status><?php esc_html_e( 'All changes are saved', 'digicommerce' ); ?></span>
					<button type="submit" name="digicommerce_save_settings" value="1" class="digicommerce-button" data-save-button><?php esc_html_e( 'Save settings', 'digicommerce' ); ?></button>
				</div>
			<?php else : ?>
				<div class="digicommerce-notice is-warning"><p><?php esc_html_e( 'Update DigiCommerce Pro to version 1.1.0 or later to edit the settings of this tab. The settings already saved keep working on your shop.', 'digicommerce' ); ?></p></div>
			<?php endif; ?>
		</form>
	</div>
</div>
