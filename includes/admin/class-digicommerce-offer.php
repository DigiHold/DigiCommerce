<?php
/**
 * The one email offer of all the free Digi plugins of a site.
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * An answer in one Digi plugin closes the offer in all of them, for good. One plugin shows it at a time, from 3 days after
 * an administrator first opened a Digi screen, and none of them once a Pro plugin of DigiHold is active.
 */
final class DigiCommerce_Offer {

	/**
	 * Option the Digi plugins share: since, the first visit of a screen; who and until, the plugin that shows the card and
	 * the end of its turn; done, an address given or a "No thanks".
	 */
	const OPTION = 'digihold_email_offer';

	const PLUGIN = 'digicommerce';

	/**
	 * Whether the card shows to the current user. Called on every visit of its screen, since the first one starts the wait.
	 *
	 * @param callable $success Tells whether the plugin has done its job once, asked only when the card could show.
	 * @return bool
	 */
	public static function shows( callable $success ): bool {
		$offer = self::read();
		$now   = time();
		if ( null === $offer ) {
			return false;
		}
		if ( empty( $offer['since'] ) ) {
			update_site_option( self::OPTION, array( 'since' => $now ) );
			return false;
		}
		$mine = self::PLUGIN === ( $offer['who'] ?? '' );
		$free = $now >= ( $offer['until'] ?? 0 );
		if ( $now < $offer['since'] + 3 * DAY_IN_SECONDS || ( ! $mine && ( ! $free || ! $success() ) ) ) {
			return false;
		}
		// A card left without an answer for a month gives its turn to the next plugin that asks.
		if ( $free ) {
			$offer['who']   = self::PLUGIN;
			$offer['until'] = $now + MONTH_IN_SECONDS;
			update_site_option( self::OPTION, $offer );
		}
		return true;
	}

	/**
	 * Whether the current user may answer: the card of this plugin is the one that shows.
	 *
	 * @return bool
	 */
	public static function waits(): bool {
		$offer = self::read();
		return null !== $offer && self::PLUGIN === ( $offer['who'] ?? '' );
	}

	/**
	 * Closes the offer in every Digi plugin of the site.
	 */
	public static function close(): void {
		update_site_option( self::OPTION, array( 'done' => true ) );
	}

	/**
	 * Forgets the answer when the last Digi plugin is deleted with its data.
	 */
	public static function forget(): void {
		if ( count( (array) glob( WP_PLUGIN_DIR . '/digi*', GLOB_ONLYDIR ) ) < 2 ) {
			delete_site_option( self::OPTION );
		}
	}

	/**
	 * State of the offer, or null when it can't show to the current user.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function read(): ?array {
		$plugins = array_merge( (array) get_option( 'active_plugins', array() ), array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		if ( ! current_user_can( 'manage_options' ) || preg_grep( '#/digi[a-z]+-pro\.php$#', $plugins ) ) {
			return null;
		}
		$offer = get_site_option( self::OPTION, array() );
		return is_array( $offer ) && empty( $offer['done'] ) ? $offer : null;
	}
}
