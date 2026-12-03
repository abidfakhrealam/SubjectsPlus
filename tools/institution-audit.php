<?php
/**
 * Institution-independence check (CI guard). Scans the core for names, domains and addresses that
 * belong to one organisation. Institution packs (plugins/, contrib/institution-themes/), third-party code and history are skipped.
 *   php tools/institution-audit.php [--json]      exit 1 when something is found
 * Allowed: example.org/.com/.net/.edu domains, library.edu style placeholders, upstream project URLs,
 * licence and credit lines. Add a justified exception to $allow below rather than weakening a pattern.
 */
if ( PHP_SAPI !== 'cli' ) {
	http_response_code( 403 );
	exit;
}
$root     = dirname( __DIR__ );
$skipDirs = array( '.git', 'lib/vendor', 'assets/vendor', 'node_modules', 'plugins', 'contrib/institution-themes', 'assets/themes/jgu', 'subjects/themes/jgu', 'docs/history', 'build', 'dist', 'test-results',
	'assets/locale', 'assets/css/shared', 'assets/jquery', 'assets/js/select2',
	// bundled third-party code (author credits are not institutional coupling)
	'docs/audit/evidence', 'lib/Assetic', 'lib/JSMin', 'lib/CSSMin', 'lib/Symfony', 'lib/ReCaptcha', 'lib/CSRF-Protector-PHP-nojs-support', 'lib/ims-blti', 'control/includes/upload', 'docs/editor' );
$skipFiles = array( 'control/includes/config.php', 'CHANGELOG.md', 'docs/AUDIT-REPORT.md', 'tools/institution-audit.php', 'lib/SubjectsPlus/Control/Upload.php', 'docs/audit/INSTITUTIONAL-INVENTORY.md', 'docs/audit/DEFECT-REGISTER.md' );
$patterns = array(
	'institution name'  => '/\b(University of Miami|Ithaca College|Jindal|O\.?\s?P\.? Jindal|Richter Library|Calder Library|Cuban Heritage)\b/i',
	'institution code'  => '/\b(jgu|umiami|01UOML)\b/i',
	'institution domain' => '/\b[a-z0-9.-]*(miami\.edu|ithaca\.edu|jgu\.edu\.in)\b/i',
	'institution email' => '/\b[A-Za-z0-9._%+-]+@(?!(?:[a-z0-9-]+\.)*example\.(?:org|com|net|edu)\b|(?:[a-z0-9-]+\.)*library\.edu\b|sp\.edu\b|school\.edu\b|branch1\.edu\b|other\.org\b)[A-Za-z0-9.-]+\.[a-z]{2,}\b/i',
);
// justified exceptions: path => regex of allowed matches
$allow = array(
	'tools/migrations.php'             => '/jgu_schema_migration/',
	'tools/migrate.php'                => '/jgu_schema_migration/',
	'tools/lib/schema-tools.php'       => '/jgu_schema_migration/',
	'tools/schema/reference-schema.json' => '/jgu_schema_migration/',
	'lib/SubjectsPlus/compat.php'      => '/jgu/i', // documents the legacy names it keeps working
	'README.md'                        => '/Ithaca College|University of Miami/', // project history credit line
	'LICENSE.txt'                      => '/.*/',
	'lib/SubjectsPlus/Control/Installer.php' => '/jgu_schema_migration/',
	'control/installer/index.php'      => '/jgu_schema_migration/',
	'lib/SubjectsPlus/Control/SystemHealth.php' => '/jgu_schema_migration/',
	'control/admin/upgrade.php'        => '/jgu_schema_migration/',
	'lib/SubjectsPlus/Control/Updater.php' => '/jgu_schema_migration/',
	'INSTALL.md'                       => '/jgu_schema_migration|JGU_/',
	'docs/UPGRADE.md'                  => '/jgu|University of Miami|university-of-miami/i', // upgrade notes for 4.7.2-jgu and UM sites
	'tests/static/migration-static.py' => '/jgu_schema_migration/',
	'tests/unit/InstitutionAuditTest.php' => '/.*/',
	// documentation may name the baseline release ("4.7.2-jgu.81") and its legacy identifiers
	'docs/KNOWN-ISSUES.md'             => '/jgu/i',
	'docs/EDITOR.md'                   => '/jgu/i', // names of the removed 4.7.2-jgu pilot flags
	'docs/audit/DATABASE-AUDIT.md'     => '/jgu/i',
	'docs/audit/PERFORMANCE-REPORT.md' => '/jgu/i',
	'docs/audit/SECURITY-AUDIT.md'     => '/jgu/i',
	'docs/audit/ACCESSIBILITY-REPORT.md' => '/jgu/i',
	'docs/PRODUCTION-ACCEPTANCE.md'    => '/jgu/i',
);
$exts     = '/\.(php|js|css|html|json|md|txt|py|sh|conf|htaccess|xml|yml|po)$/';
$findings = array();
$it       = new RecursiveIteratorIterator( new RecursiveCallbackFilterIterator(
	new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ),
	function ( $f ) use ( $root, $skipDirs ) {
		$rel = ltrim( substr( $f->getPathname(), strlen( $root ) ), '/' );
		foreach ( $skipDirs as $d ) {
			if ( $rel === $d || strpos( $rel, $d . '/' ) === 0 ) {
				return false;
			}
		}
		return true;
	} ) );
foreach ( $it as $f ) {
	$rel = ltrim( substr( $f->getPathname(), strlen( $root ) ), '/' );
	if ( ! $f->isFile() || in_array( $rel, $skipFiles, true ) || ! preg_match( $exts, $rel ) || $f->getSize() > 2000000 ) {
		continue;
	}
	foreach ( file( $f->getPathname() ) as $n => $line ) {
		foreach ( $patterns as $kind => $re ) {
			if ( preg_match_all( $re, $line, $m ) ) {
				foreach ( $m[0] as $hit ) {
					if ( isset( $allow[ $rel ] ) && preg_match( $allow[ $rel ], $hit ) ) {
						continue;
					}
					if ( strpos( $line, 'base64' ) !== false || preg_match( '/@author|git@github\.com|Copyright \(c\)/i', $line ) ) {
						continue 2;
					}
					$findings[] = array( 'file' => $rel, 'line' => $n + 1, 'kind' => $kind, 'match' => $hit );
				}
			}
		}
	}
}
// images: default files that shipped with one university's logo (4.8 found them in the default headshot)
$sp_logo_hashes = array( '91b8c9ec083c5abc898a5c482aac959e' => 'University logo as default headshot', '141a42a50a679510f81535af724a442b' => 'University logo as default headshot' );
foreach ( array_merge( glob( $root . '/assets/images/*.{jpg,jpeg,png,gif}', GLOB_BRACE ) ?: array(), glob( $root . '/assets/images/admin/*.{jpg,jpeg,png,gif}', GLOB_BRACE ) ?: array() ) as $img ) {
	$h = md5_file( $img );
	if ( isset( $sp_logo_hashes[ $h ] ) ) {
		$findings[] = array( 'file' => ltrim( substr( $img, strlen( $root ) ), '/' ), 'line' => 0, 'kind' => 'image', 'match' => $sp_logo_hashes[ $h ] );
	}
}
if ( in_array( '--json', $argv, true ) ) {
	echo json_encode( $findings, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ), "\n";
} else {
	foreach ( $findings as $x ) {
		printf( "%s:%d  %-18s %s\n", $x['file'], $x['line'], $x['kind'], $x['match'] );
	}
	echo count( $findings ) ? "\n" . count( $findings ) . " institution-specific reference(s) in the core.\n" : "No institution-specific references in the core.\n";
}
exit( $findings ? 1 : 0 );
