<?php
/**
 * The one rich-text editor of SubjectsPlus (Quill 2), server side.
 *
 * Every editing screen calls Editor::render(), which outputs a plain <textarea> carrying data
 * attributes; assets/js/editor/sp-editor.js turns it into the visual editor. Without JavaScript
 * the textarea stays usable as an HTML field, so nothing depends on the script loading.
 *
 * Content preservation: Quill keeps a document model narrower than HTML. Content that the model
 * cannot represent (tables, iframes, inline styles, classes, comments, <hr>, named anchors …)
 * opens in HTML mode instead of being imported and silently stripped. isVisualSafe() decides
 * this; assets/js/editor/sp-editor.js has the identical rule (SPEditor.isVisualSafe), and both
 * are tested against tests/fixtures/editor-html.json. Stored content is never rewritten unless
 * somebody actually edits it.
 */

namespace SubjectsPlus\Core;

final class Editor {
	/** Toolbar profiles (the buttons are defined in sp-editor.js). */
	public const PROFILES = array( 'full', 'basic', 'text', 'image' );

	/** Who may switch an editor to HTML mode (Institution Settings → Editing). */
	public const HTML_SOURCE = array( 'everyone', 'admins', 'nobody' );

	/** Elements Quill represents without loss => attributes allowed on them. */
	private const ELEMENTS = array(
		'p' => array( 'style', 'class' ), 'div' => array( 'style', 'class' ), 'br' => array(),
		'h1' => array( 'style', 'class' ), 'h2' => array( 'style', 'class' ), 'h3' => array( 'style', 'class' ),
		'h4' => array( 'style', 'class' ), 'h5' => array( 'style', 'class' ), 'h6' => array( 'style', 'class' ),
		'blockquote' => array( 'style', 'class' ), 'pre' => array( 'data-language' ),
		'ul' => array(), 'ol' => array(), 'li' => array( 'style', 'class', 'data-list' ),
		'strong' => array(), 'b' => array(), 'em' => array(), 'i' => array(), 'u' => array(),
		's' => array(), 'strike' => array(), 'sub' => array(), 'sup' => array(), 'code' => array(),
		'a' => array( 'href', 'target', 'rel' ), 'img' => array( 'src', 'alt', 'width', 'height', 'style' ),
		'span' => array( 'class', 'contenteditable', 'style' ),
	);

	private static bool $assetsDone = false;

	/**
	 * The editor field. $name is the form field name (and, unless $opts['id'] is given, the id that
	 * scripts use to read the editor). Options: id, label (accessible name), height (px),
	 * placeholder.
	 */
	public static function render( string $name, ?string $html, string $profile = 'basic', array $opts = array() ): string {
		$html    = (string) $html;
		$profile = in_array( $profile, self::PROFILES, true ) ? $profile : 'basic';
		$id      = (string) ( $opts['id'] ?? $name );
		$label   = (string) ( $opts['label'] ?? 'Content' );
		$height  = max( 80, min( 1200, (int) ( $opts['height'] ?? ( $profile === 'image' ? 160 : 260 ) ) ) );
		$visual  = self::isVisualSafe( $html );
		$canHtml = self::htmlSourceAllowed();
		$attrs   = array(
			'id'                    => $id,
			'name'                  => $name,
			'class'                 => 'sp-editor',
			'rows'                  => (string) max( 4, intdiv( $height, 22 ) ),
			'aria-label'            => $label,
			'data-sp-editor'        => $profile,
			'data-sp-mode'          => $visual ? 'visual' : 'html',
			'data-sp-html'          => $canHtml ? '1' : '0',
			'data-sp-height'        => (string) $height,
			'data-sp-upload'        => self::uploadUrl(),
			'data-sp-csrf'          => function_exists( 'sp_csrf_token' ) ? sp_csrf_token() : '',
		);
		if ( isset( $opts['placeholder'] ) ) {
			$attrs['data-sp-placeholder'] = (string) $opts['placeholder'];
		}
		$note = '';
		if ( ! $visual && ! $canHtml ) {
			// The content cannot go into the visual editor and this person may not edit HTML:
			// show it read-only so it is submitted unchanged.
			$attrs['readonly']         = 'readonly';
			$attrs['aria-describedby'] = $id . '-locked';
			$note = '<p class="sp-editor-locked" id="' . Html::e( $id ) . '-locked">'
				. Html::e( 'This content uses formatting (for example tables or embedded media) that only the HTML mode can keep. Ask an administrator to edit it.' ) . '</p>';
		}
		$out = '';
		foreach ( $attrs as $k => $v ) {
			$out .= ' ' . $k . '="' . Html::e( $v ) . '"';
		}

		return self::assets() . '<div class="sp-editor-field">' . $note . '<textarea' . $out . '>'
			. htmlspecialchars( $html, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) . '</textarea></div>';
	}

	/**
	 * <link>/<script> tags for the editor, once per page. Not repeated in responses to AJAX
	 * requests (the page that asked already has them). Returns '' when the bundled Quill files
	 * fail their integrity check: the fields then stay plain HTML textareas.
	 */
	public static function assets( bool $force = false ): string {
		if ( self::$assetsDone && ! $force ) {
			return '';
		}
		self::$assetsDone = true;
		if ( ! $force && strtolower( (string) ( $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '' ) ) === 'xmlhttprequest' ) {
			return '';
		}
		if ( ! self::vendorVerified() ) {
			error_log( 'SubjectsPlus editor: assets/vendor/quill failed its integrity check; editors fall back to HTML textareas.' );

			return '';
		}
		$base = self::assetBase();
		$v    = function_exists( 'sp_asset_v' ) ? sp_asset_v() : '';

		return '<link rel="stylesheet" href="' . Html::e( $base . 'assets/vendor/quill/quill.snow.css' . $v ) . '">'
			. '<link rel="stylesheet" href="' . Html::e( $base . 'assets/css/admin/sp-editor.css' . $v ) . '">'
			. '<script src="' . Html::e( $base . 'assets/vendor/quill/quill.js' . $v ) . '"></script>'
			. '<script src="' . Html::e( $base . 'assets/js/editor/sp-editor.js' . $v ) . '"></script>';
	}

	/** Mark the assets as already printed (pages that put them in <head> themselves). */
	public static function assetsPrinted(): void {
		self::$assetsDone = true;
	}

	public static function vendorVerified(): bool {
		static $ok = null;
		if ( $ok !== null ) {
			return $ok;
		}
		$dir      = dirname( __DIR__, 3 ) . '/assets/vendor/quill';
		$manifest = json_decode( (string) @file_get_contents( $dir . '/integrity.json' ), true );
		$ok       = is_array( $manifest ) && isset( $manifest['files'] ) && is_array( $manifest['files'] );
		foreach ( array( 'quill.js', 'quill.snow.css' ) as $f ) {
			$expected = $ok ? ( $manifest['files'][ $f ] ?? '' ) : '';
			if ( ! $ok || ! is_string( $expected ) || ! is_file( "$dir/$f" ) || ! hash_equals( $expected, (string) hash_file( 'sha256', "$dir/$f" ) ) ) {
				$ok = false;
			}
		}

		return $ok;
	}

	public static function htmlSourceAllowed(): bool {
		$mode = (string) Settings::get( 'editor.html_source', 'everyone' );
		if ( $mode === 'nobody' ) {
			return false;
		}
		if ( $mode === 'admins' ) {
			return ! empty( $_SESSION['admin'] ) && (int) $_SESSION['admin'] === 1;
		}

		return true;
	}

	/** Can the visual editor hold this HTML without losing anything that matters? */
	public static function isVisualSafe( string $html ): bool {
		return self::unsupported( $html ) === array();
	}

	/**
	 * What the visual editor could not keep, as short human-readable reasons (empty = safe).
	 * Must agree with SPEditor.unsupported() in sp-editor.js.
	 */
	public static function unsupported( string $html ): array {
		if ( trim( $html ) === '' ) {
			return array();
		}
		if ( strlen( $html ) > 1048576 ) {
			return array( 'content larger than 1 MB' );
		}
		if ( strpos( $html, '<' ) === false ) {
			return array(); // plain text
		}
		$why = array();
		if ( preg_match( '/<!--|<!\[CDATA\[|<\?/', $html ) ) {
			$why['comment'] = 'HTML comments';
		}
		$prev = libxml_use_internal_errors( true );
		try {
			$dom = new \DOMDocument( '1.0', 'UTF-8' );
			$dom->loadHTML( '<?xml encoding="UTF-8"><html><body><div id="sp-editor-root">' . $html . '</div></body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_HTML_NODEFDTD );
			$root = $dom->getElementById( 'sp-editor-root' );
			if ( ! $root ) {
				return array( 'unreadable HTML' );
			}
			self::walk( $root, $why );
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors( $prev );
		}

		return array_values( $why );
	}

	private static function walk( \DOMNode $node, array &$why ): void {
		foreach ( $node->childNodes as $child ) {
			if ( $child instanceof \DOMComment ) {
				$why['comment'] = 'HTML comments';
				continue;
			}
			if ( ! $child instanceof \DOMElement ) {
				continue;
			}
			$tag = strtolower( $child->tagName );
			if ( ! isset( self::ELEMENTS[ $tag ] ) ) {
				$why[ 'tag:' . $tag ] = '<' . $tag . '> elements';
				continue;
			}
			foreach ( $child->attributes as $attr ) {
				$name  = strtolower( $attr->name );
				$value = trim( $attr->value );
				if ( ! in_array( $name, self::ELEMENTS[ $tag ], true ) || ! self::attributeOk( $tag, $name, $value ) ) {
					$why[ 'attr:' . $tag . '.' . $name ] = $name . '="…" on <' . $tag . '>';
				}
			}
			if ( $tag === 'a' && ! $child->hasAttribute( 'href' ) ) {
				$why['anchor'] = 'named anchors (<a> without a link)';
			}
			if ( $tag === 'img' && ! $child->hasAttribute( 'src' ) ) {
				$why['img'] = 'images without an address';
			}
			self::walk( $child, $why );
		}
	}

	private static function attributeOk( string $tag, string $name, string $value ): bool {
		switch ( $name ) {
			case 'href':
				return self::urlOk( $value, false );
			case 'src':
				return self::urlOk( $value, true );
			case 'target':
				return $value === '_blank';
			case 'rel':
				return (bool) preg_match( '/^(noopener|noreferrer|nofollow)( (noopener|noreferrer|nofollow))*$/i', $value );
			case 'alt':
				return true;
			case 'width':
			case 'height':
				return (bool) preg_match( '/^\d{1,4}(px)?$/', $value );
			case 'data-list':
				return in_array( $value, array( 'bullet', 'ordered' ), true );
			case 'data-language':
				return (bool) preg_match( '/^[a-z0-9-]{1,30}$/', $value );
			case 'contenteditable':
				return $tag === 'span';
			case 'class':
				return self::classOk( $tag, $value );
			case 'style':
				return self::styleOk( $tag, $value );
		}

		return false;
	}

	/** Classes the editor itself writes (Quill 2 list/align/indent, older editor token chips). */
	private static function classOk( string $tag, string $value ): bool {
		foreach ( preg_split( '/\s+/', $value, -1, PREG_SPLIT_NO_EMPTY ) as $c ) {
			$ok = ( $tag === 'span' && ( preg_match( '/^subsplus_[a-z_]+$/', $c ) || $c === 'ql-ui' ) )
				|| ( $tag !== 'span' && preg_match( '/^ql-(align-(left|center|right|justify)|indent-[1-8])$/', $c ) )
				|| ( $tag === 'div' && preg_match( '/^ql-code-block(-container)?$/', $c ) );
			if ( ! $ok ) {
				return false;
			}
		}

		return true;
	}

	/** text-align on blocks; width/height in px on images; the old token chips' background. */
	private static function styleOk( string $tag, string $value ): bool {
		foreach ( array_filter( array_map( 'trim', explode( ';', $value ) ) ) as $decl ) {
			$parts = array_map( 'trim', explode( ':', $decl, 2 ) );
			if ( count( $parts ) !== 2 ) {
				return false;
			}
			list( $prop, $val ) = array( strtolower( $parts[0] ), strtolower( $parts[1] ) );
			$ok = ( $tag === 'img' && in_array( $prop, array( 'width', 'height' ), true ) && preg_match( '/^\d{1,4}px$/', $val ) )
				|| ( $tag === 'span' && $prop === 'background' && preg_match( '/^#[0-9a-f]{3,6}$/', $val ) )
				|| ( ! in_array( $tag, array( 'img', 'span' ), true ) && $prop === 'text-align' && in_array( $val, array( 'left', 'center', 'right', 'justify' ), true ) );
			if ( ! $ok ) {
				return false;
			}
		}

		return true;
	}

	/** The URL rules of the editor's link and image formats (relative addresses are kept). */
	public static function urlOk( string $url, bool $image ): bool {
		$url = trim( html_entity_decode( $url, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( $url === '' || preg_match( '/[\x00-\x1f\x7f]/', $url ) ) {
			return false;
		}
		if ( preg_match( '/^([a-z][a-z0-9+.\-]*):/i', $url, $m ) ) {
			$scheme = strtolower( $m[1] );

			return $image ? in_array( $scheme, array( 'http', 'https' ), true ) : in_array( $scheme, array( 'http', 'https', 'mailto', 'tel' ), true );
		}

		return true; // relative, root-relative, protocol-relative, #fragment, ?query
	}

	public static function uploadUrl(): string {
		return self::assetBase() . 'control/editor-upload.php';
	}

	/** Path of the SubjectsPlus root as seen by the browser (works from any control/ page). */
	private static function assetBase(): string {
		if ( function_exists( 'getRewriteBase' ) && isset( $_SERVER['REQUEST_URI'] ) ) {
			return getRewriteBase();
		}

		return '/';
	}
}
