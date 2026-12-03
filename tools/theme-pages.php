<?php
/**
 * Keep the page copies in theme folders up to date.
 *
 * Every theme carries complete copies of the public pages (pages/), of css/base.css, css/layouts.css
 * and of js/display.js, js/layouts.js, all made from subjects/themes/base/. pages.lock.json records which
 * base version each copy was made from, so after an upgrade this tool can bring the copies you have
 * NOT changed up to date (fixes included) and list the ones you changed, for you to merge by hand.
 *
 *   php tools/theme-pages.php status [<theme>]          what is current, changed by you, out of date, missing
 *   php tools/theme-pages.php update <theme>|--all [--dry-run]
 *                                                       update copies you have not changed; add missing ones
 *   php tools/theme-pages.php force <theme> <file>      replace one changed copy with the base version
 *   php tools/theme-pages.php new <slug> "<Name>" [--from=<theme>]
 *                                                       start a theme: copy a whole theme folder
 *   php tools/theme-pages.php move-old [--dry-run]      move your own themes from assets/themes/ (before
 *                                                       4.8.3) to subjects/themes/; list old copies of
 *                                                       built-in themes there, which can be deleted
 *
 * Exit status: 0 = nothing out of date, 1 = something to update or merge, 2 = usage error.
 */

if ( PHP_SAPI !== 'cli' ) {
	http_response_code( 404 );
	exit;
}

$root   = dirname( __DIR__ );
$themes = $root . '/subjects/themes'; // assets/themes before 4.8.3 (see move-old)
$base   = $themes . '/base';

/** Files every theme copies from base (relative to the theme folder). */
function sp_tp_shared( string $base ): array {
	$out = array( 'css/base.css', 'css/layouts.css', 'js/display.js', 'js/layouts.js' );
	$it  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $base . '/pages', FilesystemIterator::SKIP_DOTS ) );
	foreach ( $it as $f ) {
		$out[] = 'pages/' . str_replace( '\\', '/', substr( $f->getPathname(), strlen( $base . '/pages/' ) ) );
	}
	sort( $out );

	return $out;
}

function sp_tp_hash( string $file ): ?string {
	return is_file( $file ) ? hash_file( 'sha256', $file ) : null;
}

function sp_tp_lock( string $dir ): array {
	$j = is_file( "$dir/pages.lock.json" ) ? json_decode( (string) file_get_contents( "$dir/pages.lock.json" ), true ) : null;

	return is_array( $j['files'] ?? null ) ? $j['files'] : array();
}

function sp_tp_write_lock( string $dir, array $files ): void {
	ksort( $files );
	$j = array(
		'about'        => 'SHA-256 of the base theme files these copies were made from. tools/theme-pages.php uses it to update copies you have not changed.',
		'base_version' => trim( (string) @file_get_contents( dirname( $dir, 3 ) . '/VERSION' ) ) ?: '4.8.0',
		'files'        => $files,
	);
	file_put_contents( "$dir/pages.lock.json", json_encode( $j, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n" );
}

function sp_tp_themes( string $themes ): array {
	$out = array();
	foreach ( scandir( $themes ) ?: array() as $s ) {
		if ( $s !== 'base' && $s[0] !== '.' && is_file( "$themes/$s/theme.json" ) ) {
			$out[] = $s;
		}
	}

	return $out;
}

/**
 * State of each shared file in a theme:
 *  current  – same as base
 *  outdated – you have not changed it, base has changed since: "update" replaces it
 *  changed  – you changed it, base has not: nothing to do
 *  conflict – you changed it and base changed too: merge by hand
 *  missing  – not in the theme: "update" adds it
 */
function sp_tp_status( string $base, string $dir ): array {
	$lock = sp_tp_lock( $dir );
	$out  = array();
	foreach ( sp_tp_shared( $base ) as $rel ) {
		$b = sp_tp_hash( "$base/$rel" );
		$t = sp_tp_hash( "$dir/$rel" );
		$l = $lock[ $rel ] ?? null;
		if ( $t === null ) {
			$out[ $rel ] = 'missing';
		} elseif ( $t === $b ) {
			$out[ $rel ] = 'current';
		} elseif ( $l !== null && $t === $l ) {
			$out[ $rel ] = 'outdated';
		} elseif ( $l !== null && $l === $b ) {
			$out[ $rel ] = 'changed';
		} else {
			$out[ $rel ] = 'conflict';
		}
	}

	return $out;
}

/** Files of the 4.7 $subjects_theme page overrides still in subjects/themes/ (relative paths). */
function sp_tp_legacy_leftovers( string $themes ): array {
	$out = array();
	foreach ( scandir( $themes ) ?: array() as $s ) {
		if ( $s[0] === '.' || ! is_dir( "$themes/$s" ) ) {
			continue;
		}
		if ( ! is_file( "$themes/$s/theme.json" ) ) {
			if ( glob( "$themes/$s/*.php" ) ) {
				$out[] = "subjects/themes/$s"; // e.g. the old custom/ folder
			}
			continue;
		}
		// a theme keeps its PHP in pages/; PHP files or views/ next to theme.json are old copies
		foreach ( array_merge( glob( "$themes/$s/*.php" ) ?: array(), is_dir( "$themes/$s/views" ) ? array( "$themes/$s/views" ) : array() ) as $f ) {
			$out[] = 'subjects/themes/' . $s . '/' . basename( $f );
		}
	}

	return $out;
}

function sp_tp_copy( string $from, string $to ): void {
	if ( ! is_dir( dirname( $to ) ) ) {
		mkdir( dirname( $to ), 0775, true );
	}
	copy( $from, $to );
}

$cmd  = $argv[1] ?? '';
$args = array_slice( $argv, 2 );
$dry  = in_array( '--dry-run', $args, true );
$args = array_values( array_filter( $args, fn( $a ) => $a !== '--dry-run' ) );
$safe = fn( $s ) => (bool) preg_match( '/^[a-z0-9][a-z0-9-]{1,40}$/', (string) $s );

switch ( $cmd ) {
	case 'status':
		$list  = isset( $args[0] ) ? array( $args[0] ) : sp_tp_themes( $themes );
		$todo  = 0;
		foreach ( $list as $slug ) {
			if ( ! $safe( $slug ) || ! is_file( "$themes/$slug/theme.json" ) ) {
				fwrite( STDERR, "Unknown theme: $slug\n" );
				exit( 2 );
			}
			$st = sp_tp_status( $base, "$themes/$slug" );
			$n  = array_count_values( $st );
			printf( "%-22s current %3d  changed by you %3d  out of date %3d  merge by hand %3d  missing %3d\n", $slug,
				$n['current'] ?? 0, $n['changed'] ?? 0, $n['outdated'] ?? 0, $n['conflict'] ?? 0, $n['missing'] ?? 0 );
			foreach ( $st as $rel => $s ) {
				if ( $s !== 'current' ) {
					printf( "    %-9s %s\n", $s, $rel );
				}
				if ( in_array( $s, array( 'outdated', 'conflict', 'missing' ), true ) ) {
					$todo++;
				}
			}
		}
		exit( $todo ? 1 : 0 );

	case 'update':
		$list = ( $args[0] ?? '' ) === '--all' ? sp_tp_themes( $themes ) : array( $args[0] ?? '' );
		$left = 0;
		foreach ( $list as $slug ) {
			if ( ! $safe( $slug ) || ! is_file( "$themes/$slug/theme.json" ) ) {
				fwrite( STDERR, "Usage: theme-pages.php update <theme>|--all [--dry-run]\n" );
				exit( 2 );
			}
			$dir  = "$themes/$slug";
			$lock = sp_tp_lock( $dir );
			foreach ( sp_tp_status( $base, $dir ) as $rel => $s ) {
				if ( $s === 'outdated' || $s === 'missing' ) {
					echo ( $dry ? '[dry run] ' : '' ) . "$slug: " . ( $s === 'missing' ? 'add' : 'update' ) . " $rel\n";
					if ( ! $dry ) {
						sp_tp_copy( "$base/$rel", "$dir/$rel" );
					}
					$lock[ $rel ] = sp_tp_hash( "$base/$rel" );
				} elseif ( $s === 'current' ) {
					$lock[ $rel ] = sp_tp_hash( "$base/$rel" );
				} elseif ( $s === 'conflict' ) {
					echo "$slug: MERGE BY HAND $rel  (compare with subjects/themes/base/$rel, then run: theme-pages.php force $slug $rel  or keep yours)\n";
					$left++;
				}
			}
			if ( ! $dry ) {
				sp_tp_write_lock( $dir, $lock );
			}
		}
		exit( $left ? 1 : 0 );

	case 'force':
		[ $slug, $rel ] = array( $args[0] ?? '', $args[1] ?? '' );
		if ( ! $safe( $slug ) || ! in_array( $rel, sp_tp_shared( $base ), true ) || ! is_file( "$themes/$slug/theme.json" ) ) {
			fwrite( STDERR, "Usage: theme-pages.php force <theme> <file, e.g. pages/guide.php>\n" );
			exit( 2 );
		}
		$dir  = "$themes/$slug";
		$lock = sp_tp_lock( $dir );
		if ( is_file( "$dir/$rel" ) ) {
			copy( "$dir/$rel", "$dir/$rel.bak" );
			echo "Your version saved as $rel.bak\n";
		}
		sp_tp_copy( "$base/$rel", "$dir/$rel" );
		$lock[ $rel ] = sp_tp_hash( "$base/$rel" );
		sp_tp_write_lock( $dir, $lock );
		echo "$slug: $rel replaced with the base version\n";
		exit( 0 );

	case 'new':
		$slug = $args[0] ?? '';
		$name = $args[1] ?? '';
		$from = 'base';
		foreach ( $args as $a ) {
			if ( strpos( $a, '--from=' ) === 0 ) {
				$from = substr( $a, 7 );
			}
		}
		if ( ! $safe( $slug ) || $name === '' || ! $safe( $from ) || ! is_file( "$themes/$from/theme.json" ) || file_exists( "$themes/$slug" ) ) {
			fwrite( STDERR, "Usage: theme-pages.php new <slug> \"<Name>\" [--from=<theme>]  (the folder must not exist yet)\n" );
			exit( 2 );
		}
		$src = realpath( "$themes/$from" );
		$it  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $src, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $f ) {
			$rel = substr( $f->getPathname(), strlen( $src ) + 1 );
			if ( in_array( $rel, array( 'admin.css', 'admin-legacy-dark.css', 'README.md' ), true ) || substr( $rel, -4 ) === '.bak' ) {
				continue;
			}
			sp_tp_copy( $f->getPathname(), "$themes/$slug/$rel" );
		}
		$m = json_decode( (string) file_get_contents( "$themes/$slug/theme.json" ), true );
		$m = array_merge( $m, array( 'name' => $name, 'slug' => $slug, 'version' => '1.0.0', 'description' => "Made from $from.", 'standalone' => true ) );
		if ( $from === 'base' ) {
			$m['extends'] = 'base';
			unset( $m['tokens'] );
		} else {
			$m['extends'] = (string) ( $m['extends'] ?? 'base' );
		}
		unset( $m['preview'] );
		file_put_contents( "$themes/$slug/theme.json", json_encode( $m, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n" );
		// the new copies count as "not changed" until you edit them
		$lock = sp_tp_lock( $src );
		foreach ( sp_tp_shared( $base ) as $rel ) {
			if ( is_file( "$themes/$slug/$rel" ) ) {
				$lock[ $rel ] = $lock[ $rel ] ?? sp_tp_hash( "$base/$rel" );
			}
		}
		sp_tp_write_lock( "$themes/$slug", $lock );
		echo "Created subjects/themes/$slug (from $from). Edit its pages/, css/ and js/, then Admin → Themes → Preview.\n";
		exit( 0 );

	case 'move-old':
		$old   = $root . '/assets/themes';
		$moved = 0;
		$stale = array();
		foreach ( scandir( $old ) ?: array() as $s ) {
			if ( $s[0] === '.' || ! is_file( "$old/$s/theme.json" ) ) {
				continue;
			}
			if ( is_dir( "$themes/$s" ) ) {
				$stale[] = $s; // a built-in theme (or one already moved): the copy in subjects/themes is used
				continue;
			}
			if ( ! $safe( $s ) ) {
				echo "skipped assets/themes/$s: the folder name is not a valid theme slug\n";
				continue;
			}
			echo ( $dry ? 'would move' : 'moved' ) . " assets/themes/$s -> subjects/themes/$s\n";
			if ( ! $dry && ! rename( "$old/$s", "$themes/$s" ) ) {
				fwrite( STDERR, "could not move assets/themes/$s (check file permissions)\n" );
				exit( 1 );
			}
			$moved++;
		}
		if ( $stale ) {
			echo "\nNot used any more (the copies in subjects/themes/ are): assets/themes/" . implode( ', assets/themes/', $stale ) . "\n"
				. "Delete them once you have checked you made no changes there you still need.\n";
		}
		// 4.7-style page copies left by copying 4.8.3 over an older site (not used any more)
		$legacy = sp_tp_legacy_leftovers( $themes );
		if ( $legacy ) {
			echo "\nOld 4.7 page copies, not used since 4.8.3 (delete them):\n  rm -r " . implode( ' ', $legacy ) . "\n";
		}
		echo $moved || $stale || $legacy ? '' : "Nothing in assets/themes/.\n";
		if ( $moved && ! $dry ) {
			echo "\nRun: php tools/theme-pages.php status\n";
		}
		exit( 0 );
}

fwrite( STDERR, "Usage: php tools/theme-pages.php status|update|force|new|move-old …  (see the comment at the top of this file)\n" );
exit( 2 );
