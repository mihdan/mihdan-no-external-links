<?php
/**
 * Tests for the public API: mnel_mask filter, mnel_link action and shortcode.
 *
 * @package mihdan-no-external-links
 */

declare( strict_types=1 );

namespace Mihdan\No_External_Links\Tests;

use Brain\Monkey\Functions;
use Mockery;

final class FrontendPublicApiTest extends FrontendTestCase {

	protected function setUp(): void {
		parent::setUp();

		global $wp_rewrite;
		$wp_rewrite = Mockery::mock();
		$wp_rewrite->shouldReceive( 'using_permalinks' )->andReturn( true );

		Functions\when( 'is_admin' )->justReturn( false );
		Functions\when( 'is_feed' )->justReturn( false );
		Functions\when( 'is_user_logged_in' )->justReturn( true );
		Functions\when( 'wp_kses_post' )->returnArg( 1 );
		Functions\when( 'shortcode_atts' )->alias(
			static fn( $pairs, $atts ) => array_merge( $pairs, array_intersect_key( (array) $atts, $pairs ) )
		);
	}

	private function frontend( array $options = [] ) {
		return $this->make_frontend( array_merge( [ 'nofollow' => false, 'target_blank' => false ], $options ) );
	}

	public function test_action_prints_masked_link_with_escaped_text(): void {
		ob_start();
		$this->frontend()->the_link( 'https://ext.com', '<b>Go</b>' );

		$this->assertSame( '<a href="https://example.test/goto/https://ext.com">&lt;b&gt;Go&lt;/b&gt;</a>', ob_get_clean() );
	}

	public function test_shortcode_uses_url_as_text_by_default(): void {
		$this->assertSame(
			'<a href="https://example.test/goto/https://ext.com">https://ext.com</a>',
			$this->frontend()->link_shortcode( [ 'url' => 'https://ext.com' ] )
		);
	}

	public function test_empty_url_returns_nothing(): void {
		Functions\when( 'esc_url' )->justReturn( '' );

		$this->assertSame( '', $this->frontend()->link_shortcode( [ 'url' => 'javascript:alert(1)' ], 'x' ) );
	}

	public function test_mask_filter_respects_skip_auth(): void {
		$html = '<a href="https://ext.com">x</a>';

		$this->assertSame( $html, $this->frontend( [ 'skip_auth' => true ] )->mask_html( $html ) );
		$this->assertStringContainsString( '/goto/https://ext.com', $this->frontend()->mask_html( $html ) );
	}
}
