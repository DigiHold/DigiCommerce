<?php
/**
 * Login form template: log in, create an account, ask for a reset link or a sign in link
 *
 * This template can be overridden by copying it to yourtheme/digicommerce/account/form-login.php
 *
 * @version 1.4.3
 */

defined( 'ABSPATH' ) || exit;

// Safely get and sanitize the redirect_to parameter
$redirect_to = '';
if ( isset( $_GET['redirect_to'] ) ) { // phpcs:ignore
	$redirect_to = esc_url_raw( wp_unslash( $_GET['redirect_to'] ) ); // phpcs:ignore

	// Additional security: ensure it's a local URL
	if ( ! wp_validate_redirect( $redirect_to ) ) {
		$redirect_to = '';
	}
}

$account_url   = get_permalink( DigiCommerce()->get_option( 'account_page_id' ) );
$can_register  = (bool) DigiCommerce()->get_option( 'register_form' );
$magic_link_on = (bool) DigiCommerce()->get_option( 'magic_link_login' );

// The form on screen: each has its own address, and only that one holds the h1. account.js swaps both in place.
$titles = array(
	'login'        => __( 'Log in', 'digicommerce' ),
	'register'     => __( 'Create an account', 'digicommerce' ),
	'lostpassword' => __( 'Reset password', 'digicommerce' ),
);
$shown  = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks the form to show.
if ( ! isset( $titles[ $shown ] ) || ( 'register' === $shown && ! $can_register ) ) {
	$shown = 'login';
}

// Words of the Show button of a password field.
$show_words = sprintf(
	'data-show="%s" data-hide="%s"',
	esc_attr__( 'Show', 'digicommerce' ),
	esc_attr__( 'Hide', 'digicommerce' )
);

// The note under each form that reCAPTCHA checks it.
$recaptcha_note = sprintf(
	/* translators: 1: link to the privacy policy of Google, 2: link to the terms of Google */
	__( 'This form is protected by reCAPTCHA, and the Google %1$s and %2$s apply.', 'digicommerce' ),
	'<a href="https://policies.google.com/privacy" target="_blank" rel="noopener">' . esc_html__( 'privacy policy', 'digicommerce' ) . '</a>',
	'<a href="https://policies.google.com/terms" target="_blank" rel="noopener">' . esc_html__( 'terms', 'digicommerce' ) . '</a>'
);
?>

<div class="dc">
	<div class="dc-auth is-centered">
		<!-- The logo of the site, or its name -->
		<p class="dc-auth-logo">
			<?php
			$custom_logo_id = get_theme_mod( 'custom_logo' );
			if ( $custom_logo_id ) {
				echo wp_get_attachment_image(
					$custom_logo_id,
					'full',
					false,
					array(
						'loading' => 'eager',
						'alt'     => get_bloginfo( 'name' ),
					)
				);
			} else {
				echo '<span>' . esc_html( get_bloginfo( 'name' ) ) . '</span>';
			}
			?>
		</p>

		<!-- Log in -->
		<form id="digicommerce-login-form" method="post" data-title="<?php echo esc_attr( $titles['login'] ); ?>"<?php echo 'login' === $shown ? '' : ' hidden'; ?>>
			<input type="hidden" name="redirect_to" value="<?php echo esc_url( $redirect_to ); ?>">

			<div class="dc-auth-head">
				<?php if ( 'login' === $shown ) : ?>
					<h1><?php echo esc_html( $titles['login'] ); ?></h1>
				<?php endif; ?>
				<?php if ( $register_text ) : ?>
					<p class="digi__register"><?php echo wp_kses_post( $register_text ); ?></p>
				<?php elseif ( $can_register ) : ?>
					<p class="digi__register"><?php printf( '<a href="%s" id="show-register">%s</a>', esc_url( add_query_arg( 'action', 'register', $account_url ) ), esc_html__( 'Create an account', 'digicommerce' ) ); ?></p>
				<?php endif; ?>
			</div>

			<div id="login-message" class="dc-note" role="alert" hidden></div>

			<?php do_action( 'digicommerce_social_login_buttons', 'login' ); ?>

			<div class="dc-field">
				<label for="username"><?php esc_html_e( 'Email or username', 'digicommerce' ); ?></label>
				<input type="text" id="username" name="username" autocomplete="username" required>
			</div>

			<div class="dc-field">
				<label for="password"><?php esc_html_e( 'Password', 'digicommerce' ); ?></label>
				<div class="dc-password">
					<input type="password" id="password" name="password" autocomplete="current-password" required>
					<button type="button" aria-controls="password" <?php echo $show_words; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?>><?php esc_html_e( 'Show', 'digicommerce' ); ?></button>
				</div>
			</div>

			<div class="dc-auth-row">
				<label class="dc-check"><input type="checkbox" id="remember" name="remember"><span><?php esc_html_e( 'Remember me', 'digicommerce' ); ?></span></label>
				<a href="<?php echo esc_url( add_query_arg( 'action', 'lostpassword', $account_url ) ); ?>" id="show-lost-password"><?php esc_html_e( 'Forgot your password?', 'digicommerce' ); ?></a>
			</div>

			<button type="submit" class="dc-button is-block"><span class="text"><?php esc_html_e( 'Log in', 'digicommerce' ); ?></span></button>

			<?php if ( $magic_link_on ) : ?>
				<p><button type="button" class="dc-link-button" id="magic-open" aria-expanded="false" aria-controls="digicommerce-magic-link-form"><?php esc_html_e( 'Email me a sign in link instead', 'digicommerce' ); ?></button></p>
			<?php endif; ?>

			<?php wp_nonce_field( 'digicommerce_login_nonce', 'digicommerce_login_nonce' ); ?>

			<?php if ( $recaptcha_enabled ) : ?>
				<p class="dc-help"><?php echo wp_kses_post( $recaptcha_note ); ?></p>
			<?php endif; ?>
		</form>

		<?php echo DigiCommerce_Magic_Link::form(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built. ?>

		<?php if ( $can_register ) : ?>
			<!-- Create an account -->
			<form id="digicommerce-register-form" method="post" data-title="<?php echo esc_attr( $titles['register'] ); ?>"<?php echo 'register' === $shown ? '' : ' hidden'; ?>>
				<div class="dc-auth-head">
					<?php if ( 'register' === $shown ) : ?>
						<h1><?php echo esc_html( $titles['register'] ); ?></h1>
					<?php endif; ?>
					<p class="digi__login">
						<?php
						if ( $login_text ) {
							echo wp_kses_post( $login_text );
						} else {
							printf( '<a href="%s" id="show-login">%s</a>', esc_url( $account_url ), esc_html__( 'Log in to an existing account', 'digicommerce' ) );
						}
						?>
					</p>
				</div>

				<div id="register-message" class="dc-note" role="alert" hidden></div>

				<?php do_action( 'digicommerce_social_login_buttons', 'register' ); ?>

				<div class="dc-field">
					<label for="reg_username"><?php esc_html_e( 'Username', 'digicommerce' ); ?></label>
					<input type="text" id="reg_username" name="username" autocomplete="username" required>
				</div>

				<div class="dc-field">
					<label for="reg_email"><?php esc_html_e( 'Email', 'digicommerce' ); ?></label>
					<input type="email" id="reg_email" name="email" autocomplete="email" placeholder="<?php esc_attr_e( 'you@example.com', 'digicommerce' ); ?>" required>
				</div>

				<div class="dc-field">
					<label for="reg_password"><?php esc_html_e( 'Password', 'digicommerce' ); ?></label>
					<div class="dc-password">
						<input type="password" id="reg_password" name="password" autocomplete="new-password" minlength="8" required>
						<button type="button" aria-controls="reg_password" <?php echo $show_words; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?>><?php esc_html_e( 'Show', 'digicommerce' ); ?></button>
					</div>
				</div>

				<div class="dc-field">
					<label for="reg_password_repeat"><?php esc_html_e( 'Repeat the password', 'digicommerce' ); ?></label>
					<div class="dc-password">
						<input type="password" id="reg_password_repeat" name="password_repeat" autocomplete="new-password" minlength="8" required>
						<button type="button" aria-controls="reg_password_repeat" <?php echo $show_words; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?>><?php esc_html_e( 'Show', 'digicommerce' ); ?></button>
					</div>
				</div>

				<button type="submit" class="dc-button is-block"><span class="text"><?php esc_html_e( 'Create the account', 'digicommerce' ); ?></span></button>

				<?php wp_nonce_field( 'digicommerce_register_nonce', 'digicommerce_register_nonce' ); ?>

				<?php if ( $recaptcha_enabled ) : ?>
					<p class="dc-help"><?php echo wp_kses_post( $recaptcha_note ); ?></p>
				<?php endif; ?>
			</form>
		<?php endif; ?>

		<!-- Reset password, first step: the email of the account -->
		<form id="digicommerce-lost-password-form" method="post" data-title="<?php echo esc_attr( $titles['lostpassword'] ); ?>"<?php echo 'lostpassword' === $shown ? '' : ' hidden'; ?>>
			<div class="dc-auth-head">
				<?php if ( 'lostpassword' === $shown ) : ?>
					<h1><?php echo esc_html( $titles['lostpassword'] ); ?></h1>
				<?php endif; ?>
				<p><?php esc_html_e( 'Enter the email of your account. We send you a link to choose a new password.', 'digicommerce' ); ?></p>
			</div>

			<div class="dc-field">
				<label for="user_email"><?php esc_html_e( 'Email', 'digicommerce' ); ?></label>
				<input type="email" id="user_email" name="user_email" autocomplete="email" placeholder="<?php esc_attr_e( 'you@example.com', 'digicommerce' ); ?>" required>
			</div>

			<button type="submit" class="dc-button is-block"><span class="text"><?php esc_html_e( 'Email me a reset link', 'digicommerce' ); ?></span></button>

			<div id="lost-password-message" class="dc-note" role="status" data-sent="<?php esc_attr_e( 'If an account uses this address, a reset link is on its way, and it works for one hour.', 'digicommerce' ); ?>" hidden></div>

			<?php wp_nonce_field( 'digicommerce_lost_password_nonce', 'digicommerce_lost_password_nonce' ); ?>

			<?php if ( $recaptcha_enabled ) : ?>
				<p class="dc-help"><?php echo wp_kses_post( $recaptcha_note ); ?></p>
			<?php endif; ?>

			<p><a href="<?php echo esc_url( $account_url ); ?>" id="back-to-login"><?php esc_html_e( 'Back to log in', 'digicommerce' ); ?></a></p>
		</form>

		<p class="dc-auth-back">
			<a href="<?php echo esc_url( home_url( '/' ) ); ?>">
				<svg xmlns="http://www.w3.org/2000/svg" width="14" height="15" viewBox="0 0 14 15" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" clip-rule="evenodd" d="M4 12a.7.7 0 0 0 1.1-1L2.8 8.3h9.4a.7.7 0 1 0 0-1.4H2.8l2.3-2.7a.7.7 0 0 0-1-1l-3.3 4-.1.1c-.1.3 0 .6.2.8L4 12z"/></svg>
				<?php
				/* translators: %s: site name */
				echo esc_html( sprintf( __( 'Return to %s', 'digicommerce' ), get_bloginfo( 'name' ) ) );
				?>
			</a>
		</p>
	</div>
</div>
