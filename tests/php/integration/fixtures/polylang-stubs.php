<?php
// Minimal Polylang API stubs for tests.
if ( ! function_exists( 'pll_register_string' ) ) {
	function pll_register_string( $name, $string, $group = 'polylang', $multiline = false ) {
		$GLOBALS['rm_pll_registered'][ $name ] = array( $string, $group, $multiline );
	}
	function pll__( $string ) {
		return '[pll] ' . $string;
	}
}
