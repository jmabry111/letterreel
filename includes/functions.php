<?php
/**
 * Helpers used by the block's server-side render.
 *
 * @package LetterReel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Splits a string into characters (UTF-8 aware).
 *
 * @param string $text Text to split.
 * @return string[]
 */
function letterreel_chars( $text ) {
	$chars = preg_split( '//u', (string) $text, -1, PREG_SPLIT_NO_EMPTY );
	return is_array( $chars ) ? $chars : array();
}

/**
 * Splits the block text into characters, keeping <sup> and <sub>. Any other HTML is removed.
 * Leading and trailing spaces are dropped.
 *
 * @param string $text Text from the block settings.
 * @return array[] Each item: 'c' => one character, 'k' => '' (normal), 'sup' or 'sub'.
 */
function letterreel_segments( $text ) {
	// Like wp_strip_all_tags(): drop <script> and <style> together with their contents.
	$text  = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $text );
	$parts = preg_split( '#(</?(?:sup|sub)\s*>)#i', $text, -1, PREG_SPLIT_DELIM_CAPTURE );
	$kind  = '';
	$out   = array();
	foreach ( (array) $parts as $i => $part ) {
		if ( $i % 2 ) {
			$kind = ( '/' === substr( $part, 1, 1 ) ) ? '' : strtolower( trim( $part, "<> \t\n\r" ) );
			continue;
		}
		// wp_kses with no allowed tags removes HTML without trimming spaces; then turn &amp; etc. back into characters.
		$plain = html_entity_decode( wp_kses( $part, array() ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		foreach ( letterreel_chars( $plain ) as $char ) {
			$out[] = array(
				'c' => $char,
				'k' => $kind,
			);
		}
	}
	while ( $out && ' ' === $out[0]['c'] ) {
		array_shift( $out );
	}
	while ( $out && ' ' === $out[ count( $out ) - 1 ]['c'] ) {
		array_pop( $out );
	}
	return $out;
}

/**
 * The text for screen readers: escaped, with <sup> and <sub> kept.
 *
 * @param array[] $segments From letterreel_segments().
 * @return string HTML.
 */
function letterreel_segments_html( $segments ) {
	$html = '';
	$open = '';
	foreach ( $segments as $seg ) {
		if ( $seg['k'] !== $open ) {
			$html .= ( $open ? '</' . $open . '>' : '' ) . ( $seg['k'] ? '<' . $seg['k'] . '>' : '' );
			$open  = $seg['k'];
		}
		$html .= esc_html( $seg['c'] );
	}
	return $html . ( $open ? '</' . $open . '>' : '' );
}

/**
 * Estimated width of the word in em, so CSS can fit it to its container before any JavaScript runs.
 * Uses the real letter widths of the bundled font; for the theme's font it uses an average
 * (the front-end script then measures the exact width).
 *
 * @param string[] $chars       Characters of the word.
 * @param string   $font_source 'bundled' or 'theme'.
 * @param float[]  $scales      Optional size of each character (0.5 for <sup>/<sub>), same keys as $chars.
 * @return float
 */
function letterreel_word_width( $chars, $font_source, $scales = array() ) {
	static $widths = null;
	if ( 'bundled' !== $font_source ) {
		$total = 0;
		foreach ( array_keys( $chars ) as $i ) {
			$total += 0.6 * ( isset( $scales[ $i ] ) ? $scales[ $i ] : 1 );
		}
		return max( 1.0, $total );
	}
	if ( null === $widths ) {
		$widths = include LETTERREEL_DIR . 'includes/font-widths.php';
	}
	$total = 0;
	foreach ( $chars as $i => $char ) {
		$code   = function_exists( 'mb_ord' ) ? mb_ord( $char, 'UTF-8' ) : ord( $char );
		$total += ( isset( $widths[ $code ] ) ? $widths[ $code ] : 750 ) * ( isset( $scales[ $i ] ) ? $scales[ $i ] : 1 );
	}
	return max( 1.0, $total / 1000 );
}

/**
 * Returns a usable image URL for a letter: a large size when the theme registers one, else the original.
 *
 * @param int $attachment_id Attachment ID.
 * @return string Empty string when the image does not exist.
 */
function letterreel_photo_url( $attachment_id ) {
	foreach ( array( '1536x1536', 'large', 'full' ) as $size ) {
		$src = wp_get_attachment_image_src( $attachment_id, $size );
		if ( $src && ! empty( $src[0] ) ) {
			return $src[0];
		}
	}
	return '';
}

/**
 * Returns a color that is safe to put in an inline style, or '' if the value is not one.
 * Accepts hex colors, CSS variables (theme palettes such as var(--global-palette1)),
 * and rgb()/rgba()/hsl()/hsla() values.
 *
 * @param mixed $value Raw color from the block settings.
 * @return string
 */
function letterreel_css_color( $value ) {
	if ( ! is_string( $value ) ) {
		return '';
	}
	$value = trim( $value );
	$hex   = sanitize_hex_color( $value );
	if ( $hex ) {
		return $hex;
	}
	if ( preg_match( '/^var\(--[A-Za-z0-9_-]+\)$/', $value ) || preg_match( '/^(rgb|rgba|hsl|hsla)\([0-9.,%\s\/]+\)$/i', $value ) ) {
		return $value;
	}
	return '';
}

/**
 * Clamps a focal-point coordinate to 0..1.
 *
 * @param mixed $value    Raw value.
 * @param float $fallback Used when the value is missing.
 * @return float
 */
function letterreel_unit( $value, $fallback ) {
	if ( ! is_numeric( $value ) ) {
		return $fallback;
	}
	return max( 0.0, min( 1.0, (float) $value ) );
}
