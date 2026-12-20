<?php
/**
 * @package OMGF integration tests
 */

namespace OMGF\Tests\Integration;

use OMGF\Abilities;
use OMGF\Admin\Settings;
use OMGF\Download;
use OMGF\Helper as OMGF;
use OMGF\Tests\TestCase;

class AbilitiesTest extends TestCase {
	/** @var int */
	private $admin_id;

	public function setUp(): void {
		parent::setUp();

		if ( ! function_exists( 'wp_register_ability' ) ) {
			$this->markTestSkipped( 'The Abilities API requires WordPress 6.9 or higher.' );
		}

		$user = get_user_by( 'login', 'admin' );

		$this->admin_id = $user ? $user->ID : wp_insert_user(
			[
				'user_login' => 'admin',
				'user_pass'  => 'password',
				'role'       => 'administrator',
			]
		);
	}

	/**
	 * The abilities are registered, but not shown to clients (REST API, MCP) by default.
	 */
	public function testRegister() {
		foreach ( [ 'omgf/get-status', 'omgf/get-settings', 'omgf/refresh-cache' ] as $name ) {
			$ability = wp_get_ability( $name );

			$this->assertNotNull( $ability, $name );
			$this->assertSame( 'omgf', $ability->get_category() );
			$this->assertFalse( $ability->get_meta_item( 'show_in_rest' ) );
			$this->assertFalse( $ability->get_meta_item( 'mcp' )['public'] );
		}

		$this->assertTrue( wp_get_ability( 'omgf/get-status' )->get_meta_item( 'annotations' )['readonly'] );
		$this->assertFalse( wp_get_ability( 'omgf/refresh-cache' )->get_meta_item( 'annotations' )['readonly'] );
	}

	/**
	 * The omgf_abilities_public filter shows the abilities to clients.
	 */
	public function testGetMetaPublic() {
		add_filter( 'omgf_abilities_public', '__return_true' );

		$method = new \ReflectionMethod( Abilities::class, 'get_meta' );
		$method->setAccessible( true );
		$meta = $method->invoke( new Abilities(), true, false, true );

		remove_filter( 'omgf_abilities_public', '__return_true' );

		$this->assertTrue( $meta['public'] );
		$this->assertTrue( $meta['show_in_rest'] );
		$this->assertTrue( $meta['mcp']['public'] );
	}

	/**
	 * Only administrators may execute the abilities.
	 */
	public function testPermission() {
		foreach ( [ 'omgf/get-status', 'omgf/get-settings', 'omgf/refresh-cache' ] as $name ) {
			wp_set_current_user( 0 );

			$result = wp_get_ability( $name )->execute();

			$this->assertInstanceOf( \WP_Error::class, $result, $name );
			$this->assertSame( 'ability_invalid_permissions', $result->get_error_code(), $name );
		}

		$editor = wp_insert_user(
			[
				'user_login' => 'omgf-abilities-editor',
				'user_pass'  => 'password',
				'role'       => 'editor',
			]
		);

		wp_set_current_user( $editor );

		$this->assertInstanceOf( \WP_Error::class, wp_get_ability( 'omgf/get-settings' )->execute() );

		wp_delete_user( $editor );
	}

	/**
	 * get-status returns the Dashboard's data, and matches its output schema (or execute() would return a WP_Error).
	 */
	public function testGetStatus() {
		wp_set_current_user( $this->admin_id );

		$optimized_fonts = function () {
			return [ 'omgf-abilities-test' => [], 'omgf-abilities-unloaded' => [] ];
		};
		$unloaded        = function () {
			return [ 'omgf-abilities-unloaded' ];
		};

		add_filter( 'omgf_filter_admin_optimized_fonts', $optimized_fonts );
		add_filter( 'omgf_filter_unloaded_stylesheets', $unloaded );
		OMGF::update_option( Settings::OMGF_OPTIMIZE_SETTING_TEST_MODE, 'on' );
		OMGF::update_option( Settings::OMGF_FLAG_OPTIMIZE_HAS_RUN, true );
		update_option( Settings::OMGF_DB_DOWNLOAD_FAILURES, [ 'https://fonts.example/x.woff2' => [ 'reason' => Download::FAILURE_INVALID, 'time' => time() ] ], false );
		update_option( Settings::OMGF_DB_GOOGLE_FONTS_CHECKER_RESULTS, [ '/contact/' => [ 'https://fonts.googleapis.com/css?family=Lato' ] ] );

		try {
			$status = wp_get_ability( 'omgf/get-status' )->execute( [] );

			$this->assertIsArray( $status );
			$this->assertSame( 'succeeded', $status['optimization'] );
			$this->assertTrue( $status['test_mode'] );
			$this->assertFalse( $status['cache_is_stale'] );
			$this->assertSame( [ 'omgf-abilities-test', 'not-found' ], [ $status['stylesheets'][0]['handle'], $status['stylesheets'][0]['status'] ] );
			$this->assertSame( 'unloaded', $status['stylesheets'][1]['status'] );
			$this->assertSame( 'https://fonts.example/x.woff2', $status['download_failures'][0]['url'] );
			$this->assertSame( Download::get_failure_message( Download::FAILURE_INVALID ), $status['download_failures'][0]['message'] );
			$this->assertSame( [ [ 'path' => '/contact/', 'urls' => [ 'https://fonts.googleapis.com/css?family=Lato' ] ] ], $status['google_fonts_checker'] );

			foreach ( $status['warnings'] as $warning ) {
				$this->assertNotSame( '', $warning['message'] );
				$this->assertSame( wp_strip_all_tags( $warning['message'] ), $warning['message'] );
			}

			// A stale cache marks every stylesheet as stale, without forgetting which ones are unloaded.
			OMGF::update_option( Settings::OMGF_FLAG_CACHE_IS_STALE, true );

			$status = wp_get_ability( 'omgf/get-status' )->execute();

			$this->assertTrue( $status['cache_is_stale'] );
			$this->assertSame( [ 'stale', 'stale' ], array_column( $status['stylesheets'], 'status' ) );

			// No stylesheets after Save & Optimize ran means no Google Fonts were found.
			remove_filter( 'omgf_filter_admin_optimized_fonts', $optimized_fonts );
			add_filter( 'omgf_filter_admin_optimized_fonts', '__return_empty_array' );

			$this->assertSame( 'failed', wp_get_ability( 'omgf/get-status' )->execute()['optimization'] );
		} finally {
			remove_filter( 'omgf_filter_admin_optimized_fonts', $optimized_fonts );
			remove_filter( 'omgf_filter_admin_optimized_fonts', '__return_empty_array' );
			remove_filter( 'omgf_filter_unloaded_stylesheets', $unloaded );
			OMGF::delete_option( Settings::OMGF_OPTIMIZE_SETTING_TEST_MODE );
			OMGF::delete_option( Settings::OMGF_FLAG_OPTIMIZE_HAS_RUN );
			OMGF::delete_option( Settings::OMGF_FLAG_CACHE_IS_STALE );
			delete_option( Settings::OMGF_DB_DOWNLOAD_FAILURES );
			delete_option( Settings::OMGF_DB_GOOGLE_FONTS_CHECKER_RESULTS );
		}
	}

	/**
	 * get-settings returns the settings export, with the Optimize Local Fonts data only when asked for.
	 */
	public function testGetSettings() {
		wp_set_current_user( $this->admin_id );

		$settings = wp_get_ability( 'omgf/get-settings' )->execute();

		$this->assertSame( 'omgf', $settings['plugin'] );
		$this->assertArrayHasKey( 'omgf_settings', $settings['options'] );
		$this->assertFalse( $settings['meta']['includes_fonts'] );
		$this->assertArrayNotHasKey( Settings::OMGF_OPTIMIZE_SETTING_PRELOAD_FONTS, $settings['options'] );

		$settings = wp_get_ability( 'omgf/get-settings' )->execute( [ 'include_fonts' => true ] );

		$this->assertTrue( $settings['meta']['includes_fonts'] );
		$this->assertArrayHasKey( Settings::OMGF_OPTIMIZE_SETTING_PRELOAD_FONTS, $settings['options'] );

		$this->assertInstanceOf( \WP_Error::class, wp_get_ability( 'omgf/get-settings' )->execute( [ 'unknown' => true ] ) );
	}

	/**
	 * refresh-cache deletes the cached files and the stale cache flag, but keeps the settings.
	 */
	public function testRefreshCache() {
		wp_set_current_user( $this->admin_id );

		$dir = OMGF_UPLOAD_DIR . '/omgf-abilities-test';

		wp_mkdir_p( $dir );
		file_put_contents( "$dir/omgf-abilities-test.css", 'body {}' );
		OMGF::update_option( Settings::OMGF_FLAG_CACHE_IS_STALE, true );
		OMGF::update_option( Settings::OMGF_OPTIMIZE_SETTING_TEST_MODE, 'on' );

		try {
			$this->assertSame( [ 'refreshed' => true ], wp_get_ability( 'omgf/refresh-cache' )->execute() );
			$this->assertFileDoesNotExist( "$dir/omgf-abilities-test.css" );
			$this->assertEmpty( OMGF::get_option( Settings::OMGF_FLAG_CACHE_IS_STALE ) );
			$this->assertSame( 'on', OMGF::get_option( Settings::OMGF_OPTIMIZE_SETTING_TEST_MODE ) );
		} finally {
			OMGF::delete_option( Settings::OMGF_OPTIMIZE_SETTING_TEST_MODE );
			OMGF::delete_option( Settings::OMGF_FLAG_CACHE_IS_STALE );
		}
	}

	/**
	 * Entries add-ons exclude are kept and don't count as failed deletions. Entries which couldn't be deleted keep the
	 * cache marked as stale and return an error.
	 */
	public function testRefreshCacheFailed() {
		wp_set_current_user( $this->admin_id );

		$kept     = OMGF_UPLOAD_DIR . '/omgf-abilities-kept';
		$exclude  = function ( $instructions ) use ( $kept ) {
			$instructions['exclude'][] = $kept;

			return $instructions;
		};
		$no_flush = function () {
			wp_mkdir_p( OMGF_UPLOAD_DIR . '/omgf-abilities-test' );
		};

		wp_mkdir_p( $kept );
		// The default priority, like Additional Fonts uses.
		add_filter( 'omgf_clean_up_instructions', $exclude );

		try {
			$this->assertSame( [ 'refreshed' => true ], wp_get_ability( 'omgf/refresh-cache' )->execute() );
			$this->assertDirectoryExists( $kept );

			// The refresh's instructions don't stick around for later flushes.
			$instructions = [ 'init' => 'test', 'exclude' => [], 'queue' => [ 'test' ] ];

			remove_filter( 'omgf_clean_up_instructions', $exclude );
			$this->assertSame( $instructions, apply_filters( 'omgf_clean_up_instructions', $instructions ) );

			// Recreating an entry after the clean up simulates an entry which couldn't be deleted.
			add_action( 'omgf_after_clean_up', $no_flush );
			remove_filter( 'omgf_clean_up_instructions', $exclude );

			$result = wp_get_ability( 'omgf/refresh-cache' )->execute();

			$this->assertInstanceOf( \WP_Error::class, $result );
			$this->assertSame( 'omgf_refresh_cache_failed', $result->get_error_code() );
			$this->assertNotEmpty( OMGF::get_option( Settings::OMGF_FLAG_CACHE_IS_STALE ) );
		} finally {
			remove_filter( 'omgf_clean_up_instructions', $exclude );
			remove_action( 'omgf_after_clean_up', $no_flush );
			OMGF::delete( OMGF_UPLOAD_DIR . '/omgf-abilities-test' );
			OMGF::delete( OMGF_UPLOAD_DIR . '/omgf-abilities-kept' );
			OMGF::delete_option( Settings::OMGF_FLAG_CACHE_IS_STALE );
		}
	}
}
