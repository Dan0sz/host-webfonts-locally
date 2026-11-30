<?php
/**
 * @package OMGF integration test - Updates
 */

namespace OMGF\Tests\Integration\Admin;

use OMGF\Admin\Updates;
use OMGF\Tests\TestCase;

class UpdatesTest extends TestCase {
	/**
	 * Entries without a new version are only for the notice on the Plugins screen. They're never saved, and Site
	 * Health and the Updates page don't see them, even if an older version saved them.
	 *
	 * @see Updates::remove_notice_entries()
	 * @see Updates::maybe_add_to_update_list()
	 * @return void
	 */
	public function testNoticeEntriesArentSavedOrShownInSiteHealth() {
		global $pagenow;

		$updates = new Updates( [ '4027' => [ 'basename' => 'premium/premium.php' ] ], 'host-webfonts-local', 'omgf' );
		$entry   = function ( $basename, $new_version ) {
			return (object) [ 'plugin' => $basename, 'new_version' => $new_version ];
		};
		$stored  = (object) [
			'response' => [
				'premium/premium.php' => $entry( 'premium/premium.php', '' ),
				'other/other.php'     => $entry( 'other/other.php', '' ),
			],
		];
		$page    = $pagenow;

		try {
			$this->assertSame( [ 'other/other.php' ], array_keys( $updates->remove_notice_entries( clone $stored )->response ) );

			// A real update is kept.
			$update = (object) [ 'response' => [ 'premium/premium.php' => $entry( 'premium/premium.php', '1.0.1' ) ] ];

			$response = $updates->remove_notice_entries( $update )->response;

			$this->assertArrayHasKey( 'premium/premium.php', $response );
			$this->assertSame( '1.0.1', $response['premium/premium.php']->new_version );

			// Stored entries are removed in Site Health.
			$stored->response['premium/premium.php'] = $entry( 'premium/premium.php', '' );
			$pagenow                                 = 'site-health.php';

			$this->assertArrayNotHasKey( 'premium/premium.php', $updates->maybe_add_to_update_list( $stored )->response );

			// And on the Dashboard > Updates page.
			$stored->response['premium/premium.php'] = $entry( 'premium/premium.php', '' );
			$pagenow                                 = 'update-core.php';

			$this->assertArrayNotHasKey( 'premium/premium.php', $updates->maybe_add_to_update_list( $stored )->response );
			$this->assertFalse( $updates->remove_notice_entries( false ) );
		} finally {
			$pagenow = $page;

			remove_filter( 'all_plugins', [ $updates, 'maybe_display_premium_update_notice' ] );
			remove_filter( 'wp_get_update_data', [ $updates, 'maybe_add_update_count' ] );
			remove_filter( 'site_transient_update_plugins', [ $updates, 'maybe_add_to_update_list' ] );
			remove_filter( 'site_transient_update_plugins', [ $updates, 'force_update' ], PHP_INT_MAX );
			remove_filter( 'pre_set_site_transient_update_plugins', [ $updates, 'remove_notice_entries' ] );
		}
	}
}
