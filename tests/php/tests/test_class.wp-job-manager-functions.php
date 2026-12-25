<?php

class WP_Test_WP_Job_Manager_Functions extends WPJM_BaseTest {
	public function setUp(): void {
		parent::setUp();
		$this->enable_manage_job_listings_cap();
		update_option( 'job_manager_enable_categories', 1 );
		update_option( 'job_manager_enable_types', 1 );
		add_theme_support( 'job-manager-templates' );
		$this->reregister_post_type();
		add_filter( 'job_manager_geolocation_enabled', '__return_false' );
		$this->disable_job_listing_cache();
	}

	public function tearDown(): void {
		parent::tearDown();
		add_filter( 'job_manager_geolocation_enabled', '__return_true' );
		$this->enable_job_listing_cache();
	}

	/**
	 * @since 1.27.0
	 * @covers ::get_job_listings
	 */
	public function test_get_job_listings_keywords() {
		$keywords                = [
			'saurkraut' => [],
			'dinosaur'  => [],
			'saur'      => [],
			'boom'      => [],
		];
		$keywords['saurkraut'][] = $keywords['saur'][] = $keywords['boom'][] = $this->factory->job_listing->create(
			[
				'post_title' => 'A Saurkraut Boom',
			]
		);
		$keywords['dinosaur'][]  = $keywords['saur'][] = $keywords['boom'][] = $this->factory->job_listing->create(
			[
				'post_title' => 'Dinosaur Boom',
			]
		);
		$keywords['dinosaur'][]  = $keywords['saur'][] = $this->factory->job_listing->create(
			[
				'post_title' => 'Dinosaur',
			]
		);

		$dinosaur_job_listings = get_job_listings( [ 'search_keywords' => 'Dinosaur' ] );
		$saur_job_listings     = get_job_listings( [ 'search_keywords' => 'Saur' ] );
		$boom_job_listings     = get_job_listings( [ 'search_keywords' => 'Boom' ] );

		$this->assertEqualSets( $keywords['dinosaur'], wp_list_pluck( $dinosaur_job_listings->posts, 'ID' ) );
		$this->assertEqualSets( $keywords['saur'], wp_list_pluck( $saur_job_listings->posts, 'ID' ) );
		$this->assertEqualSets( $keywords['boom'], wp_list_pluck( $boom_job_listings->posts, 'ID' ) );
	}

	/**
	 * @since 1.27.0
	 * @covers ::get_job_listings
	 */
	public function test_get_job_listings_location() {
		$locations               = [
			'seattle'  => [],
			'portland' => [],
			'oregon'   => [],
			'london'   => [],
		];
		$locations['seattle'][]  = $this->factory->job_listing->create(
			[
				'post_title' => 'Dinosaur Test Seattle-A',
				'meta_input' => [
					'_job_location' => 'Seattle, WA, USA',
				],
			]
		);
		$locations['seattle'][]  = $this->factory->job_listing->create(
			[
				'post_title' => 'Dinosaur Test Seattle-B',
				'meta_input' => [
					'_job_location' => 'seattle, wa',
				],
			]
		);
		$locations['seattle'][]  = $this->factory->job_listing->create(
			[
				'post_title' => 'Dinosaur Test Seattle-C',
				'meta_input' => [
					'_job_location' => 'Seattle, Washington',
				],
			]
		);
		$locations['portland'][] = $this->factory->job_listing->create(
			[
				'post_title' => 'Dinosaur Test Portland-A',
				'meta_input' => [
					'_job_location' => 'Portland, Maine',
				],
			]
		);
		$locations['portland'][] = $this->factory->job_listing->create(
			[
				'post_title' => 'Dinosaur Test Portland-B',
				'meta_input' => [
					'_job_location' => 'Portland, OR',
				],
			]
		);
		$locations['portland'][] = $locations['oregon'][] = $this->factory->job_listing->create(
			[
				'post_title' => 'Dinosaur Test Portland-C',
				'meta_input' => [
					'_job_location' => 'Portland, Oregon',
				],
			]
		);
		$locations['london'][]   = $this->factory->job_listing->create(
			[
				'post_title' => 'Dinosaur Test London',
				'meta_input' => [
					'_job_location' => 'London, UK',
				],
			]
		);
		$this->factory->job_listing->create(
			[
				'post_title' => 'Test London',
				'meta_input' => [
					'_job_location' => 'London, UK',
				],
			]
		);
		$this->factory->job_listing->create(
			[
				'post_title' => 'Dinosaur Test Seattle',
			]
		);

		$seattle_job_listings  = get_job_listings(
			[
				'search_keywords' => 'Dinosaur',
				'search_location' => 'Seattle',
			]
		);
		$portland_job_listings = get_job_listings(
			[
				'search_keywords' => 'Dinosaur',
				'search_location' => 'Portland',
			]
		);
		$london_job_listings   = get_job_listings(
			[
				'search_keywords' => 'Dinosaur',
				'search_location' => 'London',
			]
		);

		$this->assertEqualSets( $locations['seattle'], wp_list_pluck( $seattle_job_listings->posts, 'ID' ) );
		$this->assertEqualSets( $locations['portland'], wp_list_pluck( $portland_job_listings->posts, 'ID' ) );
		$this->assertEqualSets( $locations['london'], wp_list_pluck( $london_job_listings->posts, 'ID' ) );
	}

	/**
	 * @since 1.27.0
	 * @covers ::get_job_listings
	 */
	public function test_get_job_listings_post_status() {
		$post_statuses              = [
			'publish' => [],
			'expired' => [],
			'preview' => [],
		];
		$post_statuses['publish'][] = $this->factory->job_listing->create(
			[
				'post_title' => 'Dinosaur Test Pub-A',
			]
		);
		$post_statuses['publish'][] = $this->factory->job_listing->create(
			[
				'post_title' => 'Dinosaur Test Pub-B',
			]
		);
		$post_statuses['expired'][] = $this->factory->job_listing->create(
			[
				'post_title'  => 'Dinosaur Test Ex-A',
				'post_status' => 'expired',
			]
		);
		$post_statuses['expired'][] = $this->factory->job_listing->create(
			[
				'post_title'  => 'Dinosaur Test Ex-B',
				'post_status' => 'expired',
			]
		);
		$post_statuses['expired'][] = $this->factory->job_listing->create(
			[
				'post_title'  => 'Dinosaur Test Ex-C',
				'post_status' => 'expired',
			]
		);
		$post_statuses['preview'][] = $this->factory->job_listing->create(
			[
				'post_title'  => 'Dinosaur Test Preview-A',
				'post_status' => 'preview',
			]
		);

		$published_job_listings         = get_job_listings(
			[
				'search_keywords' => 'Dinosaur',
				'post_status'     => [ 'publish' ],
			]
		);
		$published_preview_job_listings = get_job_listings(
			[
				'search_keywords' => 'Dinosaur',
				'post_status'     => [ 'publish', 'preview' ],
			]
		);
		$expired_job_listings           = get_job_listings(
			[
				'search_keywords' => 'Dinosaur',
				'post_status'     => [ 'expired' ],
			]
		);

		$this->assertEqualSets( $post_statuses['publish'], wp_list_pluck( $published_job_listings->posts, 'ID' ) );
		$this->assertEqualSets( array_merge( $post_statuses['publish'], $post_statuses['preview'] ), wp_list_pluck( $published_preview_job_listings->posts, 'ID' ) );
		$this->assertEqualSets( $post_statuses['expired'], wp_list_pluck( $expired_job_listings->posts, 'ID' ) );
	}

	/**
	 * @since 1.27.0
	 * @covers ::get_job_listings
	 */
	public function test_get_job_listings_categories() {
		$this->assertTrue( taxonomy_exists( \WP_Job_Manager_Post_Types::TAX_LISTING_CATEGORY ) );
		$this->assertTrue( current_user_can( get_taxonomy( \WP_Job_Manager_Post_Types::TAX_LISTING_CATEGORY )->cap->assign_terms ) );
		$categories      = [
			'main'  => [],
			'weird' => [],
			'happy' => [],
			'all'   => [],
			'none'  => [],
		];
		$terms           = [];
		$terms['jazz']   = $categories['main'][] = $categories['all'][] = wp_create_term( 'jazz', \WP_Job_Manager_Post_Types::TAX_LISTING_CATEGORY );
		$terms['swim']   = $categories['main'][] = $categories['all'][] = wp_create_term( 'swim', \WP_Job_Manager_Post_Types::TAX_LISTING_CATEGORY );
		$terms['dev']    = $categories['main'][] = $categories['all'][] = wp_create_term( 'dev', \WP_Job_Manager_Post_Types::TAX_LISTING_CATEGORY );
		$terms['potato'] = $categories['weird'][] = $categories['all'][] = wp_create_term( 'potato', \WP_Job_Manager_Post_Types::TAX_LISTING_CATEGORY );
		$terms['coffee'] = $categories['happy'][] = $categories['all'][] = wp_create_term( 'coffee', \WP_Job_Manager_Post_Types::TAX_LISTING_CATEGORY );
		foreach ( $categories as $k => $category ) {
			$categories[ $k ] = wp_list_pluck( $category, 'term_id' );
		}

		$post_categories = [
			'empty' => [],
			'main'  => [],
			'weird' => [],
			'all'   => [],
		];

		$post_categories['main']  = $this->factory->job_listing->create_many(
			3,
			[
				'tax_input' => [
					\WP_Job_Manager_Post_Types::TAX_LISTING_CATEGORY => $categories['main'],
				],
			]
		);
		$post_categories['weird'] = $this->factory->job_listing->create_many(
			2,
			[
				'tax_input' => [
					\WP_Job_Manager_Post_Types::TAX_LISTING_CATEGORY => $categories['weird'],
				],
			]
		);
		$post_categories['happy'] = $this->factory->job_listing->create_many(
			2,
			[
				'tax_input' => [
					\WP_Job_Manager_Post_Types::TAX_LISTING_CATEGORY => $categories['happy'],
				],
			]
		);
		$post_categories['none']  = $this->factory->job_listing->create_many( 5 );
		$results                  = [];
		$results['jazz']          = [
			'expected' => array_merge( $post_categories['all'], $post_categories['main'] ),
			'results'  => get_job_listings(
				[
					'search_keywords'   => '',
					'search_categories' => [ 'jazz' ],
				]
			),
		];
		$results['potato']        = [
			'expected' => $post_categories['weird'],
			'results'  => get_job_listings(
				[
					'search_keywords'   => '',
					'search_categories' => [ 'potato' ],
				]
			),
		];
		update_option( 'job_manager_category_filter_type', 'some' );
		$results['potato_coffee_some'] = [
			'expected' => array_merge( $post_categories['weird'], $post_categories['happy'] ),
			'results'  => get_job_listings(
				[
					'search_keywords'   => '',
					'search_categories' => [ 'potato', 'coffee' ],
				]
			),
		];
		$results['potato_coffee_some'] = [
			'expected' => $post_categories['main'],
			'results'  => get_job_listings(
				[
					'search_keywords'   => '',
					'search_categories' => [ 'jazz', 'swim' ],
				]
			),
		];
		update_option( 'job_manager_category_filter_type', 'all' );
		$results['potato_coffee_all'] = [
			'expected' => [],
			'results'  => get_job_listings(
				[
					'search_keywords'   => '',
					'search_categories' => [ 'potato', 'coffee' ],
				]
			),
		];
		$results['potato_coffee_all'] = [
			'expected' => $post_categories['main'],
			'results'  => get_job_listings(
				[
					'search_keywords'   => '',
					'search_categories' => [ 'jazz', 'swim' ],
				]
			),
		];

		foreach ( $results as $key => $result ) {
			$this->assertEqualSets( $result['expected'], wp_list_pluck( $result['results']->posts, 'ID' ), "{$key} doesn't match" );
		}
	}

	/**
	 * The job_manager_get_listings_include_category_children filter must default to
	 * the historical behavior (children included) and let a callback override it so
	 * that a single parent category selection can match its exact term only.
	 *
	 * @since 2.4.6
	 * @covers ::get_job_listings
	 */
	public function test_get_job_listings_include_category_children_filter() {
		// tax_input is silently dropped by wp_insert_post() without this cap.
		$this->assertTrue( current_user_can( get_taxonomy( \WP_Job_Manager_Post_Types::TAX_LISTING_CATEGORY )->cap->assign_terms ) );

		$parent_term = $this->factory->term->create(
			[
				'taxonomy' => \WP_Job_Manager_Post_Types::TAX_LISTING_CATEGORY,
				'name'     => 'engineering',
			]
		);
		$child_term  = $this->factory->term->create(
			[
				'taxonomy' => \WP_Job_Manager_Post_Types::TAX_LISTING_CATEGORY,
				'name'     => 'frontend',
				'parent'   => $parent_term,
			]
		);

		$parent_job = $this->factory->job_listing->create(
			[
				'tax_input' => [
					\WP_Job_Manager_Post_Types::TAX_LISTING_CATEGORY => [ $parent_term ],
				],
			]
		);
		$child_job  = $this->factory->job_listing->create(
			[
				'tax_input' => [
					\WP_Job_Manager_Post_Types::TAX_LISTING_CATEGORY => [ $child_term ],
				],
			]
		);

		// Default: selecting only the parent term also surfaces the child term's listing.
		$default = get_job_listings(
			[
				'search_keywords'   => '',
				'search_categories' => [ $parent_term ],
			]
		);
		$this->assertEqualSets(
			[ $parent_job, $child_job ],
			wp_list_pluck( $default->posts, 'ID' ),
			'Default behavior should include child term listings.'
		);

		// With the filter returning false, only the exact parent term matches.
		add_filter( 'job_manager_get_listings_include_category_children', '__return_false' );
		$strict = get_job_listings(
			[
				'search_keywords'   => '',
				'search_categories' => [ $parent_term ],
			]
		);
		remove_filter( 'job_manager_get_listings_include_category_children', '__return_false' );

		$this->assertEqualSets(
			[ $parent_job ],
			wp_list_pluck( $strict->posts, 'ID' ),
			'Filter returning false should exclude child term listings.'
		);
	}

	/**
	 * Forcing the filter to true under the AND operator adds each selected term's
	 * descendants to the set a listing must match in full, so it narrows results
	 * rather than widening them. When one selected term is an ancestor of another
	 * the expanded set contains duplicates, WP_Tax_Query rejects the clause as
	 * "inexistent_terms", and the query matches nothing at all.
	 *
	 * @since 2.4.6
	 * @covers ::get_job_listings
	 */
	public function test_get_job_listings_include_category_children_filter_in_and_mode() {
		// tax_input is silently dropped by wp_insert_post() without this cap.
		$this->assertTrue( current_user_can( get_taxonomy( \WP_Job_Manager_Post_Types::TAX_LISTING_CATEGORY )->cap->assign_terms ) );

		$parents  = [];
		$children = [];
		foreach ( [ 'engineering', 'design' ] as $name ) {
			$parents[ $name ]  = $this->factory->term->create(
				[
					'taxonomy' => \WP_Job_Manager_Post_Types::TAX_LISTING_CATEGORY,
					'name'     => $name,
				]
			);
			$children[ $name ] = $this->factory->term->create(
				[
					'taxonomy' => \WP_Job_Manager_Post_Types::TAX_LISTING_CATEGORY,
					'name'     => $name . '-junior',
					'parent'   => $parents[ $name ],
				]
			);
		}

		$parents_only = $this->factory->job_listing->create(
			[
				'tax_input' => [
					\WP_Job_Manager_Post_Types::TAX_LISTING_CATEGORY => array_values( $parents ),
				],
			]
		);
		$every_term   = $this->factory->job_listing->create(
			[
				'tax_input' => [
					\WP_Job_Manager_Post_Types::TAX_LISTING_CATEGORY => array_merge( array_values( $parents ), array_values( $children ) ),
				],
			]
		);

		// Two categories plus the "all" setting is what selects the AND operator.
		update_option( 'job_manager_category_filter_type', 'all' );
		$search_parents = [
			'search_keywords'   => '',
			'search_categories' => array_values( $parents ),
		];

		// Default under AND: children are excluded, so matching both parents is enough.
		$default = get_job_listings( $search_parents );
		$this->assertEqualSets(
			[ $parents_only, $every_term ],
			wp_list_pluck( $default->posts, 'ID' ),
			'AND mode should default to excluding child terms.'
		);

		// Forcing children in adds them to the set that must match in full.
		add_filter( 'job_manager_get_listings_include_category_children', '__return_true' );
		$widened = get_job_listings( $search_parents );

		// Selecting a term and its own child leaves a duplicate in the expanded set.
		$overlapping = get_job_listings(
			[
				'search_keywords'   => '',
				'search_categories' => [ $parents['engineering'], $children['engineering'] ],
			]
		);
		remove_filter( 'job_manager_get_listings_include_category_children', '__return_true' );

		$this->assertEqualSets(
			[ $every_term ],
			wp_list_pluck( $widened->posts, 'ID' ),
			'Filter returning true under AND should require every descendant to match too.'
		);
		$this->assertSame(
			[],
			wp_list_pluck( $overlapping->posts, 'ID' ),
			'Selecting a term and its descendant under AND should match nothing.'
		);
	}

	/**
	 * @since 1.27.0
	 * @covers ::get_job_listings
	 */
	public function test_get_job_listings_job_types() {
		$this->assertTrue( taxonomy_exists( \WP_Job_Manager_Post_Types::TAX_LISTING_TYPE ) );
		$this->assertTrue( current_user_can( get_taxonomy( \WP_Job_Manager_Post_Types::TAX_LISTING_TYPE )->cap->assign_terms ) );
		$tags            = [
			'main'  => [],
			'weird' => [],
			'happy' => [],
			'all'   => [],
			'none'  => [],
		];
		$terms           = [];
		$terms['jazz']   = $tags['main'][] = $tags['all'][] = wp_create_term( 'jazz', \WP_Job_Manager_Post_Types::TAX_LISTING_TYPE );
		$terms['swim']   = $tags['main'][] = $tags['all'][] = wp_create_term( 'swim', \WP_Job_Manager_Post_Types::TAX_LISTING_TYPE );
		$terms['dev']    = $tags['main'][] = $tags['all'][] = wp_create_term( 'dev', \WP_Job_Manager_Post_Types::TAX_LISTING_TYPE );
		$terms['potato'] = $tags['weird'][] = $tags['all'][] = wp_create_term( 'potato', \WP_Job_Manager_Post_Types::TAX_LISTING_TYPE );
		$terms['coffee'] = $tags['happy'][] = $tags['all'][] = wp_create_term( 'coffee', \WP_Job_Manager_Post_Types::TAX_LISTING_TYPE );
		foreach ( $tags as $k => $category ) {
			$tags[ $k ] = wp_list_pluck( $category, 'term_id' );
		}

		$post_job_types = [
			'empty' => [],
			'main'  => [],
			'weird' => [],
			'all'   => [],
		];

		$post_job_types['main']   = $this->factory->job_listing->create_many(
			3,
			[
				'tax_input' => [
					\WP_Job_Manager_Post_Types::TAX_LISTING_TYPE => $tags['main'],
				],
			]
		);
		$post_job_types['weird']  = $this->factory->job_listing->create_many(
			2,
			[
				'tax_input' => [
					\WP_Job_Manager_Post_Types::TAX_LISTING_TYPE => $tags['weird'],
				],
			]
		);
		$post_job_types['happy']  = $this->factory->job_listing->create_many(
			2,
			[
				'tax_input' => [
					\WP_Job_Manager_Post_Types::TAX_LISTING_TYPE => $tags['happy'],
				],
			]
		);
		$post_job_types['none']   = $this->factory->job_listing->create_many( 5 );
		$results                  = [];
		$results['jazz']          = [
			'expected' => array_merge( $post_job_types['all'], $post_job_types['main'] ),
			'results'  => get_job_listings(
				[
					'search_keywords' => '',
					'job_types'       => [ 'jazz' ],
				]
			),
		];
		$results['potato']        = [
			'expected' => $post_job_types['weird'],
			'results'  => get_job_listings(
				[
					'search_keywords' => '',
					'job_types'       => [ 'potato' ],
				]
			),
		];
		$results['potato_coffee'] = [
			'expected' => array_merge( $post_job_types['weird'], $post_job_types['happy'] ),
			'results'  => get_job_listings(
				[
					'search_keywords' => '',
					'job_types'       => [ 'potato', 'coffee' ],
				]
			),
		];
		$results['potato_coffee'] = [
			'expected' => $post_job_types['main'],
			'results'  => get_job_listings(
				[
					'search_keywords' => '',
					'job_types'       => [ 'jazz', 'swim' ],
				]
			),
		];

		foreach ( $results as $key => $result ) {
			$this->assertEqualSets( $result['expected'], wp_list_pluck( $result['results']->posts, 'ID' ), "{$key} doesn't match" );
		}
	}

	/**
	 * Regression for issue #2939. When featured_first is enabled with a custom
	 * orderby, featured listings must lead and the secondary sort must respect the
	 * passed orderby (not silently fall back to date-descending).
	 *
	 * @since 2.4.9
	 * @covers ::get_job_listings
	 */
	public function test_get_job_listings_featured_first_custom_orderby() {
		// Distinct titles so the secondary sort is observable per group.
		$featured = [
			$this->factory->job_listing->create(
				[
					'post_title' => 'Beta',
					'meta_input' => [ '_featured' => 1 ],
				]
			),
			$this->factory->job_listing->create(
				[
					'post_title' => 'Alpha',
					'meta_input' => [ '_featured' => 1 ],
				]
			),
		];
		$not_featured = [
			$this->factory->job_listing->create(
				[
					'post_title' => 'Delta',
					'meta_input' => [ '_featured' => 0 ],
				]
			),
			$this->factory->job_listing->create(
				[
					'post_title' => 'Charlie',
					'meta_input' => [ '_featured' => 0 ],
				]
			),
		];

		// Titles are intentionally out of alphabetical order, so a date-based
		// fallback would surface the newest post first instead of 'Alpha'.
		$results = get_job_listings(
			[
				'search_keywords' => '',
				'orderby'         => 'title',
				'order'           => 'ASC',
				'featured_first'  => true,
			]
		);

		$titles = wp_list_pluck( $results->posts, 'post_title' );
		$this->assertSame( [ 'Alpha', 'Beta', 'Charlie', 'Delta' ], $titles );
	}

	/**
	 * Regression for issue #2939. The custom orderby/order must be honoured
	 * across both directions and orderby values while featured still lead.
	 *
	 * @since 2.4.9
	 * @covers ::get_job_listings
	 */
	public function test_get_job_listings_featured_first_orderby_variants() {
		// Distinct titles and dates per fixture so the secondary sort is
		// observable in every case. Featured dates run against their titles
		// while non-featured dates run with theirs, so a date-desc fallback
		// regression gives a different order than expected for title/ASC,
		// title/DESC and date/ASC.
		$featured = [
			$this->factory->job_listing->create(
				[
					'post_title' => 'Charlie',
					'post_date'  => '2026-01-04 00:00:00',
					'meta_input' => [ '_featured' => 1 ],
				]
			),
			$this->factory->job_listing->create(
				[
					'post_title' => 'Delta',
					'post_date'  => '2026-01-03 00:00:00',
					'meta_input' => [ '_featured' => 1 ],
				]
			),
		];
		$not_featured = [
			$this->factory->job_listing->create(
				[
					'post_title' => 'Alpha',
					'post_date'  => '2026-01-01 00:00:00',
					'meta_input' => [ '_featured' => 0 ],
				]
			),
			$this->factory->job_listing->create(
				[
					'post_title' => 'Beta',
					'post_date'  => '2026-01-02 00:00:00',
					'meta_input' => [ '_featured' => 0 ],
				]
			),
		];

		// Each case: expected order as indices into [featured_1, featured_2, not_featured_1, not_featured_2].
		// Featured listings always lead (positions 0, 1) thanks to
		// featured_first; the secondary sort applies within each block.
		$cases = [
			[ 'title', 'ASC', [ 0, 1, 2, 3 ] ],  // C, D, A, B (within each block: featureds C<D, non-featureds A<B).
			[ 'title', 'DESC', [ 1, 0, 3, 2 ] ], // D, C, B, A (within each block: featureds D>C, non-featureds B>A).
			[ 'date', 'ASC', [ 1, 0, 2, 3 ] ],   // Jan3 (D), Jan4 (C), Jan1 (A), Jan2 (B).
			[ 'date', 'DESC', [ 0, 1, 3, 2 ] ],  // Jan4 (C), Jan3 (D), Jan2 (B), Jan1 (A).
		];

		foreach ( $cases as $case ) {
			list( $orderby, $order, $expected_order ) = $case;

			$results = get_job_listings(
				[
					'search_keywords' => '',
					'orderby'         => $orderby,
					'order'           => $order,
					'featured_first'  => true,
				]
			);

			$ids = wp_list_pluck( $results->posts, 'ID' );

			// Assert exact full order across all four fixtures. A regression to
			// a date-desc fallback would still pass the featured-first check
			// alone; this catches it for every variant except date/DESC, where
			// the fallback order is the expected order.
			$source = array_merge( $featured, $not_featured );
			$expected = array_map(
				static function ( $idx ) use ( $source ) {
					return $source[ $idx ];
				},
				$expected_order
			);

			$this->assertSame(
				$expected,
				[ $ids[0], $ids[1], $ids[2], $ids[3] ],
				"Wrong order for {$orderby} {$order}"
			);
		}
	}

	/**
	 * @since 1.27.0
	 * @covers ::get_job_listings
	 */
	public function test_get_job_listings_featured() {
		$featured_flag = [
			'featured'     => [],
			'not-featured' => [],
		];

		$featured_flag['featured']     = $this->factory->job_listing->create_many(
			3,
			[
				'meta_input' => [
					'_featured' => 1,
				],
			]
		);
		$featured_flag['not-featured'] = $this->factory->job_listing->create_many(
			2,
			[
				'meta_input' => [
					'_featured' => 0,
				],
			]
		);
		$results                       = [];
		$results['featured']           = [
			'expected' => $featured_flag['featured'],
			'results'  => get_job_listings(
				[
					'search_keywords' => '',
					'featured'        => true,
				]
			),
		];
		$results['not-featured']       = [
			'expected' => $featured_flag['not-featured'],
			'results'  => get_job_listings(
				[
					'search_keywords' => '',
					'featured'        => false,
				]
			),
		];

		foreach ( $results as $key => $result ) {
			$this->assertEqualSets( $result['expected'], wp_list_pluck( $result['results']->posts, 'ID' ), "{$key} doesn't match" );
		}
	}

	/**
	 * @since 1.29.1
	 * @covers ::get_job_listings
	 */
	public function test_get_job_listings_featured_rand_cache() {
		$this->enable_job_listing_cache();
		$featured_flag = [
			'featured'     => [],
			'not-featured' => [],
		];

		$featured_flag['featured']     = $this->factory->job_listing->create_many(
			5,
			[
				'post_title' => 'Featured Post',
				'meta_input' => [
					'_featured' => 1,
				],
			]
		);
		$featured_flag['not-featured'] = $this->factory->job_listing->create_many(
			5,
			[
				'post_title' => 'Not Featured Post',
				'meta_input' => [
					'_featured' => 0,
				],
			]
		);

		// Try 10x, verfying first 5 are always job listings.
		for ( $i = 1; $i <= 10; $i++ ) {
			$results = get_job_listings(
				[
					'search_keywords' => '',
					'orderby'         => 'rand_featured',
				]
			);
			$tc      = 0;
			foreach ( $results->posts as $result ) {
				if ( $tc < 5 ) {
					$this->assertEquals( 1, $result->_featured );
					$this->assertEquals( -1, $result->menu_order );
				} else {
					$this->assertEquals( 0, $result->_featured );
					$this->assertEquals( 0, $result->menu_order );
				}
				$tc++;
			}
		}
	}

	/**
	 * @since 1.29.1
	 * @covers ::get_job_listings
	 */
	public function test_get_job_listings_featured_rand_no_cache() {
		$this->disable_job_listing_cache();
		$featured_flag = [
			'featured'     => [],
			'not-featured' => [],
		];

		$featured_flag['featured']     = $this->factory->job_listing->create_many(
			5,
			[
				'post_title' => 'Featured Post',
				'meta_input' => [
					'_featured' => 1,
				],
			]
		);
		$featured_flag['not-featured'] = $this->factory->job_listing->create_many(
			5,
			[
				'post_title' => 'Not Featured Post',
				'meta_input' => [
					'_featured' => 0,
				],
			]
		);

		// Try 10x, verifying first 5 are always job listings.
		for ( $i = 1; $i <= 10; $i++ ) {
			$results = get_job_listings(
				[
					'search_keywords' => '',
					'orderby'         => 'rand_featured',
				]
			);
			$tc      = 0;
			foreach ( $results->posts as $result ) {
				if ( $tc < 5 ) {
					$this->assertEquals( 1, $result->_featured );
					$this->assertEquals( -1, $result->menu_order );
				} else {
					$this->assertEquals( 0, $result->_featured );
					$this->assertEquals( 0, $result->menu_order );
				}
				$tc++;
			}
		}
	}

	/**
	 * @since 1.27.0
	 * @covers ::get_job_listings
	 */
	public function test_get_job_listings_filled() {
		$featured_flag = [
			'featured'     => [],
			'not-featured' => [],
		];

		$featured_flag['filled']     = $this->factory->job_listing->create_many(
			3,
			[
				'meta_input' => [
					'_filled' => 1,
				],
			]
		);
		$featured_flag['not-filled'] = $this->factory->job_listing->create_many(
			2,
			[
				'meta_input' => [
					'_filled' => 0,
				],
			]
		);
		$results                     = [];
		$results['filled']           = [
			'expected' => $featured_flag['filled'],
			'results'  => get_job_listings(
				[
					'search_keywords' => '',
					'filled'          => true,
				]
			),
		];
		$results['not-filled']       = [
			'expected' => $featured_flag['not-filled'],
			'results'  => get_job_listings(
				[
					'search_keywords' => '',
					'filled'          => false,
				]
			),
		];

		foreach ( $results as $key => $result ) {
			$this->assertEqualSets( $result['expected'], wp_list_pluck( $result['results']->posts, 'ID' ), "{$key} doesn't match" );
		}
	}

	/**
	 * @since 1.30.0
	 * @covers ::is_wpjm
	 */
	public function test_is_wpjm_no_request() {
		$this->assertFalse( is_wpjm() );
	}

	/**
	 * @since 1.30.0
	 * @covers ::is_wpjm
	 * @covers ::is_wpjm_page
	 */
	public function test_is_wpjm_job_listing_archive_request() {
		$this->assertFalse( is_wpjm() );
		$this->assertFalse( is_wpjm_page() );
		$this->set_up_request_page();
		$this->assertTrue( is_wpjm() );
		$this->assertTrue( is_wpjm_page() );
		$this->assertFalse( is_wpjm_job_listing() );
	}

	/**
	 * @since 1.30.0
	 * @covers ::is_wpjm
	 * @covers ::is_wpjm_page
	 * @covers ::has_wpjm_shortcode
	 */
	public function test_is_wpjm_job_listing_jobs_shortcode_request() {
		$this->assertFalse( is_wpjm() );
		$this->assertFalse( is_wpjm_page() );
		$this->assertFalse( has_wpjm_shortcode( null, 'jobs' ) );
		$page_id = $this->set_up_request_shortcode( 'jobs' );
		update_option( 'job_manager_jobs_page_id', $page_id, true );
		$this->assertTrue( is_wpjm() );
		$this->assertTrue( is_wpjm_page() );
		$this->assertTrue( has_wpjm_shortcode( null, 'jobs' ) );
		$this->assertFalse( has_wpjm_shortcode( null, 'job' ) );
		$this->assertFalse( is_wpjm_job_listing() );
	}

	/**
	 * @since 1.30.0
	 * @covers ::is_wpjm
	 * @covers ::is_wpjm_page
	 * @covers ::has_wpjm_shortcode
	 */
	public function test_is_wpjm_job_listing_jobs_dashboard_shortcode_request() {
		$this->assertFalse( is_wpjm() );
		$this->assertFalse( is_wpjm_page() );
		$this->assertFalse( has_wpjm_shortcode( null, 'job_dashboard' ) );
		$page_id = $this->set_up_request_shortcode( 'job_dashboard' );
		update_option( 'job_manager_job_dashboard_page_id', $page_id, true );
		$this->assertTrue( is_wpjm() );
		$this->assertTrue( is_wpjm_page() );
		$this->assertTrue( has_wpjm_shortcode( null, 'job_dashboard' ) );
		$this->assertFalse( has_wpjm_shortcode( null, 'job' ) );
		$this->assertFalse( is_wpjm_job_listing() );
	}

	/**
	 * @since 1.30.0
	 * @covers ::is_wpjm
	 * @covers ::is_wpjm_page
	 * @covers ::has_wpjm_shortcode
	 */
	public function test_is_wpjm_job_listing_submit_jobs_shortcode_request() {
		$this->assertFalse( is_wpjm() );
		$this->assertFalse( is_wpjm_page() );
		$this->assertFalse( has_wpjm_shortcode( null, 'submit_job_form' ) );
		$page_id = $this->set_up_request_shortcode( 'submit_job_form' );
		update_option( 'job_manager_submit_job_form_page_id', $page_id, true );
		$this->assertTrue( is_wpjm() );
		$this->assertTrue( is_wpjm_page() );
		$this->assertTrue( has_wpjm_shortcode( null, 'submit_job_form' ) );
		$this->assertFalse( has_wpjm_shortcode( null, 'job' ) );
		$this->assertFalse( is_wpjm_job_listing() );
	}

	/**
	 * @since 1.30.0
	 * @covers ::is_wpjm
	 * @covers ::is_wpjm_page
	 * @covers ::is_wpjm_job_listing
	 */
	public function test_is_wpjm_job_listing_request() {
		$this->assertFalse( is_wpjm_job_listing() );
		$this->set_up_request_job_listing();
		$this->assertTrue( is_wpjm() );
		$this->assertFalse( is_wpjm_page() );
		$this->assertTrue( is_wpjm_job_listing() );
	}

	/**
	 * @since 1.30.0
	 * @covers ::is_wpjm
	 * @covers ::is_wpjm_page
	 * @covers ::is_wpjm_job_listing
	 */
	public function test_is_wpjm_not_job_listing_request() {
		$this->assertFalse( is_wpjm_job_listing() );
		$this->set_up_request_normal_page();
		$this->assertFalse( is_wpjm() );
		$this->assertFalse( is_wpjm_page() );
		$this->assertFalse( is_wpjm_job_listing() );
	}

	/**
	 * @since 1.30.0
	 * @covers ::is_wpjm
	 * @covers ::is_wpjm_page
	 * @covers ::is_wpjm_job_listing
	 */
	public function test_is_wpjm_not_job_listing_home_request() {
		$this->assertFalse( is_wpjm_job_listing() );
		$this->set_up_request_home_page();
		$this->assertFalse( is_wpjm() );
		$this->assertFalse( is_wpjm_page() );
		$this->assertFalse( is_wpjm_job_listing() );
	}

	/**
	 * @since 1.30.0
	 * @covers ::is_wpjm
	 * @covers ::is_wpjm_taxonomy
	 */
	public function test_is_wpjm_taxonomy_success() {
		$this->assertFalse( is_wpjm_taxonomy() );
		$this->assertFalse( is_wpjm() );
		$this->assertTrue( taxonomy_exists( \WP_Job_Manager_Post_Types::TAX_LISTING_CATEGORY ) );
		$this->assertTrue( current_user_can( get_taxonomy( \WP_Job_Manager_Post_Types::TAX_LISTING_CATEGORY )->cap->assign_terms ) );
		$this->set_up_request_taxonomy();
		$this->assertTrue( is_wpjm_taxonomy() );
		$this->assertTrue( is_wpjm() );
	}

	/**
	 * @since 1.34.2
	 * @covers ::wpjm_get_category_slugs_from_search_query_string
	 */
	public function test_get_category_slugs_from_search_query_string() {
		$_GET['search_category']        = 'cat1,cat2,cat3';
		$expected_search_category_slugs = [ 'cat1', 'cat2', 'cat3' ];

		$search_category_slugs = wpjm_get_category_slugs_from_search_query_string();

		$this->assertEquals(
			$expected_search_category_slugs,
			$search_category_slugs,
			'Should return the array of category slugs to search'
		);
	}

	/**
	 * @since 1.34.2
	 * @covers ::wpjm_get_category_slugs_from_search_query_string
	 */
	public function test_get_category_slugs_from_search_query_string_no_query_string() {
		$search_category_slugs = wpjm_get_category_slugs_from_search_query_string();

		$this->assertEquals(
			[],
			$search_category_slugs,
			'Should return an empty array of category slugs when there is no search query'
		);
	}

	/**
	 * @since 1.34.2
	 * @covers ::wpjm_get_category_slugs_from_search_query_string
	 */
	public function test_get_category_slugs_from_search_query_string_empty_query_string() {
		$_GET['search_category'] = '';
		$search_category_slugs   = wpjm_get_category_slugs_from_search_query_string();

		$this->assertEquals(
			[],
			$search_category_slugs,
			'Should return an empty array of category slugs when the query string is empty'
		);
	}

	/**
	 * @since 1.34.2
	 * @covers ::wpjm_get_categories_by_slug
	 */
	public function test_get_categories_by_slug() {
		$taxonomy_name = \WP_Job_Manager_Post_Types::TAX_LISTING_CATEGORY;
		$default_args  = [
			'orderby' => 'slug',
			'order'   => 'ASC',
		];

		$term1 = wp_create_term( 'cat1', $taxonomy_name );
		$term2 = wp_create_term( 'cat2', $taxonomy_name );
		$term3 = wp_create_term( 'cat3', $taxonomy_name );

		$search_category_slugs = [ 'cat1', 'cat2' ];
		$exclude_categories    = [];

		$expected_categories = [ get_term( $term1['term_id'] ), get_term( $term2['term_id'] ) ];
		$categories          = wpjm_get_categories_by_slug( $search_category_slugs, $default_args, $exclude_categories);

		$this->assertEquals(
			$expected_categories,
			$categories,
			'Should return the correct categories searched by slug'
		);
	}

	/**
	 * @since 1.34.2
	 * @covers ::wpjm_get_categories_by_slug
	 */
	public function test_get_categories_by_slug_excluding_categories() {
		$taxonomy_name = \WP_Job_Manager_Post_Types::TAX_LISTING_CATEGORY;
		$default_args  = [
			'orderby' => 'slug',
			'order'   => 'ASC',
		];

		$term1 = wp_create_term( 'cat1', $taxonomy_name );
		$term2 = wp_create_term( 'cat2', $taxonomy_name );
		$term3 = wp_create_term( 'cat3', $taxonomy_name );

		$search_category_slugs = [ 'cat1', 'cat2' ];
		$exclude_categories    = [ get_term( $term2['term_id'] ) ];

		$expected_categories = [ get_term( $term1['term_id'] ) ];
		$categories          = wpjm_get_categories_by_slug( $search_category_slugs, $default_args, $exclude_categories);

		$this->assertEquals(
			$expected_categories,
			$categories,
			'Should return the correct categories searched by slug excluding some of them'
		);
	}

	/**
	 * A configured logo max size (in KB) is returned in bytes.
	 *
	 * @covers ::job_manager_get_company_logo_max_size
	 */
	public function test_company_logo_max_size_uses_configured_value() {
		update_option( 'job_manager_company_logo_max_size', 50 );

		$this->assertSame(
			50 * KB_IN_BYTES,
			job_manager_get_company_logo_max_size(),
			'A configured size in KB should be returned converted to bytes.'
		);
	}

	/**
	 * A blank value falls back to the server upload limit.
	 *
	 * @covers ::job_manager_get_company_logo_max_size
	 */
	public function test_company_logo_max_size_falls_back_when_blank() {
		update_option( 'job_manager_company_logo_max_size', '' );

		$this->assertSame(
			wp_max_upload_size(),
			job_manager_get_company_logo_max_size(),
			'A blank value should fall back to the server upload limit.'
		);
	}

	/**
	 * Zero and negative values fall back to the server upload limit rather than blocking all uploads.
	 *
	 * @covers ::job_manager_get_company_logo_max_size
	 */
	public function test_company_logo_max_size_falls_back_for_zero_and_negative() {
		update_option( 'job_manager_company_logo_max_size', 0 );
		$this->assertSame(
			wp_max_upload_size(),
			job_manager_get_company_logo_max_size(),
			'A zero value should fall back to the server upload limit.'
		);

		update_option( 'job_manager_company_logo_max_size', -5 );
		$this->assertSame(
			wp_max_upload_size(),
			job_manager_get_company_logo_max_size(),
			'A negative value should fall back to the server upload limit.'
		);
	}

	protected function set_up_request_page() {
		$this->go_to( get_post_type_archive_link( \WP_Job_Manager_Post_Types::PT_LISTING ) );
	}

	protected function set_up_request_shortcode( $tag = 'jobs' ) {
		$page = $this->create_shortcode_page( ucfirst( $tag ), $tag );
		$this->go_to( get_post_permalink( $page ) );
		$GLOBALS['wp_query']->is_page = true;
		return $page;
	}

	protected function set_up_request_job_listing() {
		$job_listing = $this->factory->job_listing->create();
		$this->go_to( get_post_permalink( $job_listing ) );
	}

	protected function set_up_request_normal_page() {
		$page = $this->factory->post->create(
			[
				'post_type'    => 'page',
				'post_title'   => 'Cool',
				'post_content' => 'Awesome',
			]
		);
		$this->go_to( get_post_permalink( $page ) );
	}

	protected function set_up_request_home_page() {
		$this->go_to( home_url() );
	}

	protected function set_up_request_taxonomy() {
		$term = wp_create_term( 'jazz', \WP_Job_Manager_Post_Types::TAX_LISTING_CATEGORY );
		$this->go_to( get_term_link( $term['term_id'] ) );
	}

	protected function create_shortcode_page( $title, $tag ) {
		return $this->factory->post->create(
			[
				'post_type'    => 'page',
				'post_title'   => $title,
				'post_content' => '[' . $tag . ']',
			]
		);
	}

	protected function disable_job_listing_cache() {
		remove_filter( 'get_job_listings_cache_results', '__return_true' );
		add_filter( 'get_job_listings_cache_results', '__return_false' );
	}

	protected function enable_job_listing_cache() {
		remove_filter( 'get_job_listings_cache_results', '__return_false' );
		add_filter( 'get_job_listings_cache_results', '__return_true' );
	}

	/**
	 * @since 1.41.0
	 * @covers WP_Job_Manager_Helper_Renewals::job_can_be_renewed
	 */
	public function test_job_can_be_renewed() {
		$job_listing_id = $this->factory->job_listing->create();
		$job_listing    = get_post( $job_listing_id );
		$this->assertFalse( WP_Job_Manager_Helper_Renewals::job_can_be_renewed( $job_listing ) );
		update_option( 'job_manager_renewal_days', 2 );
		update_post_meta( $job_listing_id, '_job_expires', wp_date('Y-m-d', strtotime("+3 days") ) );
		$this->assertFalse( WP_Job_Manager_Helper_Renewals::job_can_be_renewed( $job_listing ) );
		update_post_meta( $job_listing_id, '_job_expires', wp_date('Y-m-d', strtotime("+2 days") ) );
		$this->assertFalse( WP_Job_Manager_Helper_Renewals::job_can_be_renewed( $job_listing ) );
		update_post_meta( $job_listing_id, '_job_expires', wp_date('Y-m-d', strtotime("+1 day") ) );
		$this->assertTrue( WP_Job_Manager_Helper_Renewals::job_can_be_renewed( $job_listing ) );
		update_post_meta( $job_listing_id, '_job_expires', wp_date('Y-m-d', strtotime("now") ) );
		$this->assertTrue( WP_Job_Manager_Helper_Renewals::job_can_be_renewed( $job_listing ) );
		update_option( 'job_manager_renewal_days', 0 );
		$this->assertFalse( WP_Job_Manager_Helper_Renewals::job_can_be_renewed( $job_listing ) );
	}

	/**
	 * @since 1.41.0
	 * @covers WP_Job_Manager_Helper_Renewals::renew_job_listing
	 */
	public function test_renew_job_listing() {
		$job_listing_id = $this->factory->job_listing->create();
		$job_listing    = get_post( $job_listing_id );
		update_option( 'job_manager_renewal_days', 2 );
		update_post_meta( $job_listing_id, '_job_expires', wp_date('Y-m-d', strtotime("+1 day") ) );
		$this->assertTrue( WP_Job_Manager_Helper_Renewals::job_can_be_renewed( $job_listing ) );
		WP_Job_Manager_Helper_Renewals::renew_job_listing( get_post( $job_listing_id ) );
		$this->assertFalse( WP_Job_Manager_Helper_Renewals::job_can_be_renewed( $job_listing ) );
	}

	/**
	 * @since 2.4.3
	 * @covers ::get_job_listings
	 */
	public function test_get_job_listings_author_single_id() {
		$user_a = $this->factory->user->create();
		$user_b = $this->factory->user->create();

		$jobs_a = $this->factory->job_listing->create_many( 2, [ 'post_author' => $user_a ] );
		$jobs_b = $this->factory->job_listing->create_many( 3, [ 'post_author' => $user_b ] );

		$result = get_job_listings( [ 'author' => (string) $user_a ] );

		$this->assertEqualSets( $jobs_a, wp_list_pluck( $result->posts, 'ID' ) );
	}

	/**
	 * @since 2.4.3
	 * @covers ::get_job_listings
	 */
	public function test_get_job_listings_author_multiple_ids() {
		$user_a = $this->factory->user->create();
		$user_b = $this->factory->user->create();
		$user_c = $this->factory->user->create();

		$jobs_a = $this->factory->job_listing->create_many( 2, [ 'post_author' => $user_a ] );
		$jobs_b = $this->factory->job_listing->create_many( 2, [ 'post_author' => $user_b ] );
		$jobs_c = $this->factory->job_listing->create_many( 2, [ 'post_author' => $user_c ] );

		$result = get_job_listings( [ 'author' => $user_a . ',' . $user_b ] );

		$this->assertEqualSets( array_merge( $jobs_a, $jobs_b ), wp_list_pluck( $result->posts, 'ID' ) );
	}

	/**
	 * @since 2.4.3
	 * @covers ::get_job_listings
	 */
	public function test_get_job_listings_author_empty_string_shows_no_filter() {
		$user_a = $this->factory->user->create();
		$this->factory->job_listing->create_many( 2, [ 'post_author' => $user_a ] );

		$result = get_job_listings( [ 'author' => '' ] );

		// Empty string means no filter — all listings are returned.
		$this->assertGreaterThanOrEqual( 2, $result->found_posts );
	}

	/**
	 * Non-numeric input should return zero results (fails-closed).
	 *
	 * @since 2.4.3
	 * @covers ::get_job_listings
	 */
	public function test_get_job_listings_author_non_numeric_returns_no_results() {
		$user_a = $this->factory->user->create();
		$this->factory->job_listing->create_many( 2, [ 'post_author' => $user_a ] );

		$result = get_job_listings( [ 'author' => 'abc' ] );

		$this->assertSame( 0, $result->found_posts );
	}

	/**
	 * Negative IDs should not be converted to positive via absint and must return zero results.
	 *
	 * @since 2.4.3
	 * @covers ::get_job_listings
	 */
	public function test_get_job_listings_author_negative_id_returns_no_results() {
		$user_a = $this->factory->user->create();
		$this->factory->job_listing->create_many( 2, [ 'post_author' => $user_a ] );

		$result = get_job_listings( [ 'author' => '-5' ] );

		$this->assertSame( 0, $result->found_posts );
	}

	/**
	 * @since 2.4.3
	 * @covers ::get_job_listings
	 */
	public function test_get_job_listings_author_zero_returns_no_results() {
		$user_a = $this->factory->user->create();
		$this->factory->job_listing->create_many( 2, [ 'post_author' => $user_a ] );

		$result = get_job_listings( [ 'author' => '0' ] );

		$this->assertSame( 0, $result->found_posts );
	}

	/**
	 * An invalid author filter must not leak orphaned listings (post_author 0).
	 *
	 * The parser returns the `[0]` fail-closed sentinel for supplied-but-invalid
	 * author input. Applied as `author__in => [0]` this would match orphaned
	 * listings, since a listing can legitimately have post_author 0.
	 *
	 * @since 2.4.3
	 * @covers ::get_job_listings
	 */
	public function test_get_job_listings_invalid_author_excludes_orphan_listing() {
		$this->factory->job_listing->create( [ 'post_author' => 0 ] );

		$result = get_job_listings( [ 'author' => 'abc' ] );

		$this->assertSame( 0, $result->found_posts, 'An orphaned listing must not leak when the author filter yields no valid IDs.' );
	}

	/**
	 * Mixed valid and invalid IDs: only valid IDs should be used.
	 *
	 * @since 2.4.3
	 * @covers ::get_job_listings
	 */
	public function test_get_job_listings_author_mixed_valid_and_invalid() {
		$user_a = $this->factory->user->create();
		$user_b = $this->factory->user->create();

		$jobs_a = $this->factory->job_listing->create_many( 2, [ 'post_author' => $user_a ] );
		$this->factory->job_listing->create_many( 2, [ 'post_author' => $user_b ] );

		// 'abc' fails ctype_digit and is dropped; only $user_a's listings are returned.
		$result = get_job_listings( [ 'author' => $user_a . ',abc' ] );

		$this->assertEqualSets( $jobs_a, wp_list_pluck( $result->posts, 'ID' ) );
	}

	/**
	 * Array input with valid user IDs should work.
	 *
	 * @since 2.4.3
	 * @covers ::get_job_listings
	 */
	public function test_get_job_listings_author_array_input() {
		$user_a = $this->factory->user->create();
		$user_b = $this->factory->user->create();
		$user_c = $this->factory->user->create();

		$jobs_a = $this->factory->job_listing->create_many( 2, [ 'post_author' => $user_a ] );
		$jobs_b = $this->factory->job_listing->create_many( 2, [ 'post_author' => $user_b ] );
		$this->factory->job_listing->create_many( 2, [ 'post_author' => $user_c ] );

		$result = get_job_listings( [ 'author' => [ $user_a, $user_b ] ] );

		$this->assertEqualSets( array_merge( $jobs_a, $jobs_b ), wp_list_pluck( $result->posts, 'ID' ) );
	}

	/**
	 * @since 2.4.3
	 * @covers ::_wpjm_parse_author_ids
	 */
	public function test_parse_author_ids_null_returns_null() {
		$this->assertNull( _wpjm_parse_author_ids( null ) );
	}

	/**
	 * @since 2.4.3
	 * @covers ::_wpjm_parse_author_ids
	 */
	public function test_parse_author_ids_empty_string_returns_null() {
		$this->assertNull( _wpjm_parse_author_ids( '' ) );
	}

	/**
	 * @since 2.4.3
	 * @covers ::_wpjm_parse_author_ids
	 */
	public function test_parse_author_ids_single_numeric_string() {
		$this->assertSame( [ 5 ], _wpjm_parse_author_ids( '5' ) );
	}

	/**
	 * @since 2.4.3
	 * @covers ::_wpjm_parse_author_ids
	 */
	public function test_parse_author_ids_comma_separated() {
		$this->assertSame( [ 1, 2, 3 ], _wpjm_parse_author_ids( '1,2,3' ) );
	}

	/**
	 * @since 2.4.3
	 * @covers ::_wpjm_parse_author_ids
	 */
	public function test_parse_author_ids_whitespace_tolerated() {
		$this->assertSame( [ 1, 2, 3 ], _wpjm_parse_author_ids( '1, 2 , 3' ) );
	}

	/**
	 * @since 2.4.3
	 * @covers ::_wpjm_parse_author_ids
	 */
	public function test_parse_author_ids_non_numeric_fails_closed() {
		$this->assertSame( [ 0 ], _wpjm_parse_author_ids( 'abc' ) );
	}

	/**
	 * @since 2.4.3
	 * @covers ::_wpjm_parse_author_ids
	 */
	public function test_parse_author_ids_zero_fails_closed() {
		$this->assertSame( [ 0 ], _wpjm_parse_author_ids( '0' ) );
	}

	/**
	 * @since 2.4.3
	 * @covers ::_wpjm_parse_author_ids
	 */
	public function test_parse_author_ids_negative_fails_closed() {
		$this->assertSame( [ 0 ], _wpjm_parse_author_ids( '-5' ) );
	}

	/**
	 * @since 2.4.3
	 * @covers ::_wpjm_parse_author_ids
	 */
	public function test_parse_author_ids_mixed_drops_invalid_tokens() {
		$this->assertSame( [ 1, 2 ], _wpjm_parse_author_ids( '1,abc,2' ) );
	}

	/**
	 * @since 2.4.3
	 * @covers ::_wpjm_parse_author_ids
	 */
	public function test_parse_author_ids_array_of_ints() {
		$this->assertSame( [ 1, 2 ], _wpjm_parse_author_ids( [ 1, 2 ] ) );
	}

	/**
	 * @since 2.4.3
	 * @covers ::_wpjm_parse_author_ids
	 */
	public function test_parse_author_ids_array_mixed_drops_invalid() {
		$this->assertSame( [ 1, 2 ], _wpjm_parse_author_ids( [ 1, 'abc', 2, '-5', 0 ] ) );
	}

	/**
	 * @since 2.4.3
	 * @covers ::_wpjm_parse_author_ids
	 */
	public function test_parse_author_ids_empty_array_fails_closed() {
		$this->assertSame( [ 0 ], _wpjm_parse_author_ids( [] ) );
	}

	/**
	 * @since 2.4.3
	 * @covers ::_wpjm_parse_author_ids
	 */
	public function test_parse_author_ids_integer_input() {
		$this->assertSame( [ 7 ], _wpjm_parse_author_ids( 7 ) );
	}

	/**
	 * @since 2.4.6
	 * @covers ::job_manager_get_accept_file_types
	 */
	public function test_get_accept_file_types_prefixes_extensions_with_a_dot() {
		$this->assertSame(
			'.jpg,.jpeg,.png',
			job_manager_get_accept_file_types(
				[
					'jpg'  => 'image/jpeg',
					'jpeg' => 'image/jpeg',
					'png'  => 'image/png',
				]
			)
		);
	}

	/**
	 * Pipe-separated extension groups, as used by job_manager_get_allowed_mime_types(), are split into one token each.
	 *
	 * @since 2.4.6
	 * @covers ::job_manager_get_accept_file_types
	 */
	public function test_get_accept_file_types_splits_pipe_separated_groups() {
		$this->assertSame(
			'.jpg,.jpeg,.jpe,.gif',
			job_manager_get_accept_file_types(
				[
					'jpg|jpeg|jpe' => 'image/jpeg',
					'gif'          => 'image/gif',
				]
			)
		);
	}

	/**
	 * @since 2.4.6
	 * @covers ::job_manager_get_accept_file_types
	 */
	public function test_get_accept_file_types_deduplicates_and_normalizes_leading_dots() {
		$this->assertSame(
			'.jpg,.png',
			job_manager_get_accept_file_types(
				[
					'.jpg'    => 'image/jpeg',
					'jpg|png' => 'image/png',
				]
			)
		);
	}

	/**
	 * Fields may pass a plain list of mime types, or a mime-type-keyed map, instead of an extension-keyed map. The
	 * `accept` attribute takes mime types too, so pass them through rather than emitting nonsense like `.0`.
	 *
	 * @since 2.4.6
	 * @covers ::job_manager_get_accept_file_types
	 */
	public function test_get_accept_file_types_passes_through_mime_types() {
		$this->assertSame( 'image/jpeg,image/png', job_manager_get_accept_file_types( [ 'image/jpeg', 'image/png' ] ) );
		$this->assertSame( 'application/pdf', job_manager_get_accept_file_types( [ 'application/pdf' => 'application/pdf' ] ) );
	}

	/**
	 * @since 2.4.6
	 * @covers ::job_manager_get_accept_file_types
	 */
	public function test_get_accept_file_types_empty_when_nothing_is_allowed() {
		$this->assertSame( '', job_manager_get_accept_file_types( [] ) );
	}

	/**
	 * Promotion values, including the '0' kept on listings that stay in the promoted feed.
	 *
	 * @return array[]
	 */
	public function promotion_values() {
		return [
			'promoted'      => [ '1' ],
			'kept in feed'  => [ '0' ],
		];
	}

	/**
	 * A duplicate starts unpromoted, like it starts unfeatured.
	 *
	 * @since 2.4.9
	 * @covers ::job_manager_duplicate_listing
	 * @dataProvider promotion_values
	 *
	 * @param string $promotion Promotion meta value on the original listing.
	 */
	public function test_duplicate_listing_does_not_copy_promotion( $promotion ) {
		$job_id = $this->factory->job_listing->create();
		update_post_meta( $job_id, '_promoted', $promotion );

		$duplicate_id = job_manager_duplicate_listing( $job_id );

		$this->assertNotEmpty( $duplicate_id );
		$this->assertFalse( metadata_exists( 'post', $duplicate_id, '_promoted' ) );
	}

	/**
	 * The promotion isn't copied even when a filter replaces the ignored keys.
	 *
	 * @since 2.4.9
	 * @covers ::job_manager_duplicate_listing
	 */
	public function test_duplicate_listing_does_not_copy_promotion_with_filtered_ignore_keys() {
		$job_id = $this->factory->job_listing->create();
		update_post_meta( $job_id, '_promoted', '1' );
		add_filter( 'job_manager_duplicate_listing_ignore_keys', '__return_empty_array' );

		$duplicate_id = job_manager_duplicate_listing( $job_id );

		remove_filter( 'job_manager_duplicate_listing_ignore_keys', '__return_empty_array' );
		$this->assertFalse( metadata_exists( 'post', $duplicate_id, '_promoted' ) );
	}

	/**
	 * A duplicate of a featured listing starts unfeatured, including its sort order.
	 *
	 * @since 2.4.9
	 * @covers ::job_manager_duplicate_listing
	 */
	public function test_duplicate_of_featured_listing_does_not_sort_as_featured() {
		$job_id = $this->factory->job_listing->create();
		update_post_meta( $job_id, '_featured', 1 );
		$this->assertSame( -1, get_post( $job_id )->menu_order, 'The original should sort as featured.' );

		$duplicate_id = job_manager_duplicate_listing( $job_id );

		$this->assertSame( 0, get_post( $duplicate_id )->menu_order );
	}

	/**
	 * Control: a duplicate keeps the listing's ordinary data.
	 *
	 * @since 2.4.9
	 * @covers ::job_manager_duplicate_listing
	 */
	public function test_duplicate_listing_copies_listing_data() {
		$job_id = $this->factory->job_listing->create();
		update_post_meta( $job_id, '_job_location', 'Montréal' );

		$duplicate_id = job_manager_duplicate_listing( $job_id );

		$this->assertSame( 'Montréal', get_post_meta( $duplicate_id, '_job_location', true ) );
	}

	/**
	 * A duplicate is a new, unedited listing: it doesn't inherit the original's edited
	 * timestamp or its scheduled publish date.
	 *
	 * @since 2.4.10
	 * @covers ::job_manager_duplicate_listing
	 */
	public function test_duplicate_listing_does_not_copy_edit_and_schedule_state() {
		$job_id = $this->factory->job_listing->create();
		update_post_meta( $job_id, '_job_edited', time() );
		update_post_meta( $job_id, '_job_schedule_listing', '2026-01-01' );

		$duplicate_id = job_manager_duplicate_listing( $job_id );

		$this->assertFalse( metadata_exists( 'post', $duplicate_id, '_job_edited' ) );
		$this->assertFalse( metadata_exists( 'post', $duplicate_id, '_job_schedule_listing' ) );
	}

	/**
	 * A listing posted on the lower bound day must be included.
	 *
	 * @since [version]
	 * @covers ::get_job_listings
	 */
	public function test_get_job_listings_posted_after_includes_boundary_day() {
		$in_range = $this->factory->job_listing->create( [ 'post_date' => '2022-08-01 09:00:00' ] );
		$this->factory->job_listing->create( [ 'post_date' => '2022-07-31 09:00:00' ] );

		$result = get_job_listings( [ 'posted_after' => '2022-08-01' ] );

		$this->assertEqualSets( [ $in_range ], wp_list_pluck( $result->posts, 'ID' ) );
	}

	/**
	 * A listing posted on the upper bound day must be included.
	 *
	 * @since [version]
	 * @covers ::get_job_listings
	 */
	public function test_get_job_listings_posted_before_includes_boundary_day() {
		$in_range = $this->factory->job_listing->create( [ 'post_date' => '2022-08-08 23:00:00' ] );
		$this->factory->job_listing->create( [ 'post_date' => '2022-08-09 01:00:00' ] );

		$result = get_job_listings( [ 'posted_before' => '2022-08-08' ] );

		$this->assertEqualSets( [ $in_range ], wp_list_pluck( $result->posts, 'ID' ) );
	}

	/**
	 * @since [version]
	 * @covers ::get_job_listings
	 */
	public function test_get_job_listings_date_range_returns_all_listings_between_bounds() {
		$before = $this->factory->job_listing->create( [ 'post_date' => '2022-07-31 23:59:59' ] );
		$first  = $this->factory->job_listing->create( [ 'post_date' => '2022-08-01 00:00:00' ] );
		$last   = $this->factory->job_listing->create( [ 'post_date' => '2022-08-08 23:59:59' ] );
		$after  = $this->factory->job_listing->create( [ 'post_date' => '2022-08-09 00:00:00' ] );

		$result = get_job_listings(
			[
				'posted_after'  => '2022-08-01',
				'posted_before' => '2022-08-08',
			]
		);

		$this->assertEqualSets( [ $first, $last ], wp_list_pluck( $result->posts, 'ID' ) );
		$this->assertNotContains( $before, wp_list_pluck( $result->posts, 'ID' ) );
		$this->assertNotContains( $after, wp_list_pluck( $result->posts, 'ID' ) );
	}

	/**
	 * Neither bound supplied means no filter, matching today's behavior.
	 *
	 * @since [version]
	 * @covers ::get_job_listings
	 */
	public function test_get_job_listings_no_date_range_is_not_filtered() {
		$this->factory->job_listing->create_many( 3 );

		$result = get_job_listings();

		$this->assertGreaterThanOrEqual( 3, $result->found_posts );
	}

	/**
	 * A malformed bound must fail closed instead of widening to the full listing set.
	 *
	 * @since [version]
	 * @covers ::get_job_listings
	 */
	public function test_get_job_listings_invalid_posted_after_returns_no_results() {
		$this->factory->job_listing->create_many( 3, [ 'post_date' => '2022-08-02 09:00:00' ] );

		$result = get_job_listings( [ 'posted_after' => 'abc' ] );

		$this->assertSame( 0, $result->found_posts );
	}

	/**
	 * A valid date in the wrong format is ambiguous and must fail closed.
	 *
	 * `08/01/2022` reads as August 1st or January 8th depending on locale, so the
	 * parser rejects it rather than guessing.
	 *
	 * @since [version]
	 * @covers ::get_job_listings
	 */
	public function test_get_job_listings_ambiguous_date_format_returns_no_results() {
		$this->factory->job_listing->create_many( 3, [ 'post_date' => '2022-08-02 09:00:00' ] );

		$result = get_job_listings( [ 'posted_before' => '08/01/2022' ] );

		$this->assertSame( 0, $result->found_posts );
	}

	/**
	 * An unparseable bound must not leak listings regardless of which bound is bad.
	 *
	 * @since [version]
	 * @covers ::get_job_listings
	 */
	public function test_get_job_listings_valid_after_with_invalid_before_returns_no_results() {
		$this->factory->job_listing->create_many( 3, [ 'post_date' => '2022-08-02 09:00:00' ] );

		$result = get_job_listings(
			[
				'posted_after'  => '2022-08-01',
				'posted_before' => 'not-a-date',
			]
		);

		$this->assertSame( 0, $result->found_posts );
	}

	/**
	 * Two different date ranges must not share a cached result.
	 *
	 * The date clause has to be part of the query args before the cache key is hashed,
	 * otherwise the second range would be served the first range's transient.
	 *
	 * @since [version]
	 * @covers ::get_job_listings
	 */
	public function test_get_job_listings_date_range_uses_distinct_cache_entries() {
		$this->enable_job_listing_cache();

		$july = $this->factory->job_listing->create( [ 'post_date' => '2022-07-15 09:00:00' ] );
		$aug  = $this->factory->job_listing->create( [ 'post_date' => '2022-08-15 09:00:00' ] );

		$july_result = get_job_listings(
			[
				'posted_after'  => '2022-07-01',
				'posted_before' => '2022-07-31',
			]
		);
		$aug_result  = get_job_listings(
			[
				'posted_after'  => '2022-08-01',
				'posted_before' => '2022-08-31',
			]
		);

		$this->assertEqualSets( [ $july ], wp_list_pluck( $july_result->posts, 'ID' ) );
		$this->assertEqualSets( [ $aug ], wp_list_pluck( $aug_result->posts, 'ID' ), 'A second date range must not reuse the first range\'s cached result.' );
	}

	/**
	 * @since [version]
	 * @covers ::_wpjm_parse_date_range
	 */
	public function test_parse_date_range_both_bounds() {
		$this->assertSame(
			[
				'after'     => '2022-08-01',
				'before'    => '2022-08-08',
				'inclusive' => true,
				'column'    => 'post_date',
			],
			_wpjm_parse_date_range( '2022-08-01', '2022-08-08' )
		);
	}

	/**
	 * @since [version]
	 * @covers ::_wpjm_parse_date_range
	 */
	public function test_parse_date_range_only_after() {
		$this->assertSame(
			[
				'after'     => '2022-08-01',
				'inclusive' => true,
				'column'    => 'post_date',
			],
			_wpjm_parse_date_range( '2022-08-01', '' )
		);
	}

	/**
	 * @since [version]
	 * @covers ::_wpjm_parse_date_range
	 */
	public function test_parse_date_range_no_bounds_returns_null() {
		$this->assertNull( _wpjm_parse_date_range( '', '' ) );
		$this->assertNull( _wpjm_parse_date_range( null, null ) );
	}

	/**
	 * @since [version]
	 * @covers ::_wpjm_parse_date_range
	 */
	public function test_parse_date_range_invalid_bound_returns_false() {
		$this->assertFalse( _wpjm_parse_date_range( 'abc', '' ) );
		$this->assertFalse( _wpjm_parse_date_range( '', 'abc' ) );
	}

	/**
	 * @since [version]
	 * @covers ::_wpjm_parse_date_bound
	 */
	public function test_parse_date_bound_accepts_iso_date() {
		$this->assertSame( '2022-08-01', _wpjm_parse_date_bound( '2022-08-01' ) );
	}

	/**
	 * @since [version]
	 * @covers ::_wpjm_parse_date_bound
	 */
	public function test_parse_date_bound_trims_whitespace() {
		$this->assertSame( '2022-08-01', _wpjm_parse_date_bound( '  2022-08-01  ' ) );
	}

	/**
	 * @since [version]
	 * @covers ::_wpjm_parse_date_bound
	 */
	public function test_parse_date_bound_empty_returns_null() {
		$this->assertNull( _wpjm_parse_date_bound( '' ) );
		$this->assertNull( _wpjm_parse_date_bound( null ) );
		$this->assertNull( _wpjm_parse_date_bound( '   ' ) );
	}

	/**
	 * @since [version]
	 * @covers ::_wpjm_parse_date_bound
	 */
	public function test_parse_date_bound_rejects_invalid_formats() {
		$this->assertFalse( _wpjm_parse_date_bound( 'abc' ) );
		$this->assertFalse( _wpjm_parse_date_bound( '08/01/2022' ) );
		$this->assertFalse( _wpjm_parse_date_bound( '2022-8-1' ) );
		$this->assertFalse( _wpjm_parse_date_bound( '2022-08-01 09:00:00' ) );
	}

	/**
	 * Impossible dates must be rejected rather than rolled over by the date parser.
	 *
	 * @since [version]
	 * @covers ::_wpjm_parse_date_bound
	 */
	public function test_parse_date_bound_rejects_impossible_dates() {
		$this->assertFalse( _wpjm_parse_date_bound( '2022-02-30' ) );
		$this->assertFalse( _wpjm_parse_date_bound( '2022-13-01' ) );
	}

	/**
	 * Array input is not a valid bound and must fail closed.
	 *
	 * @since [version]
	 * @covers ::_wpjm_parse_date_bound
	 */
	public function test_parse_date_bound_array_fails_closed() {
		$this->assertFalse( _wpjm_parse_date_bound( [ '2022-08-01' ] ) );
	}

	/**
	 * Array-shaped input must fail closed rather than showing the unfiltered listing set.
	 *
	 * @since [version]
	 * @covers ::get_job_listings
	 */
	public function test_get_job_listings_array_date_input_returns_no_results() {
		$this->factory->job_listing->create_many( 3, [ 'post_date' => '2022-08-02 09:00:00' ] );

		$result = get_job_listings( [ 'posted_after' => [ '2022-08-01' ] ] );

		$this->assertSame( 0, $result->found_posts );
	}
}
