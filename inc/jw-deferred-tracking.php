<?php
/**
 * Jezweb Deferred Tracking
 *
 * Loads GTM / GA / Meta Pixel / etc. tracking scripts from the footer,
 * deferred until after window.load + requestIdleCallback. Improves LCP
 * and Core Web Vitals without losing analytics data.
 *
 * Self-contained: own Customizer section, own theme_mods. Does not touch
 * parent theme's Header Box fields.
 *
 * Feature entry point: Customizer → "Deferred Tracking" section.
 *
 * Kill switch:  define( 'JW_DISABLE_DEFERRED_TRACKING', true );
 *
 * @package JezwebJelloChild
 * @version 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'JW_DEFERRED_TRACKING_VERSION' ) ) {
	define( 'JW_DEFERRED_TRACKING_VERSION', '1.0.0' );
}

/**
 * Is the feature enabled for the current request?
 */
function jw_deferred_tracking_active() {
	if ( defined( 'JW_DISABLE_DEFERRED_TRACKING' ) && JW_DISABLE_DEFERRED_TRACKING ) {
		return false;
	}
	return (bool) get_theme_mod( 'jw_defer_google_enable', false );
}

/**
 * Register Customizer section + controls.
 */
// Priority 20 so this fires AFTER the parent theme's default-priority (10)
// customize_register callback. WordPress loads child theme functions.php
// BEFORE parent theme's, so without this our hook would run before the
// parent has registered htc_header_box_panel and we'd fall back to root.
add_action( 'customize_register', 'jw_deferred_tracking_customize', 20 );
function jw_deferred_tracking_customize( $wp_customize ) {
	// Nest inside the Jello parent theme's "Header Hooks" panel when available
	// (alongside Google Analytics / GTM / Microsoft Clarity sections). Falls
	// back to root-level when the panel doesn't exist (e.g. on a different
	// parent theme).
	$parent_panel  = 'htc_header_box_panel';
	$use_panel     = (bool) $wp_customize->get_panel( $parent_panel );
	$section_args  = array(
		'title'       => __( 'Deferred Tracking', 'elementor-hello-theme-child' ),
		'description' => __( 'Defer Google Tag Manager, Google Analytics, and other tracking scripts to load from the footer after the page has finished painting. Improves LCP and Core Web Vitals. Leaves tracking data intact.', 'elementor-hello-theme-child' ),
	);
	if ( $use_panel ) {
		$section_args['panel']    = $parent_panel;
		$section_args['priority'] = 100;
	} else {
		$section_args['priority'] = 35;
	}
	$wp_customize->add_section( 'jw_deferred_tracking', $section_args );

	$wp_customize->add_setting(
		'jw_defer_google_enable',
		array(
			'type'              => 'theme_mod',
			'default'           => false,
			'sanitize_callback' => 'wp_validate_boolean',
			'capability'        => 'edit_theme_options',
		)
	);
	$wp_customize->add_control(
		'jw_defer_google_enable',
		array(
			'section'     => 'jw_deferred_tracking',
			'label'       => __( 'Enable deferred tracking', 'elementor-hello-theme-child' ),
			'description' => __( 'When enabled, script tags pasted below load from the footer after window.load + requestIdleCallback.', 'elementor-hello-theme-child' ),
			'type'        => 'checkbox',
		)
	);

	$wp_customize->add_setting(
		'jw_defer_google_code',
		array(
			'type'              => 'theme_mod',
			'default'           => '',
			'sanitize_callback' => 'jw_deferred_tracking_sanitize_code',
			'capability'        => 'edit_theme_options',
		)
	);
	$wp_customize->add_control(
		'jw_defer_google_code',
		array(
			'section'     => 'jw_deferred_tracking',
			'label'       => __( 'Tracking code', 'elementor-hello-theme-child' ),
			'description' => __( 'Paste GTM, GA4, Meta Pixel, LinkedIn Insight, or any tracking snippets here — include both &lt;script&gt; and &lt;noscript&gt; tags as the vendor provides. Multiple snippets can be stacked. &lt;script&gt; blocks will be deferred in the footer; &lt;noscript&gt; blocks stay at body-top as required by GTM spec.', 'elementor-hello-theme-child' ),
			'type'        => 'textarea',
		)
	);
}

/**
 * Sanitize the code textarea.
 *
 * Customizer already restricts to users with edit_theme_options, so raw
 * HTML/JS is expected. Only strip leading/trailing whitespace.
 */
function jw_deferred_tracking_sanitize_code( $code ) {
	return trim( (string) $code );
}

/**
 * Parse pasted code into <script> and <noscript> buckets.
 *
 * Regex-based (DOMDocument chokes on partial HTML fragments).
 *
 * @param string $code
 * @return array{scripts: array<int, array{src:string, inner:string, async:bool}>, noscripts: string[]}
 */
function jw_deferred_tracking_parse( $code ) {
	$out = array(
		'scripts'   => array(),
		'noscripts' => array(),
	);
	if ( '' === $code ) {
		return $out;
	}

	if ( preg_match_all( '#<noscript\b[^>]*>.*?</noscript>#is', $code, $m_ns ) ) {
		foreach ( $m_ns[0] as $ns_tag ) {
			$out['noscripts'][] = $ns_tag;
		}
		$code = preg_replace( '#<noscript\b[^>]*>.*?</noscript>#is', '', $code );
	}

	if ( preg_match_all( '#<script\b([^>]*)>(.*?)</script>#is', $code, $m_s, PREG_SET_ORDER ) ) {
		foreach ( $m_s as $s ) {
			$attrs = isset( $s[1] ) ? trim( $s[1] ) : '';
			$inner = isset( $s[2] ) ? trim( $s[2] ) : '';
			$src   = '';
			if ( preg_match( '#\bsrc\s*=\s*["\']([^"\']+)["\']#i', $attrs, $m_src ) ) {
				$src = $m_src[1];
			}
			if ( '' === $src && '' === $inner ) {
				continue;
			}
			$out['scripts'][] = array(
				'src'   => $src,
				'inner' => $inner,
				'async' => (bool) preg_match( '#\basync\b#i', $attrs ),
			);
		}
	}

	return $out;
}

/**
 * Output <noscript> blocks at body-top.
 *
 * GTM spec requires the noscript iframe fallback immediately after <body>.
 * Fires on wp_body_open (WordPress 5.2+). No performance cost — pure HTML.
 */
add_action( 'wp_body_open', 'jw_deferred_tracking_render_noscript', 1 );
function jw_deferred_tracking_render_noscript() {
	if ( ! jw_deferred_tracking_active() ) {
		return;
	}
	$parsed = jw_deferred_tracking_parse( get_theme_mod( 'jw_defer_google_code', '' ) );
	if ( empty( $parsed['noscripts'] ) ) {
		return;
	}
	echo "\n<!-- Jezweb Deferred Tracking: noscript fallback -->\n";
	echo implode( "\n", $parsed['noscripts'] ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- admin-supplied raw HTML
	echo "<!-- /Jezweb Deferred Tracking: noscript fallback -->\n";
}

/**
 * Emit the deferred loader in the footer.
 *
 * Runs at wp_footer priority 99 — after other plugin output. Payload is
 * the parsed list of <script> blocks, serialised as JSON. Client-side IIFE
 * waits for window.load, then requestIdleCallback, then injects each block
 * as a real <script> element (inline uses .text, external uses .src).
 */
add_action( 'wp_footer', 'jw_deferred_tracking_render_footer', 99 );
function jw_deferred_tracking_render_footer() {
	if ( ! jw_deferred_tracking_active() ) {
		return;
	}
	$parsed = jw_deferred_tracking_parse( get_theme_mod( 'jw_defer_google_code', '' ) );
	if ( empty( $parsed['scripts'] ) ) {
		return;
	}

	$payload = array();
	foreach ( $parsed['scripts'] as $s ) {
		$payload[] = array(
			'src'   => $s['src'],
			'inner' => $s['inner'],
			'async' => $s['async'],
		);
	}
	$json = wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	if ( false === $json ) {
		return;
	}
	?>
<!-- Jezweb Deferred Tracking v<?php echo esc_html( JW_DEFERRED_TRACKING_VERSION ); ?> -->
<script>
(function(){
  var fired = false;
  var payload = <?php echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON-encoded payload ?>;
  function load(){
    if (fired) return; fired = true;
    payload.forEach(function(item){
      try {
        var s = document.createElement('script');
        if (item.src) {
          s.src = item.src;
          s.async = item.async !== false;
        } else if (item.inner) {
          s.text = item.inner;
        } else {
          return;
        }
        (document.head || document.getElementsByTagName('head')[0] || document.body).appendChild(s);
      } catch(e) { /* skip bad snippet, keep going */ }
    });
  }
  function schedule(){
    if ('requestIdleCallback' in window) {
      requestIdleCallback(load, {timeout: 2000});
    } else {
      setTimeout(load, 1500);
    }
  }
  if (document.readyState === 'complete') { schedule(); }
  else { window.addEventListener('load', schedule); }
})();
</script>
<!-- /Jezweb Deferred Tracking -->
	<?php
}

/**
 * Admin notice: warn if the feature is enabled but the parent theme's
 * Header Box still has GTM or GA code (would double-load).
 */
add_action( 'admin_notices', 'jw_deferred_tracking_admin_notice' );
function jw_deferred_tracking_admin_notice() {
	if ( ! current_user_can( 'edit_theme_options' ) ) {
		return;
	}
	if ( ! jw_deferred_tracking_active() ) {
		return;
	}
	$header_gtm = trim( (string) get_theme_mod( 'htc_header_box_setting_gtm', '' ) );
	$header_ga  = trim( (string) get_theme_mod( 'htc_header_box_setting_ga', '' ) );
	if ( '' === $header_gtm && '' === $header_ga ) {
		return;
	}
	echo '<div class="notice notice-warning"><p>';
	echo '<strong>' . esc_html__( 'Jezweb Deferred Tracking is enabled', 'elementor-hello-theme-child' ) . ':</strong> ';
	echo esc_html__( 'the legacy Header Box still contains GTM or GA code. Clear those fields in Customizer → Header Box to avoid double-loading.', 'elementor-hello-theme-child' );
	echo '</p></div>';
}
