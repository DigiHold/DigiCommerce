<?php
defined( 'ABSPATH' ) || exit;

/**
 * Email handling class
 */
class DigiCommerce_Emails {
	/**
	 * Instance of the class
	 *
	 * @var DigiCommerce_Emails
	 */
	private static $instance = null;

	/**
	 * Get instance
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor
	 */
	private function __construct() {
		add_action( 'init', array( $this, 'init_mailer' ) );
	}

	/**
	 * Initialize mailer settings
	 */
	public function init_mailer() {
		// Set from name and email if configured
		add_filter(
			'wp_mail_from',
			function ( $email ) {
				$from_email = DigiCommerce()->get_option( 'email_from_address' );
				return $from_email ? $from_email : $email;
			}
		);

		add_filter(
			'wp_mail_from_name',
			function ( $name ) {
				$from_name = DigiCommerce()->get_option( 'email_from_name' );
				return $from_name ? $from_name : $name;
			}
		);
	}

	/**
	 * Set HTML content type for emails
	 */
	public function set_html_content_type() {
		return 'text/html';
	}

	/**
	 * Send order confirmation email
	 *
	 * @param int $order_id Order ID.
	 */
	public function send_order_confirmation( $order_id ) {
		$order = DigiCommerce_Orders::instance()->get_order( $order_id );
		if ( ! $order ) {
			return false;
		}

		// Get email subject
		$subject = apply_filters(
			'digicommerce_order_confirmation_subject',
			sprintf(
				/* translators: %1$s: Site name, %2$s: Order ID */
				esc_html__( '[%1$s] Order Confirmation %2$s', 'digicommerce' ),
				esc_html( get_bloginfo( 'name' ) ),
				$order['order_number'] ?? $order_id
			),
			$order_id
		);

		// Get email content
		ob_start();
		DigiCommerce()->get_template(
			'emails/order-confirmation.php',
			array(
				'order_id' => $order_id,
			)
		);
		$message = ob_get_clean();

		// Send email
		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
		);

		// Use the email from the order data
		$recipient_email = $order['billing_details']['email'] ?? '';
		if ( empty( $recipient_email ) ) {
			return false;
		}

		return wp_mail( $recipient_email, $subject, $message, $headers );
	}

	/**
	 * Send welcome email
	 *
	 * @param string $user_email User email.
	 * @param string $password User password.
	 */
	public function send_welcome_email( $user_email, $password ) {
		$subject = apply_filters(
			'digicommerce_welcome_email_subject',
			sprintf(
				/* translators: %s: Site name */
				esc_html__( 'Welcome to %s', 'digicommerce' ),
				esc_html( get_bloginfo( 'name' ) )
			)
		);

		// A link to choose the password, never the password itself in an email.
		$user             = get_user_by( 'email', $user_email );
		$key              = $user ? get_password_reset_key( $user ) : '';
		$reset_page       = get_permalink( DigiCommerce()->get_option( 'reset_password_page_id' ) );
		$set_password_url = ( $user && ! is_wp_error( $key ) ) ? add_query_arg(
			array(
				'action'  => 'rp',
				'key'     => $key,
				'login'   => rawurlencode( $user->user_login ),
				'expires' => time() + DAY_IN_SECONDS,
			),
			// Without the shop's reset page, the WordPress one takes the same key.
			$reset_page ? $reset_page : network_site_url( 'wp-login.php', 'login' )
		) : '';

		ob_start();
		DigiCommerce()->get_template(
			'emails/welcome.php',
			array(
				'email'            => $user_email,
				'password'         => '',
				'set_password_url' => $set_password_url,
				'login_url'        => get_permalink( DigiCommerce()->get_option( 'account_page_id' ) ),
			)
		);
		$message = ob_get_clean();

		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
		);

		return wp_mail( $user_email, $subject, $message, $headers );
	}

	/**
	 * Send password reset email
	 *
	 * @param string $user_email User email.
	 * @param string $key Reset key.
	 * @param string $user_login User login.
	 */
	public function send_password_reset( $user_email, $key, $user_login ) {
		$subject = apply_filters(
			'digicommerce_password_reset_subject',
			sprintf(
				/* translators: %s: Site name */
				esc_html__( '%s Password Reset', 'digicommerce' ),
				get_bloginfo( 'name' )
			)
		);

		$reset_url = add_query_arg(
			array(
				'action'  => 'rp',
				'key'     => $key,
				'login'   => rawurlencode( $user_login ),
				'expires' => time() + ( 60 * 60 ), // 1 hour expiration
			),
			get_permalink( DigiCommerce()->get_option( 'reset_password_page_id' ) )
		);

		ob_start();
		DigiCommerce()->get_template(
			'emails/password-reset.php',
			array(
				'reset_url'  => $reset_url,
				'user_login' => $user_login,
			)
		);
		$message = ob_get_clean();

		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
		);

		return wp_mail( $user_email, $subject, $message, $headers );
	}

	/**
	 * Sends a sign in link.
	 *
	 * @param string $user_email Address of the account.
	 * @param string $sign_in_url Link that signs in once.
	 * @return bool
	 */
	public function send_magic_link( $user_email, $sign_in_url ) {
		$subject = apply_filters(
			'digicommerce_magic_link_subject',
			sprintf(
				/* translators: %s: Site name */
				esc_html__( 'Your sign in link for %s', 'digicommerce' ),
				get_bloginfo( 'name' )
			)
		);

		ob_start();
		DigiCommerce()->get_template( 'emails/magic-link.php', array( 'sign_in_url' => $sign_in_url ) );
		$message = ob_get_clean();

		return wp_mail( $user_email, $subject, $message, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	/**
	 * Send order cancelled notification
	 *
	 * @param int $order_id Order ID.
	 */
	public function send_order_cancelled( $order_id ) {
		$order = DigiCommerce_Orders::instance()->get_order( $order_id );
		if ( ! $order ) {
			return false;
		}

		// Get email subject
		$subject = apply_filters(
			'digicommerce_order_cancelled_subject',
			sprintf(
				/* translators: %1$s: Site name, %2$s: Order ID */
				esc_html__( '[%1$s] Order %2$s Cancelled', 'digicommerce' ),
				esc_html( get_bloginfo( 'name' ) ),
				$order['order_number'] ?? $order_id
			),
			$order_id
		);

		// Get email content
		ob_start();
		DigiCommerce()->get_template(
			'emails/order-cancelled.php',
			array(
				'order_id' => $order_id,
			)
		);
		$message = ob_get_clean();

		// Send email
		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
		);

		// Use the email from the order data
		$recipient_email = $order['billing_details']['email'] ?? '';
		if ( empty( $recipient_email ) ) {
			return false;
		}

		return wp_mail( $recipient_email, $subject, $message, $headers );
	}

	/**
	 * Send order refunded notification
	 *
	 * @param int $order_id Order ID.
	 */
	public function send_order_refunded( $order_id ) {
		$order = DigiCommerce_Orders::instance()->get_order( $order_id );
		if ( ! $order ) {
			return false;
		}

		// Get email subject
		$subject = apply_filters(
			'digicommerce_order_refunded_subject',
			sprintf(
				/* translators: %1$s: Site name, %2$s: Order ID */
				esc_html__( '[%1$s] Order %2$s Refunded', 'digicommerce' ),
				esc_html( get_bloginfo( 'name' ) ),
				$order['order_number'] ?? $order_id
			),
			$order_id
		);

		// Get email content
		ob_start();
		DigiCommerce()->get_template(
			'emails/order-refunded.php',
			array(
				'order_id' => $order_id,
			)
		);
		$message = ob_get_clean();

		// Send email
		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
		);

		// Use the email from the order data
		$recipient_email = $order['billing_details']['email'] ?? '';
		if ( empty( $recipient_email ) ) {
			return false;
		}

		return wp_mail( $recipient_email, $subject, $message, $headers );
	}

	/**
	 * Send new order notification to admin
	 *
	 * @param int $order_id Order ID.
	 */
	public function send_new_order_admin( $order_id ) {
		$order = DigiCommerce_Orders::instance()->get_order( $order_id );
		if ( ! $order ) {
			return false;
		}

		// Get admin email
		$admin_email = get_option( 'admin_email' );

		// Get email subject
		$subject = apply_filters(
			'digicommerce_new_order_admin_subject',
			sprintf(
				/* translators: %1$s: Site name, %2$s: Order number */
				esc_html__( '[%1$s] New Order %2$s', 'digicommerce' ),
				esc_html( get_bloginfo( 'name' ) ),
				$order['order_number'] ?? $order_id
			),
			$order_id
		);

		// Get email content
		ob_start();
		DigiCommerce()->get_template(
			'emails/admin-new-order.php',
			array(
				'order_id'   => $order_id,
				'order_data' => $order,
			)
		);
		$message = ob_get_clean();

		// Set email headers
		$headers = array(
			'Content-Type: text/html; charset=UTF-8',
		);

		return wp_mail( $admin_email, $subject, $message, $headers );
	}

	/**
	 * Colours of the emails: the shop's accent and ink from the Styling settings, the receipt's greys around them.
	 *
	 * @return array
	 */
	public function colors() {
		$accent = sanitize_hex_color( (string) DigiCommerce()->get_option( 'color_gold' ) );
		$accent = $accent ? $accent : '#ccb161';
		$ink    = sanitize_hex_color( (string) DigiCommerce()->get_option( 'color_dark_blue' ) );
		// The old default dark blue is not a choice of the owner: the receipt keeps its own ink then.
		$ink = ( $ink && '#09053a' !== strtolower( $ink ) ) ? $ink : '#111111';

		return array(
			'accent'      => $accent,
			'on_accent'   => DigiCommerce()->is_dark_color( $accent ) ? '#ffffff' : '#111111',
			'ink'         => $ink,
			'text'        => '#2b2b2b',
			'muted'       => '#6b6b6b',
			'line'        => '#e6e6e6',
			'line_strong' => '#cdcdcd',
			'font'        => '-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,sans-serif',
			'mono'        => 'ui-monospace,SFMono-Regular,Menlo,Consolas,monospace',
		);
	}

	/**
	 * Shop logo, or the shop name when there is no logo, at the top of every email.
	 *
	 * @return string
	 */
	public static function get_header() {
		$c    = self::instance()->colors();
		$name = get_bloginfo( 'name' );
		$logo = '';

		$logo_id = (int) DigiCommerce()->get_option( 'email_header_logo' );
		if ( ! $logo_id || ! wp_get_attachment_url( $logo_id ) ) {
			$logo_id = (int) get_theme_mod( 'custom_logo' );
		}
		$logo_url = $logo_id ? wp_get_attachment_url( $logo_id ) : '';

		if ( $logo_url ) {
			$meta  = wp_get_attachment_metadata( $logo_id );
			$width = (int) DigiCommerce()->get_option( 'email_header_logo_width' );
			if ( ! $width ) {
				$width = ! empty( $meta['width'] ) ? min( 180, (int) $meta['width'] ) : 180;
			}
			$logo = '<img src="' . esc_url( $logo_url ) . '" width="' . esc_attr( $width ) . '" alt="' . esc_attr( $name ) . '" style="display:block;width:' . esc_attr( $width ) . 'px;max-width:100%;height:auto;border:0;">';
		} else {
			$logo = '<span style="font-family:' . esc_attr( $c['font'] ) . ';font-size:17px;line-height:1.3;font-weight:700;letter-spacing:-0.2px;color:' . esc_attr( $c['ink'] ) . ';">' . esc_html( $name ) . '</span>';
		}

		return '<table role="presentation" class="header" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td align="left" style="padding:0;"><a href="' . esc_url( home_url( '/' ) ) . '" style="text-decoration:none;color:' . esc_attr( $c['ink'] ) . ';">' . $logo . '</a></td></tr></table>';
	}

	/**
	 * Footer of every email: a rule, the social links and the footer text of the settings.
	 *
	 * @return string
	 */
	public static function get_footer() {
		$c     = self::instance()->colors();
		$cells = '';

		$links = DigiCommerce()->get_option( 'social_links', array() );
		if ( DigiCommerce()->get_option( 'show_social_links_in_email' ) && ! empty( $links ) && is_array( $links ) ) {
			$icons = '';
			foreach ( $links as $link ) {
				if ( empty( $link['url'] ) || empty( $link['platform'] ) ) {
					continue;
				}
				$platform = sanitize_key( $link['platform'] );
				$icons   .= '<a href="' . esc_url( $link['url'] ) . '" style="display:inline-block;margin:0 12px 0 0;text-decoration:none;"><img src="' . esc_url( DIGICOMMERCE_PLUGIN_URL . 'assets/img/social/' . $platform . '.png' ) . '" width="22" height="22" alt="' . esc_attr( ucfirst( $platform ) ) . '" style="display:block;width:22px;height:22px;border:0;"></a>';
			}
			if ( $icons ) {
				$cells .= '<tr><td class="social-links" style="padding:0 0 16px;">' . $icons . '</td></tr>';
			}
		}

		$text = (string) DigiCommerce()->get_option( 'email_footer_text' );
		$text = '' !== trim( $text ) ? $text : '{site}';
		$text = str_replace(
			array( '{year}', '{site}' ),
			array( wp_date( 'Y' ), esc_html( get_bloginfo( 'name' ) ) ),
			wp_kses_post( $text )
		);
		// Line breaks typed in the setting stay, unless the text already has its own paragraphs.
		if ( false === stripos( $text, '<p' ) ) {
			$text = nl2br( $text );
		}
		$cells .= '<tr><td style="font-family:' . esc_attr( $c['font'] ) . ';font-size:13px;line-height:1.6;color:' . esc_attr( $c['muted'] ) . ';">' . $text . '</td></tr>';

		return '<table role="presentation" class="footer" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-top:1px solid ' . esc_attr( $c['line'] ) . ';"><tr><td style="padding:24px 0 0;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">' . $cells . '</table></td></tr></table>';
	}

	/**
	 * Opens the page of an email: the hidden preview line, the 600px sheet and the header.
	 *
	 * @param string $preheader Line shown after the subject in the inbox.
	 * @return string
	 */
	public function start( $preheader = '' ) {
		$c    = $this->colors();
		$html = '';
		if ( '' !== $preheader ) {
			$html .= '<div style="display:none;max-height:0;overflow:hidden;opacity:0;font-size:1px;line-height:1px;color:#ffffff;">' . esc_html( $preheader ) . '</div>';
		}
		$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#ffffff" style="width:100%;background-color:#ffffff;">';
		$html .= '<tr><td align="center" class="dc-email-pad" style="padding:44px 40px;">';
		$html .= '<table role="presentation" class="dc-email" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;">';
		$html .= '<tr><td style="padding:0 0 36px;">' . self::get_header() . '</td></tr>';
		$html .= '<tr><td align="left" style="font-family:' . esc_attr( $c['font'] ) . ';font-size:16px;line-height:1.55;color:' . esc_attr( $c['text'] ) . ';">';
		return $html;
	}

	/**
	 * Closes the page of an email with the footer.
	 *
	 * @return string
	 */
	public function end() {
		return '</td></tr><tr><td style="padding:48px 0 0;">' . self::get_footer() . '</td></tr></table></td></tr></table>';
	}

	/**
	 * Title of the email and the sentence under it.
	 *
	 * @param string $heading Title.
	 * @param string $intro   Plain text under the title.
	 * @return string
	 */
	public function title( $heading, $intro = '' ) {
		$c    = $this->colors();
		$html = '<h1 class="dc-email-h1" style="margin:0;font-family:' . esc_attr( $c['font'] ) . ';font-size:30px;line-height:1.2;font-weight:700;letter-spacing:-0.5px;color:' . esc_attr( $c['ink'] ) . ';">' . esc_html( $heading ) . '</h1>';
		if ( '' !== $intro ) {
			$html .= '<p style="margin:12px 0 0;font-size:16px;line-height:1.55;color:' . esc_attr( $c['muted'] ) . ';">' . esc_html( $intro ) . '</p>';
		}
		return $html;
	}

	/**
	 * Heading of a section, with the space above it.
	 *
	 * @param string $text Heading.
	 * @return string
	 */
	public function heading( $text ) {
		$c = $this->colors();
		return $this->spacer( 36 ) . '<h2 style="margin:0 0 14px;font-family:' . esc_attr( $c['font'] ) . ';font-size:19px;line-height:1.3;font-weight:700;letter-spacing:-0.2px;color:' . esc_attr( $c['ink'] ) . ';">' . esc_html( $text ) . '</h2>';
	}

	/**
	 * Small heading inside a section.
	 *
	 * @param string $text Heading.
	 * @return string
	 */
	public function subheading( $text ) {
		$c = $this->colors();
		return '<h3 style="margin:16px 0 4px;font-family:' . esc_attr( $c['font'] ) . ';font-size:15px;line-height:1.4;font-weight:700;color:' . esc_attr( $c['ink'] ) . ';">' . esc_html( $text ) . '</h3>';
	}

	/**
	 * Paragraph of plain text.
	 *
	 * @param string $text Text, escaped here.
	 * @param bool   $first Whether it is the first block of the email (no space above).
	 * @return string
	 */
	public function paragraph( $text, $first = false ) {
		$c = $this->colors();
		return '<p style="margin:' . ( $first ? '0' : '16px' ) . ' 0 0;font-size:16px;line-height:1.55;color:' . esc_attr( $c['text'] ) . ';">' . esc_html( $text ) . '</p>';
	}

	/**
	 * Text written by the owner in the settings (HTML allowed in posts), in the body style.
	 *
	 * @param string $html Text of the setting.
	 * @return string
	 */
	public function content( $html ) {
		$c    = $this->colors();
		$html = wp_kses_post( (string) $html );
		if ( '' === trim( $html ) ) {
			return '';
		}
		// A setting typed without paragraphs keeps its line breaks.
		if ( false === stripos( $html, '<p' ) ) {
			$html = '<p>' . nl2br( $html ) . '</p>';
		}
		$html = str_replace( '<p>', '<p style="margin:16px 0 0;font-size:16px;line-height:1.55;color:' . esc_attr( $c['text'] ) . ';">', $html );
		return '<div class="dc-email-content">' . $html . '</div>';
	}

	/**
	 * Note in small grey type.
	 *
	 * @param string $text Text, escaped here.
	 * @return string
	 */
	public function note( $text ) {
		$c = $this->colors();
		return '<p style="margin:12px 0 0;font-size:14px;line-height:1.5;color:' . esc_attr( $c['muted'] ) . ';">' . esc_html( $text ) . '</p>';
	}

	/**
	 * Text link in ink.
	 *
	 * @param string $url   Address.
	 * @param string $label Words of the link.
	 * @return string
	 */
	public function link( $url, $label ) {
		$c = $this->colors();
		return '<a href="' . esc_url( $url ) . '" style="color:' . esc_attr( $c['ink'] ) . ';text-decoration:underline;">' . esc_html( $label ) . '</a>';
	}

	/**
	 * Button: the accent for the one action of the email, an outline for the others.
	 *
	 * @param string $url       Address.
	 * @param string $label     Words of the button.
	 * @param bool   $secondary Outline style.
	 * @return string
	 */
	public function button( $url, $label, $secondary = false ) {
		if ( empty( $url ) ) {
			return '';
		}
		$c = $this->colors();
		if ( $secondary ) {
			$cell = 'bgcolor="#ffffff" style="padding:12px 18px;background-color:#ffffff;border:1px solid ' . esc_attr( $c['line_strong'] ) . ';border-radius:4px;"';
			$link = 'font-size:15px;font-weight:600;color:' . esc_attr( $c['ink'] ) . ';';
		} else {
			$cell = 'bgcolor="' . esc_attr( $c['accent'] ) . '" style="padding:13px 24px;background-color:' . esc_attr( $c['accent'] ) . ';border-radius:4px;"';
			$link = 'font-size:16px;font-weight:600;color:' . esc_attr( $c['on_accent'] ) . ';';
		}
		return '<table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td align="center" ' . $cell . '><a href="' . esc_url( $url ) . '" style="display:inline-block;font-family:' . esc_attr( $c['font'] ) . ';line-height:1.3;text-decoration:none;' . $link . '">' . esc_html( $label ) . '</a></td></tr></table>';
	}

	/**
	 * Vertical space that holds in every mail client.
	 *
	 * @param int $height Height in pixels.
	 * @return string
	 */
	public function spacer( $height ) {
		$height = (int) $height;
		return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td height="' . $height . '" style="height:' . $height . 'px;line-height:' . $height . 'px;font-size:1px;">&nbsp;</td></tr></table>';
	}

	/**
	 * Ruled lines, one per item: the name and its details on the left, the amount or a button on the right.
	 *
	 * @param array $items Each: name, url, meta (text or list of texts), thumb (image URL), amount (text),
	 *                     button (array of URL and label), below (HTML on the full width under the line).
	 * @return string
	 */
	public function lines( $items ) {
		$c    = $this->colors();
		$rows = '';
		$i    = 0;
		foreach ( $items as $item ) {
			$top  = 0 === $i ? 'padding-top:0;' : 'padding-top:14px;border-top:1px solid ' . esc_attr( $c['line'] ) . ';';
			$name = esc_html( $item['name'] ?? '' );
			if ( ! empty( $item['url'] ) ) {
				$name = '<a href="' . esc_url( $item['url'] ) . '" style="color:' . esc_attr( $c['ink'] ) . ';text-decoration:none;">' . $name . '</a>';
			}
			$meta = $item['meta'] ?? '';
			$meta = is_array( $meta ) ? implode( ', ', array_filter( array_map( 'strval', $meta ) ) ) : (string) $meta;

			$left = '<p style="margin:0;font-size:16px;line-height:1.4;font-weight:600;color:' . esc_attr( $c['ink'] ) . ';">' . $name . '</p>';
			if ( '' !== $meta ) {
				$left .= '<p style="margin:2px 0 0;font-size:14px;line-height:1.45;color:' . esc_attr( $c['muted'] ) . ';">' . esc_html( $meta ) . '</p>';
			}
			if ( ! empty( $item['thumb'] ) ) {
				$image = '<img src="' . esc_url( $item['thumb'] ) . '" width="48" height="48" alt="" style="display:block;width:48px;height:48px;border:1px solid ' . esc_attr( $c['line'] ) . ';border-radius:4px;">';
				$left  = '<table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td valign="middle" width="48" style="width:48px;padding:0 14px 0 0;">' . $image . '</td><td valign="middle">' . $left . '</td></tr></table>';
			}

			$below = $item['below'] ?? '';
			$pad   = '' !== $below ? 'padding-bottom:0;' : 'padding-bottom:14px;';
			$rows .= '<tr><td valign="top" class="dc-email-wrap" style="' . $top . $pad . '">' . $left . '</td>';
			if ( ! empty( $item['button'] ) ) {
				$rows .= '<td valign="top" align="right" style="' . $top . $pad . 'padding-left:16px;">' . $this->button( $item['button'][0], $item['button'][1], true ) . '</td></tr>';
			} else {
				$amount = isset( $item['amount'] ) ? esc_html( $item['amount'] ) : '';
				// Beside a picture the amount sits on the middle line, as the name does.
				$rows .= '<td valign="' . ( ! empty( $item['thumb'] ) ? 'middle' : 'top' ) . '" align="right" class="dc-email-amount" style="' . $top . $pad . 'padding-left:16px;font-size:16px;line-height:1.4;font-weight:600;white-space:nowrap;color:' . esc_attr( $c['ink'] ) . ';">' . $amount . '</td></tr>';
			}
			if ( '' !== $below ) {
				$rows .= '<tr><td colspan="2" style="padding:0 0 14px;">' . $below . '</td></tr>';
			}
			++$i;
		}
		return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">' . $rows . '</table>';
	}

	/**
	 * Download instructions of a product, under its download links.
	 *
	 * @param int $product_id Product ID.
	 * @return string
	 */
	public function instructions( $product_id ) {
		$text = trim( (string) get_post_meta( (int) $product_id, 'digi_instructions', true ) );
		if ( '' === $text ) {
			return '';
		}
		return $this->subheading( __( 'Instructions', 'digicommerce' ) ) . $this->multiline( $text );
	}

	/**
	 * Plain text typed by a person, with its line breaks kept.
	 *
	 * @param string $text Text, escaped here.
	 * @return string
	 */
	public function multiline( $text ) {
		$c = $this->colors();
		return '<p style="margin:0;font-size:15px;line-height:1.6;color:' . esc_attr( $c['text'] ) . ';">' . nl2br( esc_html( trim( (string) $text ) ) ) . '</p>';
	}

	/**
	 * Totals under the lines, the last one in large type.
	 *
	 * @param array  $rows         Pairs of label and amount above the total.
	 * @param string $total_label  Label of the total.
	 * @param string $total_amount Amount of the total, formatted.
	 * @return string
	 */
	public function totals( $rows, $total_label, $total_amount ) {
		$c    = $this->colors();
		$html = '';
		$i    = 0;
		foreach ( $rows as $row ) {
			$pad   = 0 === $i ? '18px' : '8px';
			$html .= '<tr><td style="padding:' . $pad . ' 0 0;font-size:16px;line-height:1.45;color:' . esc_attr( $c['text'] ) . ';">' . esc_html( $row[0] ) . '</td>';
			$html .= '<td align="right" class="dc-email-amount" style="padding:' . $pad . ' 0 0 16px;font-size:16px;line-height:1.45;white-space:nowrap;color:' . esc_attr( $c['ink'] ) . ';">' . esc_html( $row[1] ) . '</td></tr>';
			++$i;
		}
		if ( $rows ) {
			$html .= '<tr><td colspan="2" height="16" style="height:16px;line-height:16px;font-size:1px;">&nbsp;</td></tr>';
			$rule  = 'border-top:1px solid ' . esc_attr( $c['line_strong'] ) . ';';
			$pad   = '14px';
		} else {
			$rule = '';
			$pad  = '18px';
		}
		$html .= '<tr><td valign="bottom" style="' . $rule . 'padding:' . $pad . ' 0 5px;font-size:18px;line-height:1.3;font-weight:700;color:' . esc_attr( $c['ink'] ) . ';">' . esc_html( $total_label ) . '</td>';
		$html .= '<td valign="bottom" align="right" class="dc-email-total" style="' . $rule . 'padding:' . $pad . ' 0 0 16px;font-size:32px;line-height:1.1;font-weight:700;letter-spacing:-0.6px;white-space:nowrap;color:' . esc_attr( $c['ink'] ) . ';">' . esc_html( $total_amount ) . '</td></tr>';

		return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-top:1px solid ' . esc_attr( $c['line_strong'] ) . ';">' . $html . '</table>';
	}

	/**
	 * The receipt: an ink rule, the title and status, then the lines and the totals.
	 *
	 * @param string $title  Title, like the order number.
	 * @param string $status Status word on the right.
	 * @param string $body   Lines and totals, built with lines() and totals().
	 * @return string
	 */
	public function receipt( $title, $status, $body ) {
		$c    = $this->colors();
		$head = '<td style="font-size:17px;line-height:1.3;font-weight:700;color:' . esc_attr( $c['ink'] ) . ';">' . esc_html( $title ) . '</td>';
		if ( '' !== $status ) {
			$head .= '<td align="right" style="padding-left:16px;font-size:16px;line-height:1.3;font-weight:600;white-space:nowrap;color:' . esc_attr( $c['text'] ) . ';">' . esc_html( $status ) . '</td>';
		}
		return $this->spacer( 36 ) . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-top:2px solid ' . esc_attr( $c['ink'] ) . ';"><tr><td style="padding:20px 0 0;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>' . $head . '</tr></table>' . $this->spacer( 18 ) . $body . '</td></tr></table>';
	}

	/**
	 * Details as ruled rows: the label on the left, the value on the right.
	 *
	 * @param array $rows Pairs of label and value (plain text).
	 * @return string
	 */
	public function details( $rows ) {
		$c    = $this->colors();
		$html = '';
		$i    = 0;
		foreach ( $rows as $row ) {
			if ( '' === (string) $row[1] ) {
				continue;
			}
			$top   = 0 === $i ? 'padding-top:0;' : 'padding-top:12px;border-top:1px solid ' . esc_attr( $c['line'] ) . ';';
			$value = ! empty( $row[2] ) ? '<a href="' . esc_url( $row[2] ) . '" style="color:' . esc_attr( $c['ink'] ) . ';text-decoration:underline;">' . esc_html( $row[1] ) . '</a>' : esc_html( $row[1] );
			$html .= '<tr><td valign="top" style="' . $top . 'padding-bottom:12px;padding-right:16px;font-size:15px;line-height:1.45;color:' . esc_attr( $c['muted'] ) . ';">' . esc_html( $row[0] ) . '</td>';
			$html .= '<td valign="top" align="right" class="dc-email-wrap" style="' . $top . 'padding-bottom:12px;font-size:15px;line-height:1.45;color:' . esc_attr( $c['ink'] ) . ';">' . $value . '</td></tr>';
			++$i;
		}
		return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">' . $html . '</table>';
	}

	/**
	 * A value to copy, like a license key or a coupon code, in a ruled box.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public function code( $value ) {
		$c = $this->colors();
		return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:8px 0 0;"><tr><td class="dc-email-break" style="padding:12px 14px;border:1px solid ' . esc_attr( $c['line_strong'] ) . ';border-radius:4px;font-family:' . esc_attr( $c['mono'] ) . ';font-size:12px;line-height:1.5;letter-spacing:0.2px;color:' . esc_attr( $c['ink'] ) . ';">' . esc_html( $value ) . '</td></tr></table>';
	}

	/**
	 * An address with its small label above.
	 *
	 * @param string $label Label, like "Billed to".
	 * @param array  $lines Lines of the address.
	 * @return string
	 */
	public function address( $label, $lines ) {
		$c     = $this->colors();
		$lines = array_filter( array_map( 'trim', array_map( 'strval', $lines ) ) );
		if ( ! $lines ) {
			return '';
		}
		return '<p style="margin:0 0 6px;font-size:13px;line-height:1.4;color:' . esc_attr( $c['muted'] ) . ';">' . esc_html( $label ) . '</p><p style="margin:0;font-size:16px;line-height:1.6;color:' . esc_attr( $c['ink'] ) . ';">' . implode( '<br>', array_map( 'esc_html', $lines ) ) . '</p>';
	}

	/**
	 * A price as plain text in the shop's currency format, with the space the setting asks for.
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	public function price( $amount ) {
		$text     = DigiCommerce_Product::instance()->format_price( $amount, '', true );
		$position = DigiCommerce()->get_option( 'currency_position', 'left' );
		$symbol   = DigiCommerce_Product::instance()->get_currency_symbol( DigiCommerce()->get_option( 'currency', 'USD' ) );
		// On the site a CSS gap spaces the symbol; an email needs a real space.
		if ( 'left_space' === $position && 0 === strpos( $text, $symbol ) ) {
			$text = $symbol . "\u{00A0}" . substr( $text, strlen( $symbol ) );
		} elseif ( 'right_space' === $position && substr( $text, -strlen( $symbol ) ) === $symbol ) {
			$text = substr( $text, 0, -strlen( $symbol ) ) . "\u{00A0}" . $symbol;
		}
		return html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Name of an order status for the buyer.
	 *
	 * @param string $status Status key.
	 * @return string
	 */
	public function status_label( $status ) {
		$labels = array(
			'completed'  => __( 'Completed', 'digicommerce' ),
			'processing' => __( 'Processing', 'digicommerce' ),
			'pending'    => __( 'Pending', 'digicommerce' ),
			'cancelled'  => __( 'Cancelled', 'digicommerce' ),
			'refunded'   => __( 'Refunded', 'digicommerce' ),
			'failed'     => __( 'Failed', 'digicommerce' ),
		);
		return $labels[ $status ] ?? ucfirst( (string) $status );
	}

	/**
	 * Receipt of an order: one line per item, the totals and the total in large type.
	 *
	 * @param array  $order       Order from DigiCommerce_Orders::get_order().
	 * @param string $status      Status word on the right of the receipt.
	 * @param string $total_label Label of the total.
	 * @param bool   $admin_links Link each product to its edit screen.
	 * @param bool   $always_vat  Show the VAT line even at zero.
	 * @return string
	 */
	public function order_receipt( $order, $status, $total_label, $admin_links = false, $always_vat = true ) {
		$items = array();
		foreach ( (array) $order['items'] as $item ) {
			$product_id = absint( $item['product_id'] ?? 0 );
			$items[]    = array(
				'name'   => $item['name'] ?? '',
				'url'    => ( $admin_links && $product_id && get_post_status( $product_id ) ) ? add_query_arg(
					array(
						'post'   => $product_id,
						'action' => 'edit',
					),
					admin_url( 'post.php' )
				) : '',
				'meta'   => $item['variation_name'] ?? '',
				'thumb'  => $product_id ? get_the_post_thumbnail_url( $product_id, 'thumbnail' ) : '',
				'amount' => $this->price( $item['price'] ?? 0 ),
			);
		}

		$rows = array( array( __( 'Subtotal', 'digicommerce' ), $this->price( $order['subtotal'] ?? 0 ) ) );
		if ( $always_vat || ! empty( (float) ( $order['vat'] ?? 0 ) ) ) {
			$rows[] = array(
				sprintf(
					/* translators: %s: VAT rate, like 20 */
					__( 'VAT %s%%', 'digicommerce' ),
					rtrim( rtrim( number_format( (float) ( $order['vat_rate'] ?? 0 ) * 100, 3 ), '0' ), '.' )
				),
				$this->price( $order['vat'] ?? 0 ),
			);
		}
		if ( ! empty( $order['discount_code'] ) ) {
			$rows[] = array(
				sprintf(
					/* translators: %s: coupon code */
					__( 'Coupon %s', 'digicommerce' ),
					$order['discount_code']
				),
				"\u{2212}" . $this->price( $order['discount_amount'] ?? 0 ),
			);
		}

		return $this->receipt(
			sprintf(
				/* translators: %s: order number, like #0047 */
				__( 'Order %s', 'digicommerce' ),
				$order['order_number'] ?? ''
			),
			$status,
			$this->lines( $items ) . $this->totals( $rows, $total_label, $this->price( $order['total'] ?? 0 ) )
		);
	}

	/**
	 * Billing address of an order with its "Billed to" label.
	 *
	 * @param array $order       Order from DigiCommerce_Orders::get_order().
	 * @param bool  $with_phone  Add the phone number.
	 * @param bool  $with_seller Add the shop's details beside it.
	 * @return string
	 */
	public function order_billing( $order, $with_phone = false, $with_seller = true ) {
		$data      = $order['billing_details'] ?? array();
		$countries = DigiCommerce()->get_countries();
		$country   = $data['country'] ?? '';
		$city_line = '';
		if ( ! empty( $data['city'] ) && ! empty( $data['postcode'] ) ) {
			$city_line = DigiCommerce_Orders::instance()->format_city_postal( $data['city'], $data['postcode'], $country, $countries );
		} elseif ( ! empty( $data['city'] ) ) {
			$city_line = $data['city'];
		}

		$lines = array(
			trim( ( $data['first_name'] ?? '' ) . ' ' . ( $data['last_name'] ?? '' ) ),
			$data['company'] ?? '',
			$data['address'] ?? '',
			$city_line,
			$data['state'] ?? '',
			isset( $countries[ $country ]['name'] ) ? $countries[ $country ]['name'] : $country,
			! empty( $data['vat_number'] ) ? sprintf(
				/* translators: %s: VAT number */
				__( 'VAT %s', 'digicommerce' ),
				$data['vat_number']
			) : '',
			$with_phone ? ( $data['phone'] ?? '' ) : '',
		);

		$billed = $this->address( __( 'Billed to', 'digicommerce' ), $lines );
		if ( ! $billed || ! $with_seller ) {
			return $billed ? $this->spacer( 36 ) . $billed : '';
		}

		// The shop, as on the invoice: its business details, or its name.
		$o       = DigiCommerce();
		$country = (string) $o->get_option( 'business_country' );
		$city    = (string) $o->get_option( 'business_city' );
		$postal  = (string) $o->get_option( 'business_postal' );
		$vat     = (string) $o->get_option( 'business_vat_number' );
		$name    = (string) $o->get_option( 'business_name' );
		$sold    = $this->address(
			__( 'Sold by', 'digicommerce' ),
			array(
				'' !== $name ? $name : get_bloginfo( 'name' ),
				$o->get_option( 'business_address' ),
				$o->get_option( 'business_address2' ),
				( $city || $postal ) ? DigiCommerce_Orders::instance()->format_city_postal( $city, $postal, $country, $countries ) : '',
				isset( $countries[ $country ]['name'] ) ? $countries[ $country ]['name'] : $country,
				/* translators: %s: VAT number */
				'' !== $vat ? sprintf( __( 'VAT %s', 'digicommerce' ), $vat ) : '',
			)
		);

		return $this->spacer( 36 ) . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td valign="top" width="50%" class="dc-email-stack dc-email-wrap" style="width:50%;padding:0 16px 0 0;">' . $billed . '</td><td valign="top" width="50%" class="dc-email-stack dc-email-wrap" style="width:50%;padding:0;">' . $sold . '</td></tr></table>';
	}

	/**
	 * Styles in the head of every email: resets, the phone layout and the classes of older templates.
	 *
	 * @return string CSS.
	 */
	public function get_styles() {
		$c = $this->colors();

		$styles = '
body { margin: 0; padding: 0; background-color: #ffffff; -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
table { border-collapse: collapse; }
img { border: 0; outline: none; text-decoration: none; }
a { color: ' . $c['ink'] . '; }
.dc-email-amount, .dc-email-total { font-variant-numeric: tabular-nums; }
.dc-email-break { word-break: break-all; }
.dc-email-wrap { overflow-wrap: anywhere; word-break: break-word; }
.dc-email-content a { color: ' . $c['ink'] . '; }
.container { max-width: 600px; margin: 0 auto; padding: 40px 24px; background-color: #ffffff; font-family: ' . $c['font'] . '; font-size: 16px; line-height: 1.55; color: ' . $c['text'] . '; }
.content { padding: 36px 0; }
.container h1, .container h2, .container h3, .container h4 { margin: 0 0 14px; color: ' . $c['ink'] . '; }
.container h2 { font-size: 28px; line-height: 1.2; }
.container h3 { margin-top: 32px; font-size: 19px; }
.container p { margin: 0 0 16px; }
.button { display: inline-block; padding: 14px 26px; background-color: ' . $c['accent'] . '; color: ' . $c['on_accent'] . ' !important; font-weight: 700; text-decoration: none; border-radius: 4px; }
.button-container { margin: 32px 0; }
.order-items { width: 100%; margin: 24px 0; border-top: 2px solid ' . $c['ink'] . '; }
.order-items th { padding: 14px 0; text-align: left; color: ' . $c['ink'] . '; }
.order-items td { padding: 14px 0; border-top: 1px solid ' . $c['line'] . '; }
.order-total { text-align: right; border-top: 1px solid ' . $c['line_strong'] . '; padding-top: 16px; }
.footer { color: ' . $c['muted'] . '; font-size: 13px; }
.license-key { font-family: ' . $c['mono'] . '; word-break: break-all; }
@media only screen and (max-width: 480px) {
	.dc-email-pad { padding: 28px 16px !important; }
	.dc-email-h1 { font-size: 26px !important; }
	.dc-email-stack { display: block !important; width: 100% !important; padding: 0 0 24px !important; }
	.dc-email-total { font-size: 28px !important; }
}';

		return wp_strip_all_tags( $styles );
	}

	/**
	 * A short email to the shop owner: a title, the text and one button, as a whole HTML document.
	 *
	 * @param string $heading Title.
	 * @param string $text    Plain text, line breaks kept.
	 * @param string $url     Address of the button.
	 * @param string $label   Words of the button.
	 * @return string
	 */
	public function alert( $heading, $text, $url = '', $label = '' ) {
		$html  = '<!DOCTYPE html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="UTF-8">';
		$html .= '<meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="color-scheme" content="light">';
		$html .= '<title>' . esc_html( $heading ) . '</title><style type="text/css">' . $this->get_styles() . '</style></head>';
		$html .= '<body style="margin:0;padding:0;background-color:#ffffff;">';
		$html .= $this->start( $text ) . $this->title( $heading ) . $this->spacer( 16 ) . $this->multiline( $text );
		if ( $url && $label ) {
			$html .= $this->spacer( 28 ) . $this->button( $url, $label );
		}
		return $html . $this->end() . '</body></html>';
	}
}
DigiCommerce_Emails::instance();
