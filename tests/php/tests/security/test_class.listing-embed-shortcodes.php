<?php
/**
 * Regression tests for text in a listing that must be displayed and never read as a shortcode.
 *
 * The text of an embedded post is written by whoever wrote that post, so that holds wherever the
 * listing is shown and whoever the listing's author is. The text of an untrusted description has
 * to stay text however many times the content around it is processed.
 *
 * @package wp-job-manager/tests
 */

class Tests_Listing_Embed_Shortcodes extends WPJM_BaseTest {

	const EMBED_URL = 'https://twitter.com/user/status/1234567890';

	/**
	 * Times the probe shortcode has run.
	 *
	 * @var int
	 */
	private $probe_runs = 0;

	public function setUp(): void {
		parent::setUp();
		$this->probe_runs = 0;
		add_shortcode(
			'wpjm_probe',
			function () {
				$this->probe_runs++;
				return 'probe output';
			}
		);
		add_filter( 'pre_http_request', [ $this, 'respond_as_embed_provider' ], 10, 3 );
	}

	public function tearDown(): void {
		remove_shortcode( 'wpjm_probe' );
		remove_filter( 'pre_http_request', [ $this, 'respond_as_embed_provider' ], 10 );
		remove_filter( 'job_manager_isolate_single_job_content', '__return_false' );
		parent::tearDown();
	}

	public function respond_as_embed_provider( $response, $args, $url ) {
		if ( ! preg_match( '#^https://publish\.(?:twitter|x)\.com/#', $url ) ) {
			return $response;
		}

		$html = '<blockquote class="twitter-tweet" title="[wpjm_probe]"><p>Hello [wpjm_probe] &#91;wpjm_probe&#93;</p></blockquote>';

		return [
			'headers'  => [],
			'body'     => wp_json_encode(
				[
					'type'    => 'rich',
					'version' => '1.0',
					'width'   => 550,
					'height'  => 300,
					'html'    => $html,
				]
			),
			'response' => [
				'code'    => 200,
				'message' => 'OK',
			],
			'cookies'  => [],
			'filename' => null,
		];
	}

	public function data_listings() {
		return [
			'subscriber video, listing page'          => [ 'subscriber', 'video', 'single' ],
			'subscriber description, feed'            => [ 'subscriber', 'description', 'feed' ],
			'subscriber description, content filters' => [ 'subscriber', 'description', 'not isolated' ],
			'admin video, content filters'            => [ 'administrator', 'video', 'not isolated' ],
			'admin description, listing page'         => [ 'administrator', 'description', 'single' ],
		];
	}

	/**
	 * @dataProvider data_listings
	 * @covers ::the_company_video
	 * @covers WP_Job_Manager_Post_Types::limit_listing_embeds
	 */
	public function test_shortcode_in_embedded_post_is_shown_as_text( $role, $field, $display ) {
		$job_id = $this->factory->job_listing->create(
			[
				'post_author'  => $this->factory->user->create( [ 'role' => $role ] ),
				'post_content' => 'description' === $field ? "Intro\n\n" . self::EMBED_URL . "\n\nEnd" : 'Intro',
			]
		);
		update_post_meta( $job_id, '_company_name', 'Example' );
		if ( 'video' === $field ) {
			update_post_meta( $job_id, '_company_video', self::EMBED_URL );
		}

		if ( 'not isolated' === $display ) {
			add_filter( 'job_manager_isolate_single_job_content', '__return_false' );
		}

		$output = $this->render_listing( $job_id, 'feed' === $display );

		$this->assertStringContainsString( 'twitter-tweet', $output, 'The embed must still be shown.' );
		$this->assertStringContainsString( 'Hello [wpjm_probe] [wpjm_probe]', html_entity_decode( $output ), 'The embedded text must be shown as it was written.' );
		$this->assertSame( 0, $this->probe_runs, 'A shortcode in the embedded post must not run.' );
	}

	/**
	 * Markup from the_company_video_embed filter is not read as shortcodes when the player is
	 * kept in an untrusted listing's content: it can carry the text of an embedded post too.
	 *
	 * @covers ::the_company_video
	 * @covers WP_Job_Manager_Post_Types::protect_listing_media_output
	 */
	public function test_shortcode_in_filtered_video_markup_is_shown_as_text() {
		$job_id = $this->factory->job_listing->create(
			[
				'post_author'  => $this->factory->user->create( [ 'role' => 'subscriber' ] ),
				'post_content' => 'Intro',
			]
		);
		update_post_meta( $job_id, '_company_video', self::EMBED_URL );
		$filter = function () {
			return '<blockquote class="twitter-tweet"><p>Hello [wpjm_probe]</p></blockquote>';
		};
		add_filter( 'the_company_video_embed', $filter );

		$output = $this->render_listing( $job_id, false );
		remove_filter( 'the_company_video_embed', $filter );

		$this->assertStringContainsString( 'Hello [wpjm_probe]', html_entity_decode( $output ), 'The filtered markup must be shown as it was returned.' );
		$this->assertSame( 0, $this->probe_runs, 'A shortcode in the filtered markup must not run.' );
	}

	public function data_video_printing() {
		return [
			'subscriber, listing page'      => [ 'subscriber', true ],
			'subscriber, printed by itself' => [ 'subscriber', false ],
			'admin, printed by itself'      => [ 'administrator', false ],
		];
	}

	/**
	 * Sites with a [flowplayer] shortcode get the company video as a Flowplayer player, wherever
	 * the video is printed and whoever wrote the listing.
	 *
	 * @dataProvider data_video_printing
	 * @covers ::the_company_video
	 */
	public function test_flowplayer_player_is_built_for_company_video( $role, $in_content ) {
		add_shortcode(
			'flowplayer',
			function ( $atts ) {
				return '<div class="flowplayer-test" data-src="' . esc_attr( $atts['src'] ) . '"></div>';
			}
		);
		$job_id = $this->factory->job_listing->create(
			[
				'post_author'  => $this->factory->user->create( [ 'role' => $role ] ),
				'post_content' => 'Intro',
			]
		);
		update_post_meta( $job_id, '_company_video', 'https://example.com/media/company.mp4' );

		if ( $in_content ) {
			$output = $this->render_listing( $job_id, false );
		} else {
			ob_start();
			the_company_video( $job_id );
			$output = ob_get_clean();
		}
		remove_shortcode( 'flowplayer' );

		$this->assertStringContainsString( '<div class="flowplayer-test" data-src="https://example.com/media/company.mp4"></div>', $output );
		$this->assertStringNotContainsString( '[flowplayer', $output );
	}

	public function data_shortcode_text() {
		return [
			'escaped shortcode'    => [ 'Intro [[wpjm_probe]]' ],
			'character references' => [ 'Intro &#91;wpjm_probe&#93;' ],
			'embedded post'        => [ "Intro\n\n" . self::EMBED_URL ],
		];
	}

	/**
	 * A shortcode that shows a listing can itself be expanded inside content whose shortcodes are
	 * expanded afterwards, such as a block in a page. The description goes through both passes.
	 *
	 * @dataProvider data_shortcode_text
	 * @covers WP_Job_Manager_Post_Types::output_kses_post
	 */
	public function test_description_text_is_not_a_shortcode_after_two_passes( $description ) {
		$job_id = $this->factory->job_listing->create(
			[
				'post_author'  => $this->factory->user->create( [ 'role' => 'subscriber' ] ),
				'post_content' => $description,
			]
		);
		$this->login_as_admin();

		$output = do_shortcode( do_shortcode( '[job id="' . $job_id . '"]' ) );

		$this->assertStringContainsString( '[wpjm_probe]', html_entity_decode( $output ), 'The text must be shown as it was written.' );
		$this->assertSame( 0, $this->probe_runs, 'Text in an untrusted description must not run as a shortcode.' );
	}

	private function render_listing( $job_id, $feed ) {
		global $wp_query;

		$this->login_as_admin();
		$listing  = [ 'post_type' => \WP_Job_Manager_Post_Types::PT_LISTING ];
		$wp_query = new WP_Query( $listing + ( $feed ? [ 'post__in' => [ $job_id ] ] : [ 'p' => $job_id ] ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$output = '';
		while ( $wp_query->have_posts() ) {
			$wp_query->the_post();
			ob_start();
			if ( $feed ) {
				the_content_feed( 'rss2' );
			} else {
				the_content();
			}
			$output .= ob_get_clean();
		}
		wp_reset_postdata();

		return $output;
	}
}
