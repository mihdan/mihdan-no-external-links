<?php
/**
 * Tests for Frontend private helpers: textarea_to_array, get_domain_from_url.
 *
 * @package mihdan-no-external-links
 */

declare( strict_types=1 );

namespace Mihdan\No_External_Links\Tests;

use Brain\Monkey\Functions;

final class FrontendHelpersTest extends FrontendTestCase {

	public function test_textarea_to_array_splits_and_trims(): void {
		$frontend = $this->make_frontend();

		$result = $this->call_private(
			$frontend,
			'textarea_to_array',
			[ "  a.com \n b.com \n\tc.com " ]
		);

		$this->assertSame( [ 'a.com', 'b.com', 'c.com' ], $result );
	}

	public function test_encode_header_url_percent_encodes_non_ascii(): void {
		$this->assertSame(
			'https://www.google.com/search?q=test%E2%80%99test%20x',
			$this->call_private( $this->make_frontend(), 'encode_header_url', [ 'https://www.google.com/search?q=test’test x' ] )
		);
	}

	public function test_referrer_warning_url_falls_back_to_home(): void {
		Functions\when( 'get_home_url' )->justReturn( 'https://example.test' );
		Functions\when( 'wp_parse_url' )->alias(
			static fn( $url, $component = -1 ) => parse_url( (string) $url, $component )
		);
		Functions\when( 'esc_url_raw' )->returnArg( 1 );

		$this->assertSame( 'https://example.test', $this->call_private( $this->make_frontend(), 'get_referrer_warning_url' ) );
		$this->assertSame( 'https://example.test', $this->call_private( $this->make_frontend( [ 'referrer_warning_url' => 'javascript:alert(1)' ] ), 'get_referrer_warning_url' ) );
		$this->assertSame( 'https://main.example', $this->call_private( $this->make_frontend( [ 'referrer_warning_url' => 'https://main.example' ] ), 'get_referrer_warning_url' ) );
	}

	/**
	 * @dataProvider utm_provider
	 */
	public function test_add_utm_params( string $utm, string $url, string $expected ): void {
		Functions\when( 'wp_parse_url' )->alias(
			static fn( $url, $component = -1 ) => parse_url( (string) $url, $component )
		);

		$frontend = $this->make_frontend( [ 'utm_params' => $utm ] );

		$this->assertSame( $expected, $this->call_private( $frontend, 'add_utm_params', [ $url ] ) );
	}

	public function utm_provider(): array {
		$utm = 'utm_source=my site&utm_medium=referral';

		return [
			'disabled'          => [ '', 'https://ext.com/a?x=1', 'https://ext.com/a?x=1' ],
			'no query'          => [ $utm, 'https://ext.com/a', 'https://ext.com/a?utm_source=my%20site&utm_medium=referral' ],
			'existing query'    => [ $utm, 'https://ext.com/a?x=1#top', 'https://ext.com/a?x=1&utm_source=my%20site&utm_medium=referral#top' ],
			'keeps link utm'    => [ $utm, 'https://ext.com/?utm_source=own', 'https://ext.com/?utm_source=own&utm_medium=referral' ],		];
	}

	/**
	 * @dataProvider robots_provider
	 */
	public function test_robots_txt_disallows_masked_links( bool $permalinks, string $home, string $input, string $expected ): void {
		global $wp_rewrite;
		$wp_rewrite = \Mockery::mock();
		$wp_rewrite->shouldReceive( 'using_permalinks' )->andReturn( $permalinks );

		Functions\when( 'home_url' )->justReturn( $home );
		Functions\when( 'wp_parse_url' )->alias(
			static fn( $url, $component = -1 ) => parse_url( (string) $url, $component )
		);

		$this->assertSame( $expected, $this->make_frontend()->robots_txt( $input ) );
	}

	public function robots_provider(): array {
		$wp = "User-agent: *\nDisallow: /wp-admin/\n\nSitemap: https://e.test/wp-sitemap.xml\n";

		return [
			'permalinks'    => [ true, 'https://e.test', $wp, "User-agent: *\nDisallow: /goto/\nDisallow: /wp-admin/\n\nSitemap: https://e.test/wp-sitemap.xml\n" ],
			'subdirectory'  => [ true, 'https://e.test/blog/', $wp, "User-agent: *\nDisallow: /blog/goto/\nDisallow: /wp-admin/\n\nSitemap: https://e.test/wp-sitemap.xml\n" ],
			'query'         => [ false, 'https://e.test', $wp, "User-agent: *\nDisallow: /*?goto=\nDisallow: /wp-admin/\n\nSitemap: https://e.test/wp-sitemap.xml\n" ],
			'no star group' => [ true, 'https://e.test', "User-agent: Yandex\nDisallow:\n", "User-agent: Yandex\nDisallow:\n\nUser-agent: *\nDisallow: /goto/\n" ],
		];
	}

	public function test_textarea_to_array_empty_string(): void {
		$frontend = $this->make_frontend();

		$this->assertSame( [], $this->call_private( $frontend, 'textarea_to_array', [ '' ] ) );
		$this->assertSame( [], $this->call_private( $frontend, 'textarea_to_array', [ " \r\n \n" ] ) );
	}

	public function test_get_domain_from_url_returns_host(): void {
		Functions\when( 'wp_parse_url' )->alias(
			static fn( $url, $component = -1 ) => parse_url( (string) $url, $component )
		);

		$frontend = $this->make_frontend();

		$this->assertSame(
			'sub.example.com',
			$this->call_private( $frontend, 'get_domain_from_url', [ 'https://sub.example.com/path?q=1' ] )
		);
	}

	public function test_get_domain_from_url_without_host(): void {
		Functions\when( 'wp_parse_url' )->alias(
			static fn( $url, $component = -1 ) => parse_url( (string) $url, $component )
		);

		$frontend = $this->make_frontend();

		$this->assertSame( '', $this->call_private( $frontend, 'get_domain_from_url', [ 'not-a-url' ] ) );
	}
}
