<?php
/**
 * Lo mínimo de WordPress para cargar la lógica pura del plugin en consola.
 * Si una prueba necesita más que esto, esa lógica no es pura: va en la
 * prueba de integración (WordPress Playground).
 */
define( 'ABSPATH', __DIR__ . '/' );
define( 'SEOS_URL', 'http://ejemplo.test/wp-content/plugins/tidy-seo/' );
define( 'SEOS_DIR', dirname( __DIR__ ) . '/' );

$GLOBALS['seos_test_options'] = array();

function __( $t, $d = null ) { return $t; }
function esc_html__( $t, $d = null ) { return $t; }
function is_admin() { return false; }
function add_filter() { return true; }
function add_action() { return true; }
function get_option( $k, $def = false ) { return array_key_exists( $k, $GLOBALS['seos_test_options'] ) ? $GLOBALS['seos_test_options'][ $k ] : $def; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function wp_basename( $p, $s = '' ) { return basename( $p, $s ); }
function trailingslashit( $s ) { return rtrim( $s, '/' ) . '/'; }

require SEOS_DIR . 'modules/images/images.php';
