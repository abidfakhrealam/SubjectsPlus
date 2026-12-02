<?php
namespace SubjectsPlus\Core;

/** Output encoding and server-side sanitising helpers for the platform layer. */
final class Html {
	public static function e( $v ): string {
		return htmlspecialchars( (string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}

	/** Attribute value for a URL that has already passed Settings::validUrl(). */
	public static function url( string $url ): string {
		return self::e( $url );
	}

	/**
	 * Small allow-list for administrator-entered text shown on public pages (footer, statements,
	 * homepage introduction): paragraphs, line breaks, emphasis, lists, headings h2–h4 and links
	 * (http, https, mailto only; rel="noopener noreferrer" added to external targets).
	 */
	public static function sanitizeLimited( string $html ): string {
		static $p = null;
		if ( $p === null ) {
			$c = \HTMLPurifier_Config::createDefault();
			$c->set( 'HTML.Allowed', 'p,br,strong,b,em,i,u,ul,ol,li,h2,h3,h4,a[href|title],blockquote,abbr[title]' );
			$c->set( 'URI.AllowedSchemes', array( 'http' => true, 'https' => true, 'mailto' => true ) );
			$c->set( 'Attr.AllowedFrameTargets', array() );
			$c->set( 'HTML.TargetNoopener', true );
			$c->set( 'AutoFormat.RemoveEmpty', true );
			$c->set( 'HTML.DefinitionID', 'sp-limited' );
			$c->set( 'HTML.DefinitionRev', 1 );
			$dir = dirname( __DIR__, 3 ) . '/assets/cache/htmlpurifier';
			if ( is_dir( $dir ) && is_writable( $dir ) ) {
				$c->set( 'Cache.SerializerPath', $dir );
			} else {
				$c->set( 'Cache.DefinitionImpl', null );
			}
			$p = new \HTMLPurifier( $c );
		}

		return trim( $p->purify( $html ) );
	}
}
