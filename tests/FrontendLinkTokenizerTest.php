<?php
/**
 * Tests for Frontend::filter() link detection: only real <a> tags are rewritten
 * and the rewrite never changes how the browser splits quotes/attributes.
 *
 * @package mihdan-no-external-links
 */

declare( strict_types=1 );

namespace Mihdan\No_External_Links\Tests;

use Brain\Monkey\Functions;
use Mockery;

final class FrontendLinkTokenizerTest extends FrontendTestCase {

	protected function setUp(): void {
		parent::setUp();

		global $wp_rewrite;
		$wp_rewrite = Mockery::mock();
		$wp_rewrite->shouldReceive( 'using_permalinks' )->andReturn( true );

		Functions\when( 'is_admin' )->justReturn( false );
		Functions\when( 'is_feed' )->justReturn( false );
	}

	private function filter( string $content ): string {
		return $this->make_frontend( [ 'nofollow' => false, 'target_blank' => false ] )->filter( $content );
	}

	public function test_quote_desync_payload_does_not_create_attributes(): void {
		$payload = '<a title="/*x*/alert(document.domain)">Thanks</a>'
			. '<abbr title="href=">,</abbr><code>\'</code> '
			. '<abbr title=" onfocus=eval(this.previousElementSibling.title) autofocus tabindex=1 x=">see</abbr> '
			. '<a href="http://example.com/">example</a>';

		$out = $this->filter( $payload );

		// Everything before the real link is byte-for-byte untouched.
		$prefix = substr( $payload, 0, strpos( $payload, '<a href="http://example.com/">' ) );
		$this->assertStringStartsWith( $prefix, $out );
		$this->assertStringEndsWith( '<a href="https://example.test/goto/http://example.com/">example</a>', $out );
	}

	public function test_anchor_inside_attribute_value_is_not_rewritten(): void {
		$content = '<abbr title="<a href=\'http://e.com\' onmouseover=\'alert(1)\'>">x</abbr>';

		$this->assertSame( $content, $this->filter( $content ) );
	}

	public function test_anchor_in_comment_and_script_is_not_rewritten(): void {
		$content = '<!-- <a href="http://e.com">x</a> --><script>var s = \'<a href="http://e.com">x</a>\';</script>';

		$this->assertSame( $content, $this->filter( $content ) );
	}

	public function test_unterminated_quote_stops_processing(): void {
		$content = '<abbr title="<a href=\'http://e.com\' onmouseover=\'alert(1)\'>y</a>';

		$this->assertSame( $content, $this->filter( $content ) );
	}

	public function test_vertical_tab_is_not_attribute_separator(): void {
		$out = $this->filter( "<a href=\"http://e.com\" title=x\x0Bonmouseover=alert(1)>y</a>" );

		$this->assertStringNotContainsString( ' onmouseover=', $out );
	}

	public function test_attribute_values_are_reescaped(): void {
		$out = $this->filter( '<a title=\'a"b\' href=\'http://e.com/?"x\'>y</a>' );

		$this->assertStringContainsString( 'title="a&quot;b"', $out );
	}

	public function test_existing_target_and_rel_are_not_duplicated(): void {
		$out = $this->make_frontend()->filter( '<a href="https://ext.com" target="_self" rel="noopener NOFOLLOW">t</a> <a rel="noopener noreferrer" href="https://two.com">u</a>' );

		$this->assertSame(
			'<a href="https://example.test/goto/https://ext.com" target="_blank" rel="noopener NOFOLLOW">t</a> '
			. '<a href="https://example.test/goto/https://two.com" rel="noopener noreferrer nofollow" target="_blank">u</a>',
			$out
		);
	}

	public function test_oembed_links_are_not_masked(): void {
		$frontend = $this->make_frontend();
		$embed    = '<blockquote class="twitter-tweet"><p>Hi <a href="https://t.co/x">t.co/x</a></p>&mdash; <a href="https://twitter.com/u/status/1">Jan 1</a></blockquote>';
		$marked   = $frontend->mark_embed_links( $embed );

		$this->assertStringContainsString( '<a data-nel-skip href="https://twitter.com/u/status/1">', $marked );
		$this->assertSame( $marked . ' <a href="https://example.test/goto/https://ext.com">x</a>', $this->filter( $marked . ' <a href="https://ext.com">x</a>' ) );
	}

	public function test_core_ugc_rel_in_comments_is_preserved(): void {
		$out = $this->make_frontend()->filter( '<a href="https://ext.com" rel="nofollow ugc">t</a>' );

		$this->assertSame( '<a href="https://example.test/goto/https://ext.com" rel="nofollow ugc noopener" target="_blank">t</a>', $out );
	}

	public function test_regular_links_still_masked_with_attributes(): void {
		$out = $this->filter( 'a <a class="c" href="https://ext.com" data-x=\'1\'>t</a> b <a href=https://two.com>u</a>' );

		$this->assertSame( 'a <a href="https://example.test/goto/https://ext.com" class="c" data-x="1">t</a> b <a href="https://example.test/goto/https://two.com">u</a>', $out );
	}
}
