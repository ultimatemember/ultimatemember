<?php
/**
 * Restricted content lookups for query exclusion: which posts and terms are checked, the cache of the posts and
 * terms with restriction settings, and its invalidation.
 *
 * Note: UM()->access() caches results per request in static variables (by post ID, term ID, post type and
 * taxonomies). Every test uses new posts and terms, a post type and taxonomy of its own, and guests as visitors.
 * `wp_cache_flush()` stands for the next request: the cache is read from the database again.
 *
 * @package UM\Tests
 */

use um\core\Access;

/**
 * Class UM_Access_RestrictionCacheTest
 *
 * @group access
 */
class UM_Access_RestrictionCacheTest extends UM_UnitTestCase {

	/**
	 * Post type enabled for restriction, used by this test only.
	 *
	 * @var string
	 */
	private $post_type;

	/**
	 * Taxonomy of `$post_type` enabled for restriction, used by this test only.
	 *
	 * @var string
	 */
	private $taxonomy;

	public function set_up() {
		parent::set_up();

		$this->create_core_page( 'login' );

		$suffix          = substr( md5( $this->getName() . wp_rand() ), 0, 12 );
		$this->post_type = 'umt_' . $suffix;
		$this->taxonomy  = 'umtx_' . $suffix;
		register_post_type( $this->post_type, array( 'public' => true ) );
		register_taxonomy(
			$this->taxonomy,
			$this->post_type,
			array(
				'public'       => true,
				'hierarchical' => true,
			)
		);

		UM()->options()->update(
			'restricted_access_post_metabox',
			array(
				'post'           => 1,
				'page'           => 1,
				$this->post_type => 1,
			)
		);
		UM()->options()->update(
			'restricted_access_taxonomy_metabox',
			array(
				'category'      => 1,
				$this->taxonomy => 1,
			)
		);

		$this->act_as( 0 );
	}

	public function tear_down() {
		remove_all_filters( 'um_restriction_cache_enabled' );
		parent::tear_down();
	}

	/**
	 * Restriction settings as the metabox saves them: hidden from queries for everyone who isn't logged in.
	 *
	 * @param bool|string $on         "Restrict access to this content?" (the metabox saves a bool, older versions '1'/'0').
	 * @param string      $accessible "Who can access this content?": '0' everyone, '1' guests, '2' members.
	 *
	 * @return array
	 */
	private static function restriction( $on = true, $accessible = '2' ) {
		return array(
			'_um_custom_access_settings'   => $on,
			'_um_accessible'               => $accessible,
			'_um_noaccess_action'          => '0',
			'_um_access_hide_from_queries' => '1',
		);
	}

	/**
	 * @param array  $restriction Restriction settings, none if empty.
	 * @param string $post_type   Post type, the test's own if empty.
	 * @param array  $terms       Terms of the test's taxonomy.
	 * @param array  $postarr     Post data to add.
	 *
	 * @return int Post ID.
	 */
	private function create_post( array $restriction = array(), $post_type = '', array $terms = array(), array $postarr = array() ) {
		$post_id = self::factory()->post->create(
			array_merge(
				array(
					'post_type'   => $post_type ? $post_type : $this->post_type,
					'post_status' => 'publish',
				),
				$postarr
			)
		);

		if ( ! empty( $restriction ) ) {
			update_post_meta( $post_id, 'um_content_restriction', $restriction );
		}
		if ( ! empty( $terms ) ) {
			wp_set_object_terms( $post_id, $terms, $this->taxonomy );
		}

		return $post_id;
	}

	/**
	 * @param array $restriction Restriction settings, none if empty.
	 * @param array $args        Term data to add.
	 *
	 * @return int Term ID.
	 */
	private function create_term( array $restriction = array(), array $args = array() ) {
		$term_id = self::factory()->term->create( array_merge( array( 'taxonomy' => $this->taxonomy ), $args ) );

		if ( ! empty( $restriction ) ) {
			update_term_meta( $term_id, 'um_content_restriction', $restriction );
		}

		return $term_id;
	}

	/**
	 * @param string|string[] $post_types Post types, the test's own if empty.
	 *
	 * @return int[]
	 */
	private function candidates( $post_types = '' ) {
		return UM()->access()->get_restriction_candidates( $post_types ? $post_types : $this->post_type );
	}

	/**
	 * A restricted term, a term without settings, a post with own settings and posts in both terms.
	 *
	 * @return array
	 */
	private function create_fixture() {
		$fixture = array(
			'type'       => $this->post_type,
			'taxonomy'   => $this->taxonomy,
			'term'       => $this->create_term( self::restriction() ),
			'other_term' => $this->create_term(),
			'own'        => $this->create_post( self::restriction() ),
		);

		$fixture['termed'] = $this->create_post( array(), '', array( $fixture['term'] ) );
		$fixture['plain']  = $this->create_post( array(), '', array( $fixture['other_term'] ) );

		return $fixture;
	}

	/**
	 * Restricted terms are looked up among the terms with restriction settings only. The term meta query was nested
	 * one level too shallow, so it was ignored and every term of the restricted taxonomies was checked.
	 */
	public function test_restricted_terms_lookup_only_checks_terms_with_settings() {
		$restricted = $this->create_term( self::restriction() );
		$plain      = array(
			$this->create_term(),
			$this->create_term(),
		);

		$checked = array();
		$spy     = static function ( $is_restricted, $term_id ) use ( &$checked ) {
			$checked[] = (int) $term_id;
			return $is_restricted;
		};
		add_filter( 'um_is_restricted_term', $spy, 10, 2 );

		// Two taxonomies: a lookup of its own, not the one cached when the terms were created.
		$term_ids = get_terms(
			array(
				'taxonomy'   => array( $this->taxonomy, 'category' ),
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);

		remove_filter( 'um_is_restricted_term', $spy, 10 );

		$this->assertSame( array( $restricted ), $checked );
		$this->assertNotContains( $restricted, array_map( 'intval', $term_ids ) );
		foreach ( $plain as $term_id ) {
			$this->assertContains( $term_id, array_map( 'intval', $term_ids ) );
		}
	}

	/**
	 * Posts that can be restricted: own settings turned on, or a restricted term of their own.
	 *
	 * @group security
	 */
	public function test_candidates() {
		$other_type = 'umo_' . substr( md5( $this->getName() ), 0, 12 );
		register_post_type( $other_type, array( 'public' => true ) );
		register_taxonomy_for_object_type( $this->taxonomy, $other_type );

		$term        = $this->create_term( self::restriction() );
		$guests_term = $this->create_term( self::restriction( true, '1' ) );
		$plain_term  = $this->create_term();
		$child_term  = $this->create_term( array(), array( 'parent' => $term ) );

		$included = array(
			'own settings'                              => $this->create_post( self::restriction() ),
			'own settings, legacy format'               => $this->create_post( self::restriction( '1' ) ),
			'own settings, draft'                       => $this->create_post( self::restriction(), '', array(), array( 'post_status' => 'draft' ) ),
			'restricted term'                           => $this->create_post( array(), '', array( $term ) ),
			'restricted term, settings off'             => $this->create_post( self::restriction( false ), '', array( $term ) ),
			// The posts of a restricted term are listed for all post types of its taxonomy. Own settings of a post type
			// that isn't restricted are ignored by `get_post_privacy_settings()`, so the term restricts it.
			'restricted term, not restricted post type' => $this->create_post( self::restriction(), $other_type, array( $term ) ),
		);
		$excluded = array(
			'settings off'                           => $this->create_post( self::restriction( false ) ),
			'settings off, legacy format'            => $this->create_post( self::restriction( '0' ) ),
			'no settings'                            => $this->create_post(),
			'own settings, trashed'                  => $this->create_post( self::restriction(), '', array(), array( 'post_status' => 'trash' ) ),
			'own settings, not restricted post type' => $this->create_post( self::restriction(), $other_type ),
			'term open to guests'                    => $this->create_post( array(), '', array( $guests_term ) ),
			'term without settings'                  => $this->create_post( array(), '', array( $plain_term ) ),
			// `get_post_privacy_settings()` doesn't read the settings of parent terms.
			'child of a restricted term'             => $this->create_post( array(), '', array( $child_term ) ),
		);

		$candidates = $this->candidates();

		$this->assertEqualSets( array_values( $included ), $candidates );
		$this->assertEmpty( array_intersect( $excluded, $candidates ) );

		// All of them are restricted for guests.
		$this->assertEqualSets( array_values( $included ), UM()->access()->exclude_posts_array( true, $this->post_type ) );
	}

	/**
	 * Posts with restriction settings turned off are not checked one by one.
	 */
	public function test_posts_with_settings_off_are_not_checked() {
		$hidden = $this->create_post( self::restriction() );
		for ( $i = 0; $i < 3; $i++ ) {
			$this->create_post( self::restriction( false ) );
			$this->create_post();
		}

		$checked = array();
		$spy     = static function ( $is_restricted, $post_id ) use ( &$checked ) {
			$checked[] = (int) $post_id;
			return $is_restricted;
		};
		add_filter( 'um_is_restricted_post', $spy, 10, 2 );

		$exclude = UM()->access()->exclude_posts_array( false, $this->post_type );

		remove_filter( 'um_is_restricted_post', $spy, 10 );

		$this->assertSame( array( $hidden ), $checked );
		$this->assertSame( array( $hidden ), $exclude );
	}

	/**
	 * The number of queries for the hidden posts doesn't grow with the number of restricted posts.
	 */
	public function test_query_count_does_not_depend_on_number_of_restricted_posts() {
		global $wpdb;

		add_filter( 'um_restriction_cache_enabled', '__return_false' );

		$queries = array();
		foreach ( array( 2, 20 ) as $count ) {
			$post_type = 'umq' . $count . '_' . substr( md5( $this->getName() ), 0, 10 );
			register_post_type( $post_type, array( 'public' => true ) );
			$restricted               = UM()->options()->get( 'restricted_access_post_metabox' );
			$restricted[ $post_type ] = 1;
			UM()->options()->update( 'restricted_access_post_metabox', $restricted );

			$hidden = array();
			for ( $i = 0; $i < $count; $i++ ) {
				$hidden[] = $this->create_post( self::restriction(), $post_type );
			}
			wp_cache_flush();

			$before = $wpdb->num_queries;
			$this->assertEqualSets( $hidden, UM()->access()->exclude_posts_array( false, $post_type ) );
			$queries[ $count ] = $wpdb->num_queries - $before;
		}

		$this->assertSame( $queries[2], $queries[20] );
	}

	/**
	 * The lists of posts and terms with settings are cached between requests, until the cache is flushed.
	 */
	public function test_candidates_are_cached_until_flushed() {
		global $wpdb;

		$f = $this->create_fixture();
		$this->assertEqualSets( array( $f['own'], $f['termed'] ), $this->candidates() );

		// Changes that skip the WordPress API, and so the cache flush.
		$wpdb->delete(
			$wpdb->postmeta,
			array(
				'post_id'  => $f['own'],
				'meta_key' => 'um_content_restriction', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key
			)
		);
		$wpdb->delete( $wpdb->term_relationships, array( 'object_id' => $f['termed'] ) );
		wp_cache_flush();

		$this->assertEqualSets( array( $f['own'], $f['termed'] ), $this->candidates() );

		UM()->access()->flush_restriction_cache();

		$this->assertSame( array(), $this->candidates() );
	}

	public function test_cache_can_be_turned_off() {
		global $wpdb;

		add_filter( 'um_restriction_cache_enabled', '__return_false' );

		$f = $this->create_fixture();
		$this->assertEqualSets( array( $f['own'], $f['termed'] ), $this->candidates() );
		$this->assertFalse( get_transient( Access::RESTRICTION_CACHE ) );

		$wpdb->delete( $wpdb->term_relationships, array( 'object_id' => $f['termed'] ) );
		wp_cache_flush();

		$this->assertEqualSets( array( $f['own'] ), $this->candidates() );
	}

	/**
	 * @return array[]
	 */
	public function data_changes() {
		return array(
			'post restriction turned off'           => array(
				static function ( array $f ) {
					update_post_meta( $f['own'], 'um_content_restriction', self::restriction( false ) );
				},
				array( 'termed' ),
			),
			'post restriction deleted'              => array(
				static function ( array $f ) {
					delete_post_meta( $f['own'], 'um_content_restriction' );
				},
				array( 'termed' ),
			),
			'post restriction turned on'            => array(
				static function ( array $f ) {
					update_post_meta( $f['plain'], 'um_content_restriction', self::restriction() );
				},
				array( 'own', 'termed', 'plain' ),
			),
			'post added to the restricted term'     => array(
				static function ( array $f ) {
					wp_add_object_terms( $f['plain'], $f['term'], $f['taxonomy'] );
				},
				array( 'own', 'termed', 'plain' ),
			),
			'post moved to the restricted term'     => array(
				static function ( array $f ) {
					wp_set_object_terms( $f['plain'], array( $f['term'] ), $f['taxonomy'] );
				},
				array( 'own', 'termed', 'plain' ),
			),
			'post removed from the restricted term' => array(
				static function ( array $f ) {
					wp_remove_object_terms( $f['termed'], $f['term'], $f['taxonomy'] );
				},
				array( 'own' ),
			),
			'post moved to another term'            => array(
				static function ( array $f ) {
					wp_set_object_terms( $f['termed'], array( $f['other_term'] ), $f['taxonomy'] );
				},
				array( 'own' ),
			),
			'term restriction deleted'              => array(
				static function ( array $f ) {
					delete_term_meta( $f['term'], 'um_content_restriction' );
				},
				array( 'own' ),
			),
			'term restriction added'                => array(
				static function ( array $f ) {
					update_term_meta( $f['other_term'], 'um_content_restriction', self::restriction() );
				},
				array( 'own', 'termed', 'plain' ),
			),
			'term deleted'                          => array(
				static function ( array $f ) {
					wp_delete_term( $f['term'], $f['taxonomy'] );
				},
				array( 'own' ),
			),
			'post deleted'                          => array(
				static function ( array $f ) {
					wp_delete_post( $f['own'], true );
				},
				array( 'termed' ),
			),
			'post trashed'                          => array(
				static function ( array $f ) {
					wp_trash_post( $f['own'] );
				},
				array( 'termed' ),
			),
			'post type changed'                     => array(
				static function ( array $f ) {
					set_post_type( $f['own'], 'page' );
				},
				array( 'termed' ),
			),
			'post type not restricted any more'     => array(
				static function ( array $f ) {
					$post_types = UM()->options()->get( 'restricted_access_post_metabox' );
					unset( $post_types[ $f['type'] ] );
					UM()->options()->update( 'restricted_access_post_metabox', $post_types );
				},
				array( 'termed' ),
			),
			'taxonomy not restricted any more'      => array(
				static function ( array $f ) {
					$taxonomies = UM()->options()->get( 'restricted_access_taxonomy_metabox' );
					unset( $taxonomies[ $f['taxonomy'] ] );
					UM()->options()->update( 'restricted_access_taxonomy_metabox', $taxonomies );
				},
				array( 'own' ),
			),
			'post added while the taxonomy was not restricted' => array(
				static function ( array $f ) {
					$taxonomies = UM()->options()->get( 'restricted_access_taxonomy_metabox' );
					UM()->options()->update( 'restricted_access_taxonomy_metabox', array_diff_key( $taxonomies, array( $f['taxonomy'] => 1 ) ) );
					wp_add_object_terms( $f['plain'], $f['term'], $f['taxonomy'] );
					UM()->options()->update( 'restricted_access_taxonomy_metabox', $taxonomies );
				},
				array( 'own', 'termed', 'plain' ),
			),
		);
	}

	/**
	 * Changes through the WordPress API are seen on the next request.
	 *
	 * @group security
	 * @dataProvider data_changes
	 *
	 * @param callable $change   Change to make.
	 * @param string[] $expected Posts of the fixture that can be restricted after the change.
	 */
	public function test_changes_are_seen_on_the_next_request( $change, array $expected ) {
		$f = $this->create_fixture();
		$this->assertEqualSets( array( $f['own'], $f['termed'] ), $this->candidates() );

		$change( $f );
		wp_cache_flush();

		$this->assertEqualSets( array_values( array_intersect_key( $f, array_flip( $expected ) ) ), $this->candidates() );
	}

	/**
	 * Terms without restriction settings, and taxonomies that aren't restricted, don't flush the cache.
	 */
	public function test_unrelated_term_changes_keep_the_cache() {
		$f       = $this->create_fixture();
		$version = get_option( Access::RESTRICTION_CACHE_VERSION );

		wp_set_object_terms( $f['plain'], array( $this->create_term() ), $f['taxonomy'] );
		wp_set_object_terms( $f['own'], array( self::factory()->category->create() ), 'category' );
		wp_set_object_terms( $this->create_post(), array( 'a-tag' ), 'post_tag' );

		$this->assertSame( $version, get_option( Access::RESTRICTION_CACHE_VERSION ) );
	}
}
