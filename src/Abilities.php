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

namespace OMGF;

use OMGF\Admin\Dashboard;
use OMGF\Admin\ImportExport;
use OMGF\Admin\Settings;
use OMGF\Admin\StylesheetCache;
use OMGF\Helper as OMGF;

/**
 * Registers OMGF's abilities with the Abilities API (WordPress 6.9 and up), so e.g. AI clients connected through the
 * MCP Adapter can read OMGF's status and settings and refresh its cache.
 *
 * The abilities aren't shown to clients (REST API, MCP) unless the omgf_abilities_public filter returns true.
 */
class Abilities {
	const CATEGORY = 'omgf';

	/**
	 * Build class.
	 */
	public function __construct() {
		add_action( 'wp_abilities_api_categories_init', [ $this, 'register_category' ] );
		add_action( 'wp_abilities_api_init', [ $this, 'register' ] );
	}

	/**
	 * @action wp_abilities_api_categories_init
	 *
	 * @return void
	 */
	public function register_category() {
		wp_register_ability_category(
			self::CATEGORY,
			[
				'label'       => apply_filters( 'omgf_settings_page_title', 'OMGF' ),
				'description' => __( 'Abilities that report on or configure how Google Fonts are hosted locally.', 'host-webfonts-local' ),
			]
		);
	}

	/**
	 * @action wp_abilities_api_init
	 *
	 * @return void
	 */
	public function register() {
		wp_register_ability(
			'omgf/get-status',
			[
				'label'               => __( 'Get OMGF status', 'host-webfonts-local' ),
				'description'         => __(
					'Returns what the OMGF Dashboard shows: whether Save & Optimize ran and found Google Fonts, whether Test Mode is enabled, the cache status of each optimized stylesheet, font files that couldn\'t be downloaded, and potential issues in the site\'s configuration.',
					'host-webfonts-local'
				),
				'category'            => self::CATEGORY,
				'input_schema'        => $this->get_empty_input_schema(),
				'output_schema'       => $this->get_status_schema(),
				'execute_callback'    => [ $this, 'get_status' ],
				'permission_callback' => [ $this, 'get_permission' ],
				'meta'                => $this->get_meta( true, false, true ),
			]
		);

		wp_register_ability(
			'omgf/get-settings',
			[
				'label'               => __( 'Get OMGF settings', 'host-webfonts-local' ),
				'description'         => __(
					'Returns OMGF\'s settings (and those of active add-ons, e.g. OMGF Pro) in the same format as the settings export in Settings › OMGF.',
					'host-webfonts-local'
				),
				'category'            => self::CATEGORY,
				'input_schema'        => [
					'type'                 => 'object',
					'properties'           => [
						'include_fonts' => [
							'type'        => 'boolean',
							'description' => __(
								'Also return the detected stylesheets and their per-font settings, e.g. which fonts are preloaded or unloaded.',
								'host-webfonts-local'
							),
							'default'     => false,
						],
					],
					'additionalProperties' => false,
					'default'              => [],
				],
				'output_schema'       => [
					'type'       => 'object',
					'properties' => [
						'plugin'  => [ 'type' => 'string' ],
						'format'  => [ 'type' => 'integer' ],
						'meta'    => [ 'type' => 'object' ],
						'options' => [ 'type' => 'object' ],
					],
				],
				'execute_callback'    => [ $this, 'get_settings' ],
				'permission_callback' => [ $this, 'get_permission' ],
				'meta'                => $this->get_meta( true, false, true ),
			]
		);

		wp_register_ability(
			'omgf/refresh-cache',
			[
				'label'               => __( 'Refresh OMGF cache', 'host-webfonts-local' ),
				'description'         => __(
					'Deletes OMGF\'s cached stylesheets and font files, but keeps all settings. Each stylesheet is generated again the next time a page containing it is visited. Use this after changing settings, when the status reports a stale cache.',
					'host-webfonts-local'
				),
				'category'            => self::CATEGORY,
				'input_schema'        => $this->get_empty_input_schema(),
				'output_schema'       => [
					'type'       => 'object',
					'properties' => [
						'refreshed' => [ 'type' => 'boolean' ],
					],
				],
				'execute_callback'    => [ $this, 'refresh_cache' ],
				'permission_callback' => [ $this, 'get_permission' ],
				'meta'                => $this->get_meta( false, false, true ),
			]
		);
	}

	/**
	 * Accepts no input. The default lets clients that always send an (empty) object call the ability, too.
	 *
	 * @return array
	 */
	private function get_empty_input_schema() {
		return [
			'type'                 => 'object',
			'properties'           => [],
			'additionalProperties' => false,
			'default'              => [],
		];
	}

	/**
	 * @return array
	 */
	private function get_status_schema() {
		return [
			'type'       => 'object',
			'properties' => [
				'optimization'         => [
					'type'        => 'string',
					'enum'        => [ 'not-run', 'failed', 'succeeded' ],
					'description' => __(
						'not-run: Save & Optimize hasn\'t run yet. failed: it ran, but no Google Fonts were found on the homepage. succeeded: Google Fonts were found and are hosted locally.',
						'host-webfonts-local'
					),
				],
				'test_mode'            => [
					'type'        => 'boolean',
					'description' => __(
						'When enabled, optimizations are only visible to administrators and visitors who add ?omgf=1 to the URL.',
						'host-webfonts-local'
					),
				],
				'cache_is_stale'       => [
					'type'        => 'boolean',
					'description' => __( 'Settings were changed after the stylesheets were cached. Refresh the cache to apply them.', 'host-webfonts-local' ),
				],
				'stylesheets'          => [
					'type'  => 'array',
					'items' => [
						'type'       => 'object',
						'properties' => [
							'handle' => [ 'type' => 'string' ],
							'path'   => [ 'type' => 'string' ],
							'status' => [
								'type'        => 'string',
								'enum'        => [ 'found', 'unloaded', 'stale', 'not-found' ],
								'description' => __(
									'found: the stylesheet is cached. unloaded: it\'s cached, but not loaded in the frontend. stale: it doesn\'t reflect the current settings. not-found: it\'s generated the next time the page it was found on is visited.',
									'host-webfonts-local'
								),
							],
						],
					],
				],
				'download_failures'    => [
					'type'  => 'array',
					'items' => [
						'type'       => 'object',
						'properties' => [
							'url'     => [ 'type' => 'string' ],
							'message' => [ 'type' => 'string' ],
						],
					],
				],
				'warnings'             => [
					'type'        => 'array',
					'description' => __( 'Potential issues in the site\'s configuration.', 'host-webfonts-local' ),
					'items'       => [
						'type'       => 'object',
						'properties' => [
							'id'      => [ 'type' => 'string' ],
							'message' => [ 'type' => 'string' ],
						],
					],
				],
				'google_fonts_checker' => [
					'type'        => 'array',
					'description' => __( 'Pages on which Google Fonts were found that OMGF couldn\'t optimize automatically.', 'host-webfonts-local' ),
					'items'       => [
						'type'       => 'object',
						'properties' => [
							'path' => [ 'type' => 'string' ],
							'urls' => [
								'type'  => 'array',
								'items' => [ 'type' => 'string' ],
							],
						],
					],
				],
			],
		];
	}

	/**
	 * @param bool $readonly
	 * @param bool $destructive
	 * @param bool $idempotent
	 *
	 * @return array
	 */
	private function get_meta( $readonly, $destructive, $idempotent ) {
		/**
		 * @filter omgf_abilities_public Whether OMGF's abilities are shown to clients, e.g. the REST API and the MCP Adapter.
		 */
		$public = (bool) apply_filters( 'omgf_abilities_public', false );

		return [
			'annotations'  => [
				'readonly'    => $readonly,
				'destructive' => $destructive,
				'idempotent'  => $idempotent,
			],
			'public'       => $public,
			'show_in_rest' => $public,
			'mcp'          => [
				'public' => $public,
			],
		];
	}

	/**
	 * @return bool
	 */
	public function get_permission() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * @return array
	 */
	public function get_status() {
		$is_stale    = (bool) OMGF::get_option( Settings::OMGF_FLAG_CACHE_IS_STALE );
		$stylesheets = [];

		foreach ( StylesheetCache::get_stylesheets( $is_stale ) as $handle => $stylesheet ) {
			$stylesheets[] = [
				'handle' => (string) $handle,
				'path'   => $stylesheet['path'],
				'status' => $stylesheet['status'],
			];
		}

		$download_failures = [];

		foreach ( Download::get_failures() as $url => $failure ) {
			$download_failures[] = [
				'url'     => (string) $url,
				'message' => Download::get_failure_message( $failure['reason'] ),
			];
		}

		$warnings             = Dashboard::get_warnings();
		$google_fonts_checker = [];

		foreach ( $warnings['google_fonts_checker'] ?? [] as $path => $urls ) {
			$google_fonts_checker[] = [
				'path' => (string) $path,
				'urls' => array_values( array_map( 'strval', (array) $urls ) ),
			];
		}

		unset( $warnings['google_fonts_checker'] );

		$warnings = array_map(
			function ( $warning_id ) {
				return [
					'id'      => $warning_id,
					'message' => wp_strip_all_tags( Dashboard::get_warning_message( $warning_id ) ),
				];
			},
			array_values( $warnings )
		);

		if ( OMGF::optimize_succeeded() ) {
			$optimization = 'succeeded';
		} elseif ( OMGF::optimize_failed() ) {
			$optimization = 'failed';
		} else {
			$optimization = 'not-run';
		}

		return [
			'optimization'         => $optimization,
			'test_mode'            => ! empty( OMGF::get_option( Settings::OMGF_OPTIMIZE_SETTING_TEST_MODE ) ),
			'cache_is_stale'       => $is_stale,
			'stylesheets'          => $stylesheets,
			'download_failures'    => $download_failures,
			'warnings'             => $warnings,
			'google_fonts_checker' => $google_fonts_checker,
		];
	}

	/**
	 * @param array $input
	 *
	 * @return array
	 */
	public function get_settings( $input = [] ) {
		return ImportExport::export( ! empty( $input['include_fonts'] ) );
	}

	/**
	 * @return array|\WP_Error
	 * @throws \ReflectionException
	 */
	public function refresh_cache() {
		if ( ! StylesheetCache::refresh() ) {
			return new \WP_Error(
				'omgf_refresh_cache_failed',
				sprintf(
					/* translators: %s is a directory, e.g. wp-content/uploads/omgf */
					__( 'Not all cached files could be deleted. Check the file permissions of %s.', 'host-webfonts-local' ),
					str_replace( ABSPATH, '', OMGF_UPLOAD_DIR )
				)
			);
		}

		return [ 'refreshed' => true ];
	}
}
