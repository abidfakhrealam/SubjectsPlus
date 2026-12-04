<?php
/**
 * Shared admin UI components for the 4.8 pages: page header with breadcrumbs, notices, and form
 * fields generated from the Settings schema (labels, help text, errors linked with
 * aria-describedby / aria-invalid). All output is escaped here.
 */

use SubjectsPlus\Core\Html;
use SubjectsPlus\Core\Settings;

if ( ! function_exists( 'sp_admin_page_start' ) ) {
	function sp_admin_page_start( string $title, string $lead = '', array $crumbs = array() ): string {
		$c = '<nav class="sp-breadcrumbs" aria-label="Breadcrumb"><ol><li><a href="' . Html::e( $GLOBALS['CpanelPath'] ?? '../' ) . 'index.php">Home</a></li>'
		   . '<li><a href="' . Html::e( $GLOBALS['CpanelPath'] ?? '../' ) . 'admin/">Admin</a></li>';
		foreach ( $crumbs as $label => $href ) {
			$c .= '<li><a href="' . Html::e( $href ) . '">' . Html::e( $label ) . '</a></li>';
		}
		$c .= '<li aria-current="page">' . Html::e( $title ) . '</li></ol></nav>';

		return '<div class="sp-admin-page">' . $c . '<h1>' . Html::e( $title ) . '</h1>' . ( $lead !== '' ? '<p class="sp-lead">' . Html::e( $lead ) . '</p>' : '' );
	}

	function sp_admin_notice( string $text, string $kind = 'success' ): string {
		return '<div class="sp-notice sp-notice--' . Html::e( $kind ) . '" role="' . ( $kind === 'error' ? 'alert' : 'status' ) . '">' . Html::e( $text ) . '</div>';
	}

	/** One form field for a Settings key. Form names are "s[<key with dots as __>]". */
	function sp_admin_field( string $key, $value, array $errors = array(), string $help = '' ): string {
		$def = Settings::schema()[ $key ] ?? null;
		if ( ! $def ) {
			return '';
		}
		list( $type, $label, , $opt ) = $def;
		$id    = 'f-' . str_replace( '.', '-', $key );
		$name  = 's[' . str_replace( '.', '__', $key ) . ']';
		$err   = $errors[ $key ] ?? '';
		$desc  = array();
		$extra = '';
		if ( $help !== '' ) {
			$desc[] = $id . '-help';
			$extra .= '<span class="sp-help" id="' . $id . '-help">' . Html::e( $help ) . '</span>';
		}
		if ( $err !== '' ) {
			$desc[] = $id . '-err';
			$extra .= '<span class="sp-field-error" id="' . $id . '-err">' . Html::e( $err ) . '</span>';
		}
		$aria = ( $desc ? ' aria-describedby="' . implode( ' ', $desc ) . '"' : '' ) . ( $err !== '' ? ' aria-invalid="true"' : '' );
		$v    = is_scalar( $value ) ? (string) $value : '';
		switch ( $type ) {
			case 'hours':
				$ctl   = '<input type="text" id="' . $id . '" name="' . $name . '" value="' . Html::e( $v ) . '" placeholder="08:00-22:00" size="24"' . $aria . '>';
				break;
			case 'hours_exceptions':
				$ctl   = '<textarea id="' . $id . '" name="' . $name . '" rows="5" placeholder="2026-12-25 closed Christmas&#10;2026-12-24 09:00-13:00 Christmas Eve"' . $aria . '>' . Html::e( $v ) . '</textarea>';
				$extra = '<span class="sp-help">One day per line: the date (YYYY-MM-DD), then “closed” or the hours, then an optional note shown to visitors.</span>' . $extra;
				break;
			case 'textarea':
			case 'rich':
				$ctl = '<textarea id="' . $id . '" name="' . $name . '" rows="' . ( $type === 'rich' ? 5 : 3 ) . '"' . $aria . '>' . Html::e( $v ) . '</textarea>';
				if ( $type === 'rich' ) {
					$extra = '<span class="sp-help">Allowed: paragraphs, bold, italic, lists, headings and links. Other markup is removed.</span>' . $extra;
				}
				break;
			case 'enum':
			case 'timezone':
			case 'font':
			case 'theme':
				$opts = array();
				if ( $type === 'enum' ) {
					foreach ( $opt as $o ) {
						$opts[ $o ] = $key === 'institution.org_type' ? Settings::ORG_TYPES[ $o ] : ( Settings::ENUM_LABELS[ $key ][ $o ] ?? ucfirst( $o ) );
					}
				} elseif ( $type === 'timezone' ) {
					$opts = array( '' => '(server default)' ) + array_combine( \DateTimeZone::listIdentifiers(), \DateTimeZone::listIdentifiers() );
				} elseif ( $type === 'font' ) {
					$opts = array( '' => '(theme default)' );
					foreach ( Settings::FONTS as $k => $f ) {
						$opts[ $k ] = $f[0];
					}
				} else {
					foreach ( \SubjectsPlus\Core\ThemeManager::choosable() as $slug => $m ) {
						$opts[ $slug ] = $m['name'];
					}
				}
				$ctl = '<select id="' . $id . '" name="' . $name . '"' . $aria . '>';
				foreach ( $opts as $k => $l ) {
					$ctl .= '<option value="' . Html::e( $k ) . '"' . ( (string) $k === $v ? ' selected' : '' ) . '>' . Html::e( $l ) . '</option>';
				}
				$ctl .= '</select>';
				break;
			case 'bool':
				return '<div class="sp-field' . ( $err ? ' sp-field--error' : '' ) . '"><span><input type="hidden" name="' . $name . '" value="0">'
					. '<input type="checkbox" id="' . $id . '" name="' . $name . '" value="1"' . ( $value ? ' checked' : '' ) . $aria . '> '
					. '<label for="' . $id . '">' . Html::e( $label ) . '</label></span>' . $extra . '</div>';
			case 'color':
				$ctl = '<span class="sp-cluster"><input type="color" id="' . $id . '-picker" value="' . Html::e( $v !== '' ? $v : '#1f4e79' ) . '" aria-label="' . Html::e( $label ) . ' (picker)" data-sp-color-for="' . $id . '">'
				     . '<input type="text" id="' . $id . '" name="' . $name . '" value="' . Html::e( $v ) . '" placeholder="theme default" pattern="#[0-9a-fA-F]{6}" size="9"' . $aria . '></span>';
				$extra = '<span class="sp-help">Leave empty to use the theme\'s own colour. Text colours are adjusted automatically to stay readable.</span>' . $extra;
				break;
			case 'int':
				$ctl = '<input type="number" id="' . $id . '" name="' . $name . '" value="' . Html::e( $v ) . '" min="' . (int) $opt[0] . '" max="' . (int) $opt[1] . '"' . $aria . '>';
				break;
			case 'links':
			case 'social':
				$rows = is_array( $value ) ? array_values( $value ) : array();
				$max  = (int) $opt;
				$ctl  = '<fieldset><legend>' . Html::e( $label ) . '</legend>';
				for ( $i = 0; $i < min( $max, count( $rows ) + 3 ); $i++ ) {
					$r = $rows[ $i ] ?? array();
					if ( $type === 'links' ) {
						$ctl .= '<div class="sp-repeat-row"><label class="sp-visually-hidden" for="' . $id . '-l' . $i . '">Label ' . ( $i + 1 ) . '</label><input type="text" id="' . $id . '-l' . $i . '" name="' . $name . '[' . $i . '][label]" value="' . Html::e( $r['label'] ?? '' ) . '" placeholder="Label">'
						      . '<label class="sp-visually-hidden" for="' . $id . '-u' . $i . '">Address ' . ( $i + 1 ) . '</label><input type="text" id="' . $id . '-u' . $i . '" name="' . $name . '[' . $i . '][url]" value="' . Html::e( $r['url'] ?? '' ) . '" placeholder="databases.php or https://…"></div>';
					} else {
						$ctl .= '<div class="sp-repeat-row"><label class="sp-visually-hidden" for="' . $id . '-n' . $i . '">Network ' . ( $i + 1 ) . '</label><select id="' . $id . '-n' . $i . '" name="' . $name . '[' . $i . '][network]">';
						foreach ( Settings::SOCIAL as $k => $l ) {
							$ctl .= '<option value="' . $k . '"' . ( ( $r['network'] ?? '' ) === $k ? ' selected' : '' ) . '>' . Html::e( $l ) . '</option>';
						}
						$ctl .= '</select><label class="sp-visually-hidden" for="' . $id . '-u' . $i . '">Address ' . ( $i + 1 ) . '</label><input type="url" id="' . $id . '-u' . $i . '" name="' . $name . '[' . $i . '][url]" value="' . Html::e( $r['url'] ?? '' ) . '" placeholder="https://…"></div>';
					}
				}
				$ctl .= '<span class="sp-help">Empty rows are ignored. Save to get more empty rows (up to ' . $max . ').</span></fieldset>';

				return '<div class="sp-field' . ( $err ? ' sp-field--error' : '' ) . '" style="grid-column:1/-1">' . $ctl . $extra . '</div>';
			case 'widgets':
				$ctl = '<fieldset><legend>' . Html::e( $label ) . '</legend>';
				foreach ( Settings::WIDGETS as $k => $l ) {
					$ctl .= '<span><input type="checkbox" id="' . $id . '-' . $k . '" name="' . $name . '[]" value="' . $k . '"' . ( is_array( $value ) && in_array( $k, $value, true ) ? ' checked' : '' ) . '> <label for="' . $id . '-' . $k . '">' . Html::e( $l ) . '</label></span><br>';
				}

				return '<div class="sp-field">' . $ctl . '</fieldset>' . $extra . '</div>';
			default:
				$it  = $type === 'url' ? 'url' : ( $type === 'email' ? 'email' : 'text' );
				$ctl = '<input type="' . ( $it === 'url' ? 'text' : $it ) . '" id="' . $id . '" name="' . $name . '" value="' . Html::e( $v ) . '"' . ( $type === 'url' ? ' inputmode="url" placeholder="https://…"' : '' ) . $aria . '>';
		}

		return '<div class="sp-field' . ( $err ? ' sp-field--error' : '' ) . '"><label for="' . $id . '">' . Html::e( $label ) . '</label>' . $ctl . $extra . '</div>';
	}

	/** Posted "s[...]" values back to Settings keys. */
	function sp_admin_posted_settings( array $keys ): array {
		$in  = is_array( $_POST['s'] ?? null ) ? $_POST['s'] : array();
		$out = array();
		foreach ( $keys as $k ) {
			$f = str_replace( '.', '__', $k );
			if ( array_key_exists( $f, $in ) ) {
				$out[ $k ] = $in[ $f ];
			} elseif ( ( Settings::schema()[ $k ][0] ?? '' ) === 'widgets' ) {
				$out[ $k ] = array();
			}
		}

		return $out;
	}

	function sp_admin_keys( array $groups ): array {
		return array_keys( array_filter( Settings::schema(), fn( $d ) => in_array( $d[2], $groups, true ) ) );
	}
}
