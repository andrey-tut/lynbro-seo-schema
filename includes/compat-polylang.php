<?php
/**
 * Polylang: keep its hreflang honest.
 *
 * Polylang lists an hreflang alternate for every language and, when a page
 * has no translation, falls back to that language's home URL. On a site with
 * a static front page that is not translated into a language, that home is
 * not a real page (it redirects, or lists nothing), so hreflang points at a
 * redirect and Google ignores the whole cluster. Here such entries are
 * dropped: an alternate that is only the home of a non-default language, while
 * the front page has no published translation in that language.
 *
 * Only for Polylang itself. Lynbro Translate answers to Polylang's filter
 * names too, but it already leaves out language roots that are not their own
 * page, and on its sites a language root is a real listing.
 *
 * @package LynbroSeo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Drop alternates that only point at an untranslated language home.
 *
 * Entries are keyed by hreflang code (`da`, `en-GB`), which is not always the
 * Polylang language slug, so a language is recognised by its home URL.
 *
 * @param array<string,string> $hreflangs        hreflang => URL.
 * @param array<string,string> $homes            Language slug => that language's home URL (non-default languages only).
 * @param callable             $front_translated fn(string $slug): bool — the front page has a published translation.
 * @return array<string,string>
 */
function lynbro_seo_polylang_prune_hreflang( $hreflangs, $homes, callable $front_translated ) {
	if ( ! is_array( $hreflangs ) ) {
		return $hreflangs;
	}
	foreach ( $hreflangs as $code => $url ) {
		if ( 'x-default' === (string) $code ) {
			continue;
		}
		foreach ( (array) $homes as $slug => $home ) {
			if ( '' !== (string) $home && trailingslashit( (string) $url ) === trailingslashit( (string) $home ) ) {
				if ( ! $front_translated( (string) $slug ) ) {
					unset( $hreflangs[ $code ] );
				}
				break;
			}
		}
	}
	return $hreflangs;
}

/**
 * Hooked to Polylang's `pll_rel_hreflang_attributes`.
 *
 * @param array<string,string> $hreflangs hreflang => URL.
 * @return array<string,string>
 */
function lynbro_seo_polylang_hreflang_filter( $hreflangs ) {
	if ( defined( 'LYNBRO_TRANSLATE_POLYLANG_API' ) || ! function_exists( 'pll_home_url' ) || ! function_exists( 'pll_default_language' ) || ! function_exists( 'pll_get_post' ) || ! function_exists( 'pll_languages_list' ) ) {
		return $hreflangs;
	}
	// A blog front page is a real listing in every language.
	if ( 'page' !== get_option( 'show_on_front' ) ) {
		return $hreflangs;
	}
	$default = (string) pll_default_language();
	$front   = (int) get_option( 'page_on_front' );
	if ( $front ) {
		// Polylang filters page_on_front to the current language; ask for the default one.
		$in_default = (int) pll_get_post( $front, $default );
		$front      = $in_default ? $in_default : $front;
	}
	if ( ! $front ) {
		return $hreflangs;
	}
	$homes = array();
	foreach ( (array) pll_languages_list() as $slug ) {
		if ( (string) $slug !== $default ) {
			$homes[ (string) $slug ] = (string) pll_home_url( $slug );
		}
	}
	return lynbro_seo_polylang_prune_hreflang(
		$hreflangs,
		$homes,
		static function ( $slug ) use ( $front ) {
			$translated = (int) pll_get_post( $front, $slug );
			return $translated && 'publish' === get_post_status( $translated );
		}
	);
}
add_filter( 'pll_rel_hreflang_attributes', 'lynbro_seo_polylang_hreflang_filter' );
