<?php
/**
 * Keep the page copies in theme folders up to date.
 *
 * A SPARSE theme ("sparse": true in theme.json, all built-in themes from 4.8.4) holds only the files it
 * changes; every other page, stylesheet and script comes from the theme it extends and from base, so fixes
 * reach it with no action. A FULL theme carries copies of the public pages (pages/), css/base.css,
 * css/layouts.css, js/display.js and js/layouts.js made from subjects/themes/base/. pages.lock.json records which
 * base version each copy was made from, so after an upgrade this tool can bring the copies you have
 * NOT changed up to date (fixes included) and list the ones you changed, for you to merge by hand.
 *
 *   php tools/theme-pages.php status [<theme>]          what is current, changed by you, out of date, missing
 *   php tools/theme-pages.php update <theme>|--all [--dry-run]
 *                                                       update copies you have not changed; add missing ones
 *   php tools/theme-pages.php force <theme> <file>      replace one changed copy with the base version
 *   php tools/theme-pages.php new <slug> "<Name>" [--from=<theme>] [--full]
 *                                                       start a theme: a SPARSE theme (theme.json and
 *                                                       css/theme.css, everything else from --from and
 *                                                       base), or with --full a copy of every file
 *   php tools/theme-pages.php slim <theme>|--all [--dry-run]
 *                                                       make a theme sparse: delete the copies you have
 *                                                       not changed, so base's versions (and their fixes)
 *                                                       are used
 *   php tools/theme-pages.php retired [--dry-run]       delete the folders of the built-in themes removed in 4.8.5
 *                                                       (kept, and listed, when they hold files of your own)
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

/** Hashes of the files base shipped in earlier releases (tools/theme-pages-history.json), by relative path. */
function sp_tp_history(): array {
	static $h = null;
	if ( $h === null ) {
		$j = json_decode( (string) @file_get_contents( __DIR__ . '/theme-pages-history.json' ), true );
		$h = is_array( $j['files'] ?? null ) ? $j['files'] : array();
	}

	return $h;
}

function sp_tp_manifest( string $dir ): array {
	$m = json_decode( (string) @file_get_contents( "$dir/theme.json" ), true );

	return is_array( $m ) ? $m : array();
}

function sp_tp_is_sparse( string $dir ): bool {
	return ! empty( sp_tp_manifest( $dir )['sparse'] );
}

function sp_tp_write_manifest( string $dir, array $m ): void {
	file_put_contents( "$dir/theme.json", json_encode( $m, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n" );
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
 *  missing  – not in a full theme: "update" adds it
 *  inherited – not in a sparse theme: base's file is used (nothing to do)
 */
function sp_tp_status( string $base, string $dir ): array {
	$lock   = sp_tp_lock( $dir );
	$sparse = sp_tp_is_sparse( $dir );
	$old    = sp_tp_history();
	$out  = array();
	foreach ( sp_tp_shared( $base ) as $rel ) {
		$b = sp_tp_hash( "$base/$rel" );
		$t = sp_tp_hash( "$dir/$rel" );
		$l = $lock[ $rel ] ?? null;
		if ( $t === null ) {
			$out[ $rel ] = $sparse ? 'inherited' : 'missing';
		} elseif ( $t === $b ) {
			$out[ $rel ] = 'current';
		} elseif ( in_array( $t, $old[ $rel ] ?? array(), true ) ) {
			// exactly a file an earlier release shipped in base: an old copy nobody changed (its lock entry
			// may be gone, for example when a new release was unpacked over the old folder)
			$out[ $rel ] = 'outdated';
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
			printf( "%-22s %-6s current %3d  changed by you %3d  out of date %3d  merge by hand %3d  missing %3d  from base %3d\n", $slug,
				sp_tp_is_sparse( "$themes/$slug" ) ? 'sparse' : 'full',
				$n['current'] ?? 0, $n['changed'] ?? 0, $n['outdated'] ?? 0, $n['conflict'] ?? 0, $n['missing'] ?? 0, $n['inherited'] ?? 0 );
			foreach ( $st as $rel => $s ) {
				if ( $s !== 'current' && $s !== 'inherited' ) {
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
		$full = in_array( '--full', $args, true );
		foreach ( $args as $a ) {
			if ( strpos( $a, '--from=' ) === 0 ) {
				$from = substr( $a, 7 );
			}
		}
		if ( ! $safe( $slug ) || $name === '' || ! $safe( $from ) || ! is_file( "$themes/$from/theme.json" ) || file_exists( "$themes/$slug" ) ) {
			fwrite( STDERR, "Usage: theme-pages.php new <slug> \"<Name>\" [--from=<theme>] [--full]  (the folder must not exist yet)\n" );
			exit( 2 );
		}
		$src = realpath( "$themes/$from" );
		if ( ! $full ) {
			// sparse: a manifest that extends the chosen theme, and an empty stylesheet for your changes
			mkdir( "$themes/$slug/css", 0775, true );
			file_put_contents( "$themes/$slug/css/theme.css", "/* $name: your styles. Everything else comes from $from" . ( $from !== 'base' ? ' and base' : '' ) . ".\n   To change a page, copy it from subjects/themes/base/pages/ to pages/ here. */\n" );
			$src_m = sp_tp_manifest( $src );
			$m     = array(
				'name'        => $name,
				'slug'        => $slug,
				'version'     => '1.0.0',
				'description' => "Made from $from.",
				'extends'     => $from,
				'requires'    => array( 'subjectsplus' => '>=4.8.4' ),
				'scheme'      => $src_m['scheme'] ?? 'light',
				'sparse'      => true,
				'stylesheets' => array( 'css/theme.css' ),
			);
			sp_tp_write_manifest( "$themes/$slug", $m );
			sp_tp_write_lock( "$themes/$slug", array() );
			echo "Created subjects/themes/$slug: a sparse theme on $from (theme.json and css/theme.css). Copy a page from base into pages/ only to change it, then Admin → Themes → Preview.\n";
			exit( 0 );
		}
		$it  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $src, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $f ) {
			$rel = substr( $f->getPathname(), strlen( $src ) + 1 );
			if ( in_array( $rel, array( 'admin.css', 'admin-legacy-dark.css', 'README.md' ), true ) || substr( $rel, -4 ) === '.bak' ) {
				continue;
			}
			sp_tp_copy( $f->getPathname(), "$themes/$slug/$rel" );
		}
		// a full copy carries every shared file, also those the source theme takes from base
		foreach ( sp_tp_shared( $base ) as $rel ) {
			if ( ! is_file( "$themes/$slug/$rel" ) ) {
				sp_tp_copy( "$base/$rel", "$themes/$slug/$rel" );
			}
		}
		$m = sp_tp_manifest( "$themes/$slug" );
		$m = array_merge( $m, array( 'name' => $name, 'slug' => $slug, 'version' => '1.0.0', 'description' => "Made from $from.", 'standalone' => true ) );
		unset( $m['sparse'], $m['preview'] );
		$m['stylesheets']  = array_values( array_unique( array_merge( array( 'css/base.css', 'css/layouts.css' ), (array) ( $m['stylesheets'] ?? array() ) ) ) );
		$m['head_scripts'] = array( 'js/display.js' );
		$m['scripts']      = array_values( array_unique( array_merge( array( 'js/layouts.js' ), (array) ( $m['scripts'] ?? array() ) ) ) );
		if ( $from === 'base' ) {
			$m['extends'] = 'base';
			unset( $m['tokens'] );
		} else {
			$m['extends'] = (string) ( $m['extends'] ?? 'base' );
			$m['tokens']  = array_merge( (array) ( sp_tp_manifest( "$themes/" . $m['extends'] )['tokens'] ?? array() ), (array) ( $m['tokens'] ?? array() ) );
		}
		sp_tp_write_manifest( "$themes/$slug", $m );
		// the new copies count as "not changed" until you edit them
		$lock = sp_tp_lock( $src );
		foreach ( sp_tp_shared( $base ) as $rel ) {
			if ( is_file( "$themes/$slug/$rel" ) ) {
				$lock[ $rel ] = $lock[ $rel ] ?? sp_tp_hash( "$base/$rel" );
			}
		}
		sp_tp_write_lock( "$themes/$slug", $lock );
		echo "Created subjects/themes/$slug (a full copy of $from). Edit its pages/, css/ and js/, then Admin → Themes → Preview.\n";
		exit( 0 );

	case 'slim':
		$list = ( $args[0] ?? '' ) === '--all' ? sp_tp_themes( $themes ) : array( $args[0] ?? '' );
		foreach ( $list as $slug ) {
			if ( ! $safe( $slug ) || ! is_file( "$themes/$slug/theme.json" ) ) {
				fwrite( STDERR, "Usage: theme-pages.php slim <theme>|--all [--dry-run]\n" );
				exit( 2 );
			}
			$dir  = "$themes/$slug";
			$lock = sp_tp_lock( $dir );
			$kept = array();
			$gone = 0;
			foreach ( sp_tp_status( $base, $dir ) as $rel => $st ) {
				if ( $st === 'current' || $st === 'outdated' ) { // a copy you never changed
					if ( ! $dry ) {
						unlink( "$dir/$rel" );
					}
					unset( $lock[ $rel ] );
					$gone++;
				} elseif ( $st === 'changed' || $st === 'conflict' ) {
					$kept[] = $rel;
				}
			}
			if ( ! $dry ) {
				// remove folders left empty
				$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
				foreach ( $it as $f ) {
					if ( $f->isDir() && ! ( new FilesystemIterator( $f->getPathname() ) )->valid() ) {
						rmdir( $f->getPathname() );
					}
				}
				$m          = sp_tp_manifest( $dir );
				$m['sparse'] = true;
				$own        = array_intersect( array( 'css/base.css', 'css/layouts.css', 'js/display.js', 'js/layouts.js' ), $kept );
				if ( ! $own ) { // nothing of base's CSS or JS changed here: take them from base
					unset( $m['standalone'] );
					foreach ( array( 'stylesheets', 'head_scripts', 'scripts' ) as $k ) {
						$m[ $k ] = array_values( array_filter( (array) ( $m[ $k ] ?? array() ), fn( $f ) => ! in_array( $f, array( 'css/base.css', 'css/layouts.css', 'js/display.js', 'js/layouts.js' ), true ) && is_file( "$dir/$f" ) ) );
						if ( ! $m[ $k ] ) {
							unset( $m[ $k ] );
						}
					}
				}
				sp_tp_write_manifest( $dir, $m );
				sp_tp_write_lock( $dir, $lock );
			}
			echo ( $dry ? '[dry run] ' : '' ) . "$slug: removed $gone unchanged copies" . ( $kept ? '; kept your ' . count( $kept ) . ': ' . implode( ', ', $kept ) : '' ) . "\n";
		}
		exit( 0 );

	case 'retired':
		// 4.8.5 kept five built-in themes. Folders of the removed ones are left behind when a release is unpacked
		// over an older site; they are not used any more. Delete each one whose files all came with a release.
		$j       = json_decode( (string) @file_get_contents( __DIR__ . '/theme-pages-history.json' ), true );
		$known   = is_array( $j['retired'] ?? null ) ? $j['retired'] : array();
		$old     = sp_tp_history();
		$found   = 0;
		foreach ( array_keys( $known ) as $slug ) {
			$dir = "$themes/$slug";
			if ( ! is_dir( $dir ) ) {
				continue;
			}
			$found++;
			$mine = array();
			$it   = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
			foreach ( $it as $f ) {
				if ( ! $f->isFile() ) {
					continue;
				}
				$rel = str_replace( '\\', '/', substr( $f->getPathname(), strlen( $dir ) + 1 ) );
				$h   = hash_file( 'sha256', $f->getPathname() );
				$ok  = $rel === 'pages.lock.json' || in_array( $h, $known[ $slug ][ $rel ] ?? array(), true ) || in_array( $h, $old[ $rel ] ?? array(), true )
					|| $h === sp_tp_hash( "$base/$rel" );
				if ( ! $ok ) {
					$mine[] = $rel;
				}
			}
			if ( $mine ) {
				echo "$slug: kept, it has files that did not come with a release: " . implode( ', ', array_slice( $mine, 0, 8 ) ) . ( count( $mine ) > 8 ? ' …' : '' ) . "\n";
				echo "  To keep using it, copy it to a new name (and slug in theme.json); otherwise delete subjects/themes/$slug yourself.\n";
				continue;
			}
			if ( ! $dry ) {
				$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
				foreach ( $it as $f ) {
					$f->isDir() ? rmdir( $f->getPathname() ) : unlink( $f->getPathname() );
				}
				rmdir( $dir );
			}
			echo ( $dry ? '[dry run] ' : '' ) . "$slug: deleted (removed in 4.8.5)\n";
		}
		if ( ! $found ) {
			echo "No folders of removed themes.\n";
		}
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

fwrite( STDERR, "Usage: php tools/theme-pages.php status|update|force|new|slim|retired|move-old …  (see the comment at the top of this file)\n" );
exit( 2 );
