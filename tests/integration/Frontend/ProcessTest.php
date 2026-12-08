<?php
/**
 * Process Tests
 * @package OMGF
 * @author  Daan van den Bergh
 */

namespace OMGF\Tests\Integration\Frontend;

use OMGF\Admin\Settings;
use OMGF\Frontend\Filters;
use OMGF\Frontend\Process;
use OMGF\Helper as OMGF;
use OMGF\Tests\TestCase;

class ProcessTest extends TestCase {

	/**
	 * Unload settings use the sanitized handle and remove the entire original link without HTTP requests.
	 *
	 * @see Process::build_search_replace()
	 */
	public function testBuildSearchReplaceUnloadsSanitizedHandles() {
		$unloads = function () {
			return 'brizy-asset-google-10';
		};
		$fonts = function () {
			return [ 'brizy-asset-google-10' => [] ];
		};
		$requests = 0;
		$block_http = function () use ( &$requests ) {
			$requests++;

			return new \WP_Error( 'unexpected_request', 'Unloaded stylesheets must not be downloaded.' );
		};
		add_filter( 'omgf_setting_unload_stylesheets', $unloads );
		add_filter( 'omgf_setting_optimized_fonts_frontend', $fonts );
		add_filter( 'pre_http_request', $block_http, 99 );
		OMGF::reset_cache();

		try {
			foreach ( [ 'brizy-asset-google-10-', 'BRIZY-ASSET-GOOGLE-10-', '--brizy-asset-google-10--' ] as $handle ) {
				$url = 'https://fonts.bunny.net/css?family=Lato:400';
				$link = "<link id='$handle-css' rel='stylesheet' href='$url'/>";
				$result = ( new Process( true ) )->build_search_replace(
					[ [ 'id' => $handle, 'link' => $link, 'href' => $url, 'url' => $url ] ]
				);

				$this->assertSame( [ 'search' => [ $link ], 'replace' => [ '' ] ], $result, $handle );
			}
			$this->assertSame( 0, $requests );
		} finally {
			remove_filter( 'omgf_setting_unload_stylesheets', $unloads );
			remove_filter( 'omgf_setting_optimized_fonts_frontend', $fonts );
			remove_filter( 'pre_http_request', $block_http, 99 );
			OMGF::reset_cache();
		}
	}

	/**
	 * @return mixed
	 */
	public function addOptimizedFonts() {
		return unserialize(
			'a:1:{s:18:"astra-google-fonts";a:1:{s:4:"jost";O:8:"stdClass":4:{s:2:"id";s:4:"jost";s:6:"family";s:4:"Jost";s:8:"variants";a:3:{s:9:"latin-400";O:8:"stdClass":7:{s:2:"id";s:3:"400";s:10:"fontFamily";s:4:"Jost";s:9:"fontStyle";s:6:"normal";s:10:"fontWeight";s:3:"400";s:5:"woff2";s:81:"/wp-content/uploads/omgf/astra-google-fonts-mod-jdm02/jost-normal-latin-400.woff2";s:6:"subset";s:5:"latin";s:5:"range";s:178:"U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC, U+0304, U+0308, U+0329, U+2000-206F, U+2074, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD";}s:9:"latin-500";O:8:"stdClass":7:{s:2:"id";s:3:"500";s:10:"fontFamily";s:4:"Jost";s:9:"fontStyle";s:6:"normal";s:10:"fontWeight";s:3:"500";s:5:"woff2";s:78:"https://fonts.gstatic.com/s/jost/v15/92zPtBhPNqw79Ij1E865zBUv7myRJTVBNIg.woff2";s:6:"subset";s:5:"latin";s:5:"range";s:178:"U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC, U+0304, U+0308, U+0329, U+2000-206F, U+2074, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD";}s:9:"latin-600";O:8:"stdClass":7:{s:2:"id";s:3:"600";s:10:"fontFamily";s:4:"Jost";s:9:"fontStyle";s:6:"normal";s:10:"fontWeight";s:3:"600";s:5:"woff2";s:81:"/wp-content/uploads/omgf/astra-google-fonts-mod-jdm02/jost-normal-latin-600.woff2";s:6:"subset";s:5:"latin";s:5:"range";s:178:"U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC, U+0304, U+0308, U+0329, U+2000-206F, U+2074, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD";}}s:7:"subsets";a:3:{i:0;s:8:"cyrillic";i:1;s:9:"latin-ext";i:2;s:5:"latin";}}}}'
		);
	}

	/**
	 * @return array
	 */
	public function addPreloads() {
		return [
			'astra-google-fonts' => [
				'jost' => [
					400 => "400",
					500 => '0',
					600 => '600',
				],
			],
		];
	}

	/**
	 * Are preloads output properly?
	 * @see Process::add_preloads()
	 * @return void
	 */
	public function testAddPreloads() {
		try {
			add_filter( 'omgf_filter_preloaded_fonts', [ $this, 'addPreloads' ] );
			add_filter( 'omgf_filter_optimized_fonts', [ $this, 'addOptimizedFonts' ] );

			$class = new Process( true );

			ob_start();
			$class->add_preloads();
			$output = ob_get_clean();

			// wp_kses() may change attribute order and quotes, so the attributes are checked one by one.
			$document = new \DOMDocument();
			$document->loadHTML( $output, LIBXML_NOERROR );
			$links = $document->getElementsByTagName( 'link' );

			$this->assertGreaterThan( 0, $links->length );

			foreach ( $links as $link ) {
				$this->assertMatchesRegularExpression( '~^omgf-preload-\d+$~', $link->getAttribute( 'id' ) );
				$this->assertSame( 'preload', $link->getAttribute( 'rel' ) );
				// Usually the "ver" param contains a timestamp, but that's not really relevant to test here.
				$this->assertMatchesRegularExpression(
					'~^/wp-content/uploads/omgf/astra-google-fonts-mod-jdm02/jost-normal-latin-.*?\.woff2\?ver=~',
					$link->getAttribute( 'href' )
				);
				$this->assertSame( 'font', $link->getAttribute( 'as' ) );
				$this->assertSame( 'font/woff2', $link->getAttribute( 'type' ) );
				$this->assertTrue( $link->hasAttribute( 'crossorigin' ) );
			}
		} finally {
			remove_filter( 'omgf_filter_preloaded_fonts', [ $this, 'addPreloads' ] );
			remove_filter( 'omgf_filter_optimized_fonts', [ $this, 'addOptimizedFonts' ] );
		}
	}

	/**
	 * Fonts of superseded stylesheets aren't preloaded, and the same font file is preloaded only once, even if
	 * multiple stylesheets contain it.
	 *
	 * @see Process::add_preloads()
	 * @return void
	 */
	public function testAddPreloadsSkipsSupersededAndDuplicateFiles() {
		$fonts    = function () {
			$fonts = $this->addOptimizedFonts();

			return [ 'legacy' => $fonts['astra-google-fonts'], 'new-1' => $fonts['astra-google-fonts'], 'new-2' => $fonts['astra-google-fonts'] ];
		};
		$preloads = function () {
			$preloads = $this->addPreloads()['astra-google-fonts'];

			return [ 'legacy' => $preloads, 'new-1' => $preloads, 'new-2' => $preloads ];
		};

		add_filter( 'omgf_filter_optimized_fonts', $fonts );
		add_filter( 'omgf_filter_preloaded_fonts', $preloads );
		update_option( Settings::OMGF_DB_SUPERSEDED_STYLESHEETS, [ 'legacy' ] );

		try {
			ob_start();
			( new Process( true ) )->add_preloads();
			$output = ob_get_clean();

			// Jost 400 and 600 are preloaded once.
			$this->assertSame( 2, preg_match_all( '~rel=[\'"]preload~', $output ) );

			// Only the superseded stylesheet has preloads.
			remove_filter( 'omgf_filter_preloaded_fonts', $preloads );

			$legacy_only = function () {
				return [ 'legacy' => $this->addPreloads()['astra-google-fonts'] ];
			};

			add_filter( 'omgf_filter_preloaded_fonts', $legacy_only );

			ob_start();
			( new Process( true ) )->add_preloads();

			$this->assertSame( 0, preg_match_all( '~rel=[\'"]preload~', ob_get_clean() ) );

			remove_filter( 'omgf_filter_preloaded_fonts', $legacy_only );
		} finally {
			remove_filter( 'omgf_filter_optimized_fonts', $fonts );
			remove_filter( 'omgf_filter_preloaded_fonts', $preloads );
			delete_option( Settings::OMGF_DB_SUPERSEDED_STYLESHEETS );
		}
	}

	/**
	 * Is the Success-message added properly?
	 *
	 * @see Process::add_success_message()
	 * @return void
	 */
	public function testAddSuccessMessage() {
		$class = new Process ( true );
		$html  = $class->add_success_message( '' );

		$this->assertEmpty( $html );

		try {
			$_GET['omgf_optimize'] = wp_create_nonce( 'omgf_optimize' );
			add_filter( 'user_has_cap', [ $this, 'addManageOptionsCap' ] );

			$html = $class->add_success_message( '' );

			$this->assertEmpty( $html );

			$html = $class->add_success_message( '<head></head><body></body>' );

			$this->assertStringContainsString( 'omgf-optimize-success-message', $html );

			// A body tag with its attributes spread over multiple lines.
			$html = $class->add_success_message( "<head></head><body class=\"home\"\n\tdata-elementor-device-mode=\"desktop\"></body>" );

			$this->assertMatchesRegularExpression( '~desktop"><div class="omgf-optimize-success-message"~', $html );

			$html = $class->add_success_message( '<HEAD></HEAD><BODY></BODY>' );

			$this->assertStringContainsString( 'omgf-optimize-success-message', $html );

			// A commented out body tag is skipped, and everything after the body tag is kept.
			$html = $class->add_success_message( '<head><!-- <body> --></head><body><script>var a = "<body>";</script></body>' );

			$this->assertStringStartsWith( '<head><!-- <body> --></head><body><div class="omgf-optimize-success-message"', $html );
			$this->assertStringEndsWith( '</div><script>var a = "<body>";</script></body>', $html );
			$this->assertSame( 1, substr_count( $html, 'omgf-optimize-success-message' ) );

			// Comment-like text in a script doesn't hide the body tag.
			$html = $class->add_success_message( '<head><script>var a = "<!--";</script></head><body><!-- --></body>' );

			$this->assertStringContainsString( '</head><body><div class="omgf-optimize-success-message"', $html );

			// "<script>" in an attribute value doesn't hide the body tag.
			$html = $class->add_success_message( '<head><meta name="description" content="Example <script> tag"></head><body class="a>b"><script>var a=1;</script></body>' );

			$this->assertStringContainsString( '<body class="a>b"><div class="omgf-optimize-success-message"', $html );

			// "<script>" in the title doesn't hide the body tag.
			$html = $class->add_success_message( '<head><title>The <script> tag</title></head><body><script>var a=1;</script></body>' );

			$this->assertStringContainsString( '</head><body><div class="omgf-optimize-success-message"', $html );
		} finally {
			unset( $_GET['omgf_optimize'] );
			remove_filter( 'user_has_cap', [ $this, 'addManageOptionsCap' ] );
		}
	}

	/**
	 * @see Process::maybe_set_optimize_has_run()
	 * @return void
	 */
	public function testMaybeSetOptimizeHasRun() {
		$class = new Process( true );

		// Make sure this isn't set.
		delete_option( Settings::OMGF_FLAG_OPTIMIZE_HAS_RUN );

		try {
			// omgf_optimize is set and hasn't run yet.
			$_GET['omgf_optimize'] = wp_create_nonce( 'omgf_optimize' );
			add_filter( 'user_has_cap', [ $this, 'addManageOptionsCap' ] );

			$class->maybe_set_optimize_has_run();

			$this->assertTrue( (bool) get_option( Settings::OMGF_FLAG_OPTIMIZE_HAS_RUN ) );
			$this->assertFalse( wp_load_alloptions()[ Settings::OMGF_FLAG_OPTIMIZE_HAS_RUN ] ?? false );
		} finally {
			unset( $_GET['omgf_optimize'] );
			remove_filter( 'user_has_cap', [ $this, 'addManageOptionsCap' ] );

			delete_option( Settings::OMGF_FLAG_OPTIMIZE_HAS_RUN );
		}
	}

	/**
	 * Are Google Fonts properly downloaded/replaced?
	 *
	 * @see Process::process()
	 * @return void
	 */
	public function testParse() {
		$class     = new Process( true );
		$test_html = file_get_contents( OMGF_TESTS_ROOT . 'assets/google-fonts.html' );

		$html = $class->process( $test_html );

		$this->AssertStringContainsString(
			'//example.org/wp-content/uploads/omgf/astra-google-fonts/astra-google-fonts.css',
			$html
		);
	}

	/**
	 * A link element whose URL merely mentions the Google Fonts API — inside its query string, for example —
	 * points somewhere else entirely and should be left alone.
	 *
	 * @see Process::process()
	 * @return void
	 */
	public function testParseIgnoresUrlsMentioningTheApi() {
		$class = new Process( true );
		$links = [
			// The API inside the query string of a URL on the site itself, encoded and decoded.
			'<link rel="alternate" type="text/html" href="//example.org/?q=fonts.googleapis.com%2Fcss&#038;family=Gate" />',
			'<link rel="alternate" type="text/html" href="//example.org/?q=fonts.googleapis.com/css&#038;family=Gate" />',
			// The API as a subdomain of, or a path on, a host which isn't the API.
			'<link rel="stylesheet" href="https://fonts.googleapis.com.example.net/css?family=Gate" />',
			'<link rel="stylesheet" href="https://example.net/fonts.googleapis.com/css?family=Gate" />',
			// The API as the userinfo part of a URL.
			'<link rel="stylesheet" href="https://fonts.googleapis.com@example.net/css?family=Gate" />',
		];

		foreach ( $links as $link ) {
			$this->assertEquals( $link, $class->process( $link ), "Processed: $link" );
		}
	}

	/**
	 * @see Process::is_font_api_url()
	 * @return void
	 */
	public function testIsFontApiUrl() {
		$class = new Process( true );

		$valid = [
			'https://fonts.googleapis.com/css?family=Roboto',
			'http://fonts.googleapis.com/css2?family=Roboto',
			'//fonts.googleapis.com/css?family=Roboto',
			'fonts.googleapis.com/css?family=Roboto',
			'https://FONTS.GOOGLEAPIS.COM/css?family=Roboto',
			'https://fonts.bunny.net/css?family=Roboto',
			'https://fonts-api.wp.com/css?family=Roboto',
			// Browsers strip line breaks from URLs before requesting them, so OMGF does too.
			"https://fonts.googleapis.com/\ncss2?family=Roboto",
			'https://fonts.googleapis.com/css?family=Open+Sans&#038;display=swap',
		];

		foreach ( $valid as $url ) {
			$this->assertTrue( $class->is_font_api_url( $url ), "Rejected: $url" );
		}

		$invalid = [
			'',
			'/wp-content/themes/twentytwentyfive/style.css',
			'//example.org/?q=fonts.googleapis.com/css&family=Gate',
			'https://example.org/?q=fonts.googleapis.com%2Fcss&family=Gate',
			'https://fonts.googleapis.com.example.net/css?family=Gate',
			'https://example.net/fonts.googleapis.com/css?family=Gate',
			'https://fonts.googleapis.com@example.net/css?family=Gate',
			'https://example.net/css?family=Gate',
			// Only the API's stylesheet endpoint is processed by OMGF itself.
			'https://fonts.googleapis.com/icon?family=Material+Icons',
		];

		foreach ( $invalid as $url ) {
			$this->assertFalse( $class->is_font_api_url( $url ), "Accepted: $url" );
		}
	}

	/**
	 * The URL doesn't have to live in the href attribute: some themes park it in a data-href attribute and
	 * fill in the href attribute later on.
	 *
	 * @see Process::get_element_urls()
	 * @return void
	 */
	public function testGetElementUrls() {
		$class = new Process( true );
		$urls  = $class->get_element_urls(
			"<link href=\"\" data-href='https://fonts.googleapis.com/css?family=Jost' id='astra-google-fonts-css' media='all' rel='stylesheet'/>"
		);

		$this->assertEquals(
			[ 'https://fonts.googleapis.com/css?family=Jost', 'astra-google-fonts-css', 'all', 'stylesheet' ],
			$urls
		);
	}

	/**
	 * A link element carrying the URL in a data-href attribute (and an empty href) should still be detected as
	 * a Google Fonts stylesheet by process(), and the URL should be among the values handed to 3rd parties.
	 *
	 * @see Process::process()
	 * @return void
	 */
	public function testParseDetectsDataHref() {
		$class     = new Process( true );
		$test_html = file_get_contents( OMGF_TESTS_ROOT . 'assets/mesmerize.html' );
		$captured  = [];
		$capture   = function ( $found, $link, $urls ) use ( &$captured ) {
			$captured[] = [ 'found' => $found, 'urls' => $urls ];

			// Don't process anything, we're only interested in the detection.
			return false;
		};

		try {
			add_filter( 'omgf_frontend_process_parse_links', $capture, 10, 3 );

			$class->process( $test_html );
		} finally {
			remove_filter( 'omgf_frontend_process_parse_links', $capture, 10 );
		}

		$this->assertCount( 1, $captured );
		$this->assertTrue( $captured[ 0 ][ 'found' ] );
		$this->assertContains(
			'https://fonts.googleapis.com/css?family=Jost%3A600%2C500%2Cnormal%2C400&#038;display=fallback&#038;ver=4.6.4',
			$captured[ 0 ][ 'urls' ]
		);
	}

	/**
	 * Tests the omgf_optimize_url filter.
	 * @see Filters::decode_url()
	 * @return void
	 */
	public function testParseWithEncodedUrls() {
		$class     = new Process( true );
		$test_html = file_get_contents( OMGF_TESTS_ROOT . 'assets/encoded-urls.html' );

		$html = $class->process( $test_html );

		$this->assertStringContainsString(
			'//example.org/wp-content/uploads/omgf/encoded-urls/encoded-urls.css',
			$html
		);
	}

	/**
	 * A href attribute containing line breaks is valid HTML and loaded just fine by browsers, because they
	 * strip tabs and line breaks from URLs before requesting them. Is such a stylesheet detected and replaced?
	 *
	 * @see Process::process()
	 * @return void
	 */
	public function testParseWithLineBreaks() {
		$class     = new Process( true );
		$test_html = file_get_contents( OMGF_TESTS_ROOT . 'assets/line-breaks.html' );

		$html = $class->process( $test_html );

		$this->assertStringContainsString(
			'//example.org/wp-content/uploads/omgf/line-breaks/line-breaks.css',
			$html
		);

		/**
		 * A line break can also split the string used to detect Google Fonts stylesheets.
		 */
		$this->assertStringContainsString(
			'//example.org/wp-content/uploads/omgf/domain-break/domain-break.css',
			$html
		);
		$this->assertStringNotContainsString( 'fonts.googleapis.com', $html );
	}

	/**
	 * The href element is used for search/replace and should match the HTML verbatim, while the url element
	 * is used to request the stylesheet and shouldn't contain any characters browsers strip from URLs.
	 *
	 * @see Process::build_fonts_set()
	 * @return void
	 */
	public function testBuildFontsSetSanitizesUrl() {
		$class = new Process( true );
		$href  = "https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined&icon_names=\n\tac_unit,wifi\n&display=block";
		$link  = "<link href=\"$href\" id=\"line-breaks-css\" rel=\"stylesheet\"/>";

		$fonts_set = $class->build_fonts_set( [ $link ] );

		$this->assertCount( 1, $fonts_set );
		$this->assertEquals( 'line-breaks', $fonts_set[ 0 ][ 'id' ] );
		$this->assertEquals( $href, $fonts_set[ 0 ][ 'href' ] );
		$this->assertEquals(
			'https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined&icon_names=ac_unit,wifi&display=block',
			$fonts_set[ 0 ][ 'url' ]
		);
	}

	/**
	 * A regular (single line) href attribute should be processed exactly like it was before line breaks
	 * were taken into account.
	 *
	 * @see Process::build_fonts_set()
	 * @return void
	 */
	public function testBuildFontsSetLeavesRegularUrlsAlone() {
		$class = new Process( true );
		$href  = 'https://fonts.googleapis.com/css?family=Open+Sans:300,400,700&#038;display=swap';
		$links = [
			"<link rel=\"stylesheet\" id=\"open-sans-css\" href=\"$href\" media=\"all\"/>",
			"<link rel='stylesheet' id='open-sans-css' href='$href' media='all'/>",
		];

		foreach ( $class->build_fonts_set( $links ) as $font ) {
			$this->assertEquals( 'open-sans', $font[ 'id' ] );
			$this->assertEquals( $href, $font[ 'href' ] );
			$this->assertEquals( $href, $font[ 'url' ] );
		}
	}

	/**
	 * Stylesheets without an id get a handle based on a hash of their URL, so different stylesheets with the same URL
	 * length don't share a handle. The handles used before v6.5.0 are passed along as legacy ids.
	 *
	 * @see Process::build_fonts_set()
	 * @return void
	 */
	public function testBuildFontsSetHashesIdLessStylesheets() {
		$class = new Process( true );
		$lato  = 'https://fonts.googleapis.com/css?family=Lato:400';
		$lora  = 'https://fonts.googleapis.com/css?family=Lora:400';
		$set   = $class->build_fonts_set( [ "<link rel='stylesheet' href='$lato'/>", "<link rel='stylesheet' href='$lora'/>" ] );

		$this->assertMatchesRegularExpression( '/^omgf-stylesheet-[0-9a-f]{8}$/', $set[0]['id'] );
		$this->assertNotSame( $set[0]['id'], $set[1]['id'] );
		$this->assertSame( [ 'omgf-stylesheet-' . strlen( $lato ) ], $set[0]['legacy_ids'] );

		// Stylesheets with an id don't have legacy ids.
		$set = $class->build_fonts_set( [ "<link rel='stylesheet' id='lato-css' href='$lato'/>" ] );

		$this->assertSame( 'lato', $set[0]['id'] );
		$this->assertSame( [], $set[0]['legacy_ids'] );
	}

	/**
	 * A stylesheet with a new handle inherits the settings of its legacy handle before it's processed.
	 *
	 * @see Process::build_search_replace()
	 * @return void
	 */
	public function testBuildSearchReplaceInheritsLegacySettings() {
		$url = 'https://fonts.googleapis.com/css?family=Lato:400';

		OMGF::update_option( Settings::OMGF_OPTIMIZE_SETTING_UNLOAD_STYLESHEETS, 'omgf-stylesheet-48' );

		try {
			$class  = new Process( true );
			$result = $class->build_search_replace(
				[
					[
						'id'         => 'omgf-stylesheet-abcdef12',
						'link'       => "<link rel='stylesheet' href='$url'/>",
						'href'       => $url,
						'url'        => $url,
						'legacy_ids' => [ 'omgf-stylesheet-48' ],
					],
				]
			);

			$this->assertContains( 'omgf-stylesheet-abcdef12', OMGF::unloaded_stylesheets() );
			// The stylesheet is unloaded, so it's removed.
			$this->assertSame( [ '' ], array_values( $result['replace'] ) );
			// It's optimized once, so it's listed in the admin. If that fails, it isn't retried for a while.
			$this->assertTrue( get_transient( 'omgf_optimize_unloaded_' . md5( 'omgf-stylesheet-abcdef12' ) ) );
			// The legacy handle has settings, so it's cleaned up when it's unused.
			$this->assertContains( 'omgf-stylesheet-48', OMGF::superseded_stylesheets() );
		} finally {
			OMGF::update_option( Settings::OMGF_OPTIMIZE_SETTING_UNLOAD_STYLESHEETS, '' );
			delete_option( Settings::OMGF_DB_SUPERSEDED_STYLESHEETS );
			OMGF::remove_stylesheet( 'omgf-stylesheet-abcdef12' );
			delete_transient( 'omgf_optimize_unloaded_' . md5( 'omgf-stylesheet-abcdef12' ) );

		}
	}

	/**
	 * A handle which changes when it's sanitized (e.g. Brizy's "brizy-asset-google-10-") uses the stylesheet cached
	 * under its sanitized handle, instead of optimizing it again on every request. It never uses the cache key of
	 * another handle which starts with the same characters.
	 *
	 * @see Process::build_search_replace()
	 * @return void
	 */
	public function testBuildSearchReplaceUsesCacheOfSanitizedHandle() {
		$url        = 'https://fonts.bunny.net/css?family=Lato:400';
		$dir        = OMGF_UPLOAD_DIR . '/brizy-asset-google-10-mod-own12';
		$file       = "$dir/brizy-asset-google-10-mod-own12.css";
		$cache_keys = function () {
			return 'brizy-asset-google-100-mod-other,brizy-asset-google-10-mod-own12';
		};
		$unloads    = function () {
			return [ 'brizy-asset-google-10' => [ 'lato' => [ '700' ] ] ];
		};

		wp_mkdir_p( $dir );
		file_put_contents( $file, '/* cached */' );
		add_filter( 'omgf_setting_cache_keys', $cache_keys );
		add_filter( 'omgf_setting_unload_fonts', $unloads );
		OMGF::reset_cache();

		$requests = 0;
		$count    = function ( $pre ) use ( &$requests ) {
			$requests++;

			return $pre;
		};

		add_filter( 'pre_http_request', $count );

		try {
			$class  = new Process( true );
			$result = $class->build_search_replace(
				[
					[
						'id'   => 'brizy-asset-google-10-',
						'link' => "<link rel='stylesheet' id='brizy-asset-google-10--css' href='$url'/>",
						'href' => $url,
						'url'  => $url,
					],
				]
			);

			$this->assertSame( 0, $requests );
			$this->assertStringStartsWith(
				OMGF_UPLOAD_URL . '/brizy-asset-google-10-mod-own12/brizy-asset-google-10-mod-own12.css?ver=',
				$result['replace'][0]
			);
		} finally {
			remove_filter( 'pre_http_request', $count );
			remove_filter( 'omgf_setting_cache_keys', $cache_keys );
			remove_filter( 'omgf_setting_unload_fonts', $unloads );
			OMGF::reset_cache();
			unlink( $file );
			rmdir( $dir );
		}
	}

	/**
	 * A link element is kept for processing when any of its attributes points at the font API, but the URL
	 * actually requested is taken from its href. If that href points at another host, the stylesheet must not
	 * be processed (or requested), leaving the element untouched. This prevents the request from being pointed
	 * at an arbitrary (e.g. internal) host.
	 *
	 * @see Process::build_search_replace()
	 * @return void
	 */
	public function testBuildSearchReplaceSkipsNonApiUrls() {
		$class        = new Process( true );
		$google_fonts = [
			[
				'id'   => 'evil',
				'link' => '<link rel="stylesheet" id="evil-css" data-href="//fonts.googleapis.com/css?family=Roboto" href="//169.254.169.254/latest/meta-data/?family=Roboto"/>',
				'href' => '//169.254.169.254/latest/meta-data/?family=Roboto',
				'url'  => '//169.254.169.254/latest/meta-data/?family=Roboto',
			],
		];

		$result = $class->build_search_replace( $google_fonts );

		$this->assertEmpty( $result[ 'search' ] );
		$this->assertEmpty( $result[ 'replace' ] );
	}

	/**
	 * The URL to request is taken from the href attribute. An attribute whose name ends in "href"
	 * (e.g. data-href) must not be captured as the href, even when it appears first in the element.
	 *
	 * @see Process::build_fonts_set()
	 * @return void
	 */
	public function testBuildFontsSetIgnoresDataHref() {
		$class = new Process( true );

		/**
		 * An attribute whose name ends in "href" — separated by a dash, colon or dot — must not be captured
		 * as the href, even when it appears first and holds a Google Fonts URL.
		 */
		$links = [
			'<link rel="stylesheet" id="x-css" data-href="//fonts.googleapis.com/css?family=Roboto" href="//example.org/theme.css"/>',
			'<link rel="stylesheet" id="x-css" x:href="//fonts.googleapis.com/css?family=Roboto" href="//example.org/theme.css"/>',
			'<link rel="stylesheet" id="x-css" x.href="//fonts.googleapis.com/css?family=Roboto" href="//example.org/theme.css"/>',
		];

		foreach ( $links as $link ) {
			$set = $class->build_fonts_set( [ $link ] );

			$this->assertCount( 1, $set );
			$this->assertEquals( '//example.org/theme.css', $set[ 0 ][ 'href' ], "href for: $link" );
			$this->assertEquals( '//example.org/theme.css', $set[ 0 ][ 'url' ], "url for: $link" );
		}
	}

	/**
	 * Are resource hints properly removed from HTML?
	 * @see Process::remove_resource_hints()
	 * @return void
	 */
	public function testRemoveResourceHints() {
		$class     = new Process( true );
		$test_html = file_get_contents( OMGF_TESTS_ROOT . 'assets/resource-hints.html' );

		$html = $class->remove_resource_hints( $test_html );

		$this->assertNotEquals( $test_html, $html );
		$this->assertStringNotContainsString( 'fonts.googleapis.com', $html );
		$this->assertStringNotContainsString( 'fonts.gstatic.com', $html );
		$this->assertStringNotContainsString( 'https://fonts.gstatic.com/s/inter', $html );
	}

	public function testShouldStart() {
		try {
			// OMGF Save & Optimize.
			$_GET['omgf_optimize'] = 1;

			$should_start = Process::should_start();

			$this->assertTrue( $should_start );
		} finally {
			unset( $_GET['omgf_optimize'] );
		}

		try {
			// OMGF is disabled, even while Save & Optimize is running.
			$_GET['nomgf']         = 1;
			$_GET['omgf_optimize'] = 1;

			$this->assertFalse( Process::should_start() );
		} finally {
			unset( $_GET['nomgf'], $_GET['omgf_optimize'] );
		}

		try {
			// Pagebuilders and Frontend Asset Managers.
			$_GET['perfmatters'] = 1;

			$should_start = Process::should_start();

			$this->assertFalse( $should_start );
		} finally {
			unset( $_GET['perfmatters'] );
		}

		try {
			// Editors in custom post types.
			$_GET['tqb_quiz'] = 1;

			$should_start = Process::should_start();

			$this->assertFalse( $should_start );
		} finally {
			unset( $_GET['tqb_quiz'] );
		}

		try {
			// Post edit screens.
			$_GET['action'] = 'edit';

			$should_start = Process::should_start();

			$this->assertFalse( $should_start );
		} finally {
			unset( $_GET['action'] );
		}

		try {
			// Pagebuilders.
			$_GET['PageSpeed'] = 'off';

			$should_start = Process::should_start();

			$this->assertFalse( $should_start );
		} finally {
			unset( $_GET['PageSpeed'] );
		}

		// Regular frontend request.
		$should_start = Process::should_start();

		$this->assertTrue( $should_start );
	}
}
