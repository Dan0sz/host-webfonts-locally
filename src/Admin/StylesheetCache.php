<?php
/* * * * * * * * * * * * * * * * * * * * *
*
*  ██████╗ ███╗   ███╗ ██████╗ ███████╗
* ██╔═══██╗████╗ ████║██╔════╝ ██╔════╝
* ██║   ██║██╔████╔██║██║  ███╗█████╗
* ██║   ██║██║╚██╔╝██║██║   ██║██╔══╝
* ╚██████╔╝██║ ╚═╝ ██║╚██████╔╝██║
*  ╚═════╝ ╚═╝     ╚═╝ ╚═════╝ ╚═╝
*
* @package  : OMGF
* @author   : Daan van den Bergh
* @copyright: © 2026 Daan van den Bergh
* @url      : https://daan.dev
* * * * * * * * * * * * * * * * * * * */

namespace OMGF\Admin;

use OMGF\Helper as OMGF;

class StylesheetCache {
	/**
	 * The optimized stylesheets and their cache status.
	 *
	 * @param bool $is_stale Whether the cache is marked as stale.
	 *
	 * @return array [ handle => [ 'cache_key' => string, 'path' => string, 'downloaded' => bool, 'unloaded' => bool, 'status' => found|unloaded|stale|not-found ] ]
	 */
	public static function get_stylesheets( $is_stale ) {
		$unloaded_stylesheets = OMGF::unloaded_stylesheets();
		$stylesheets          = [];

		foreach ( array_keys( OMGF::admin_optimized_fonts() ) as $handle ) {
			$cache_key  = OMGF::get_cache_key( $handle ) ?: $handle;
			$unloaded   = in_array( $handle, $unloaded_stylesheets );
			$downloaded = file_exists( OMGF_UPLOAD_DIR . "/$cache_key/$cache_key.css" );

			if ( $is_stale ) {
				$status = 'stale';
			} elseif ( $unloaded ) {
				$status = 'unloaded';
			} elseif ( $downloaded ) {
				$status = 'found';
			} else {
				$status = 'not-found';
			}

			$stylesheets[ $handle ] = [
				'cache_key'  => $cache_key,
				'path'       => str_replace( ABSPATH, '', OMGF_UPLOAD_DIR . "/$cache_key" ),
				'downloaded' => $downloaded,
				'unloaded'   => $unloaded,
				'status'     => $status,
			];
		}

		return $stylesheets;
	}

	/**
	 * Deletes the cached stylesheets and fonts, but keeps the settings. The stylesheets are generated again the next
	 * time a page containing them is requested.
	 *
	 * @return void
	 * @throws \ReflectionException
	 */
	public static function refresh() {
		add_filter(
			'omgf_clean_up_instructions',
			function () {
				return [
					'init'    => Settings::OMGF_ADMIN_PAGE,
					'exclude' => [],
					'queue'   => [
						Settings::OMGF_FLAG_CACHE_IS_STALE,
					],
				];
			}
		);

		OMGF::flush_cache();

		delete_option( Settings::OMGF_FLAG_CACHE_IS_STALE );
	}
}
