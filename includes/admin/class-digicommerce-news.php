<?php
/**
 * The latest articles of digihold.me, in the "WordPress Events and News" box of the dashboard.
 *
 * The same class in every free Digi plugin, written by docs/tools/news/sync.sh of the DigiHold repository.
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Only the newest copy of a site prints, so the box gets 3 links whether one Digi plugin is active or all of them.
 */
final class DigiCommerce_News {

	private const VERSION = '1.0.1';

	private const SITE = 'https://digihold.me/';

	private const FEED = self::SITE . 'feed/';

	/**
	 * Name of the request that reads the feed, and of the site transient the Digi plugins share: posts, the last list that
	 * could be read, and next, the time of the next try.
	 */
	private const NAME = 'digihold_news';

	/**
	 * Hooks.
	 */
	public static function register(): void {
		add_filter( 'digihold_news_copies', array( self::class, 'copy' ) );
		add_action( 'wp_dashboard_setup', array( self::class, 'add' ), 99 );
		add_action( 'wp_ajax_' . self::NAME, array( self::class, 'answer' ) );
	}

	/**
	 * Names this copy to the others.
	 *
	 * @param array<string, string> $copies Class of each copy, by version.
	 * @return array<string, string>
	 */
	public static function copy( $copies ): array {
		$copies                  = (array) $copies;
		$copies[ self::VERSION ] = self::class;
		return $copies;
	}

	/**
	 * Whether this copy is the newest one of the site.
	 */
	private static function newest(): bool {
		/**
		 * Copies of this class on the site. An empty array turns the links off.
		 *
		 * @param array<string, string> $copies Class of each copy, by version.
		 */
		$copies = (array) apply_filters( 'digihold_news_copies', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared by the Digi plugins.
		uksort( $copies, static fn( $a, $b ): int => version_compare( (string) $a, (string) $b ) );
		return self::class === end( $copies );
	}

	/**
	 * Adds the links to the box, unless a newer copy does it, or the box was removed or hidden.
	 */
	public static function add(): void {
		global $wp_meta_boxes;
		$screen = get_current_screen();
		if ( ! $screen || ! self::newest() || in_array( 'dashboard_primary', get_hidden_meta_boxes( $screen ), true ) ) {
			return;
		}
		foreach ( $wp_meta_boxes['dashboard'] ?? array() as $context => $priorities ) {
			foreach ( $priorities as $priority => $boxes ) {
				$show = $boxes['dashboard_primary']['callback'] ?? null;
				if ( ! is_callable( $show ) ) {
					continue;
				}
				$wp_meta_boxes['dashboard'][ $context ][ $priority ]['dashboard_primary']['callback'] = static function ( ...$args ) use ( $show ): void { // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The box has no hook of its own.
					ob_start();
					$show( ...$args );
					$box = (string) ob_get_clean();
					// Above the news of WordPress, or at the top of the box if its markup ever changes.
					echo substr_replace( $box, self::news(), (int) strpos( $box, '<div class="wordpress-news' ), 0 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The box of WordPress, and links escaped below.
				};
			}
		}
	}

	/**
	 * The last list read. The page never waits for the feed: when a new list is due, the browser asks for it afterwards.
	 */
	private static function news(): string {
		$news = self::stored();
		$html = '<div id="digihold-news">' . self::links( $news['posts'] ) . '</div>';
		if ( time() < $news['next'] ) {
			return $html;
		}
		$url = admin_url( 'admin-ajax.php?action=' . self::NAME . '&_ajax_nonce=' . wp_create_nonce( self::NAME ) );
		return $html . wp_get_inline_script_tag(
			'window.addEventListener( "load", function () { fetch( ' . wp_json_encode( $url ) . ' ).then( function ( answer ) { return answer.ok ? answer.text() : ""; } ).then( function ( links ) { if ( links ) { document.getElementById( "digihold-news" ).innerHTML = links; } } ).catch( function () {} ); } );'
		);
	}

	/**
	 * Answers the browser with the new list.
	 */
	public static function answer(): void {
		if ( ! self::newest() ) {
			return;
		}
		check_ajax_referer( self::NAME );
		$news = self::stored();
		if ( time() >= $news['next'] ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
			// The lock of the updates of WordPress: calls sent at the same second read the feed once.
			if ( \WP_Upgrader::create_lock( self::NAME, MINUTE_IN_SECONDS ) ) {
				$news = self::read( $news['posts'] );
				\WP_Upgrader::release_lock( self::NAME );
			}
		}
		echo self::links( $news['posts'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in links().
		wp_die();
	}

	/**
	 * The links, in the markup of the news of WordPress.
	 *
	 * @param array<int, array{title: string, link: string}> $posts Articles.
	 */
	private static function links( array $posts ): string {
		$links = '';
		foreach ( $posts as $post ) {
			$url    = add_query_arg(
				array(
					'utm_source'   => 'wp-dashboard',
					'utm_medium'   => 'news',
					'utm_campaign' => 'digicommerce',
				),
				$post['link']
			);
			$links .= '<li><a class="rsswidget" target="_blank" rel="noopener noreferrer" href="' . esc_url( $url ) . '">' . esc_html( $post['title'] ) . '</a></li>';
		}
		return '' === $links ? '' : '<div class="rss-widget"><ul>' . $links . '</ul></div>';
	}

	/**
	 * What the site knows of the feed.
	 *
	 * @return array{posts: array<int, array{title: string, link: string}>, next: int}
	 */
	private static function stored(): array {
		$news = get_site_transient( self::NAME );
		$news = is_array( $news ) ? $news : array();
		return array(
			'posts' => (array) ( $news['posts'] ?? array() ),
			'next'  => (int) ( $news['next'] ?? 0 ),
		);
	}

	/**
	 * Reads the 3 latest articles, twice a day at most. When the feed can't be read, the last list stays and the next try
	 * waits an hour. The feed is never trusted: its size and its titles are cut, and a link only leads to digihold.me.
	 *
	 * @param array<int, array{title: string, link: string}> $last Last list.
	 * @return array{posts: array<int, array{title: string, link: string}>, next: int}
	 */
	private static function read( array $last ): array {
		$news = array(
			'posts' => $last,
			'next'  => time() + HOUR_IN_SECONDS,
		);
		// Written before the request, so one that dies on the way isn't sent again at the next visit.
		set_site_transient( self::NAME, $news, WEEK_IN_SECONDS );
		$options = static function ( $feed ): void {
			$feed->enable_cache( false );
			$feed->set_timeout( 3 );
			// The default user agent of WordPress holds the address of the site.
			$feed->set_useragent( 'DigiHold News/' . self::VERSION );
		};
		$limit   = static function ( $args, $url ) {
			return self::FEED === $url ? array( 'limit_response_size' => 256 * KB_IN_BYTES ) + $args : $args;
		};
		add_action( 'wp_feed_options', $options );
		add_filter( 'http_request_args', $limit, 10, 2 );
		$feed = fetch_feed( self::FEED );
		remove_action( 'wp_feed_options', $options );
		remove_filter( 'http_request_args', $limit );
		$posts = array();
		foreach ( is_wp_error( $feed ) ? array() : $feed->get_items( 0, 3 ) as $item ) {
			$title = trim( html_entity_decode( wp_html_excerpt( (string) $item->get_title(), 150 ), ENT_QUOTES, 'UTF-8' ) );
			$link  = (string) $item->get_permalink();
			if ( '' !== $title && 0 === strpos( $link, self::SITE ) ) {
				$posts[] = array(
					'title' => $title,
					'link'  => $link,
				);
			}
		}
		if ( $posts ) {
			$news = array(
				'posts' => $posts,
				'next'  => time() + 12 * HOUR_IN_SECONDS,
			);
			set_site_transient( self::NAME, $news, WEEK_IN_SECONDS );
		}
		return $news;
	}
}
