<?php
/**
 * Schema snapshot, comparison, migration preflight and integrity checks.
 * Shared by tools/migrate.php (--preflight, --verify, --snapshot) and the test suite.
 * Read-only: nothing in this file changes the database.
 */

if ( PHP_SAPI !== 'cli' && isset( $_SERVER['SCRIPT_FILENAME'] ) && realpath( $_SERVER['SCRIPT_FILENAME'] ) === __FILE__ ) {
	http_response_code( 403 );
	exit;
}

/** Normalise a column type so MySQL 8 and MariaDB report the same thing ("int(11)" vs "int"). */
function sp_schema_norm_type( $type ) {
	$t = strtolower( trim( (string) $type ) );
	$t = preg_replace( '/^(tinyint|smallint|mediumint|int|bigint)\(\d+\)/', '$1', $t );
	if ( $t === 'tinyint(1)' ) {
		$t = 'tinyint';
	}

	return preg_replace( '/\s+/', ' ', $t );
}

/** Normalise a column default ("'0'" vs "0", "NULL" vs null, current_timestamp() vs CURRENT_TIMESTAMP). */
function sp_schema_norm_default( $d ) {
	if ( $d === null || strtoupper( (string) $d ) === 'NULL' ) {
		return null;
	}
	$d = trim( (string) $d, "'" );

	return strtolower( preg_replace( '/\(\)$/', '', $d ) );
}

/** Snapshot of the current database: tables, columns, primary keys, indexes. */
function sp_schema_snapshot( PDO $pdo ) {
	$db   = $pdo->query( 'SELECT DATABASE()' )->fetchColumn();
	$snap = array( 'tables' => array() );
	$cols = $pdo->prepare( 'SELECT table_name, column_name, column_type, is_nullable, column_default, collation_name, extra
		FROM information_schema.columns WHERE table_schema = ? ORDER BY table_name, ordinal_position' );
	$cols->execute( array( $db ) );
	foreach ( $cols->fetchAll( PDO::FETCH_NUM ) as $r ) {
		list( $t, $c, $type, $null, $def, $coll, $extra ) = $r;
		$t = strtolower( $t );
		$snap['tables'][ $t ]['columns'][ $c ] = array(
			'type'     => sp_schema_norm_type( $type ),
			'nullable' => $null === 'YES',
			'default'  => sp_schema_norm_default( $def ),
			'auto'     => stripos( (string) $extra, 'auto_increment' ) !== false,
			'charset'  => $coll ? explode( '_', $coll )[0] : null,
		);
	}
	$idx = $pdo->prepare( 'SELECT table_name, index_name, non_unique, GROUP_CONCAT(column_name ORDER BY seq_in_index) cols
		FROM information_schema.statistics WHERE table_schema = ? GROUP BY table_name, index_name, non_unique' );
	$idx->execute( array( $db ) );
	foreach ( $idx->fetchAll( PDO::FETCH_NUM ) as $r ) {
		list( $t, $name, $nonUnique, $c ) = $r;
		$t = strtolower( $t );
		if ( $name === 'PRIMARY' ) {
			$snap['tables'][ $t ]['primary'] = explode( ',', $c );
		} else {
			// compare indexes by their columns, not by name (names differ between old installs)
			$snap['tables'][ $t ]['indexes'][ ( $nonUnique ? 'key:' : 'unique:' ) . $c ] = true;
		}
	}
	foreach ( $snap['tables'] as $t => &$info ) {
		$info += array( 'primary' => array(), 'indexes' => array() );
		ksort( $info['indexes'] );
	}
	ksort( $snap['tables'] );

	return $snap;
}

/**
 * Differences between an installed database and the reference.
 * Returns a list of [severity, message]; severity is "error" (the application needs it) or
 * "warning" (different but works, e.g. a wider column or an extra index).
 */
function sp_schema_compare( array $actual, array $reference ) {
	$out = array();
	foreach ( $reference['tables'] as $t => $ref ) {
		if ( ! isset( $actual['tables'][ $t ] ) ) {
			$out[] = array( 'error', "missing table `$t`" );
			continue;
		}
		$act = $actual['tables'][ $t ];
		foreach ( $ref['columns'] as $c => $rc ) {
			if ( ! isset( $act['columns'][ $c ] ) ) {
				$out[] = array( 'error', "missing column `$t`.`$c` ({$rc['type']})" );
				continue;
			}
			$ac = $act['columns'][ $c ];
			if ( $ac['type'] !== $rc['type'] ) {
				$out[] = array( 'warning', "column `$t`.`$c` is {$ac['type']}, reference {$rc['type']}" );
			}
			if ( $ac['nullable'] && ! $rc['nullable'] ) {
				$out[] = array( 'warning', "column `$t`.`$c` allows NULL, reference NOT NULL" );
			}
		}
		if ( $ref['primary'] && $act['primary'] !== $ref['primary'] ) {
			$out[] = array( 'error', "primary key of `$t` is (" . implode( ',', $act['primary'] ) . "), reference (" . implode( ',', $ref['primary'] ) . ")" );
		}
		foreach ( $ref['indexes'] as $k => $_ ) {
			if ( ! isset( $act['indexes'][ $k ] ) ) {
				$out[] = array( 'warning', "missing index on `$t` (" . substr( $k, strpos( $k, ':' ) + 1 ) . ")" );
			}
		}
	}

	return $out;
}

/** Primary-key columns of the live database: "table.column" => true. */
function sp_schema_pk_columns( PDO $pdo ) {
	$st = $pdo->query( "SELECT LOWER(table_name), column_name FROM information_schema.key_column_usage
		WHERE table_schema = DATABASE() AND constraint_name = 'PRIMARY'" );
	$out = array();
	foreach ( $st->fetchAll( PDO::FETCH_NUM ) as $r ) {
		$out[ $r[0] . '.' . $r[1] ] = true;
	}

	return $out;
}

/**
 * Statements in $sql that would redefine a primary-key column without NOT NULL. MySQL 8 refuses
 * them with "SQLSTATE[42000]: 1171 All parts of a PRIMARY KEY must be NOT NULL"; MariaDB silently
 * makes the column NOT NULL, which is why such statements "work" on one server and not the other.
 * Also catches ADD PRIMARY KEY over a column that currently allows NULL.
 * Returns a list of human-readable problems.
 */
function sp_schema_nullable_pk_problems( PDO $pdo, array $statements ) {
	$pk       = sp_schema_pk_columns( $pdo );
	$problems = array();
	$nullable = $pdo->query( "SELECT LOWER(table_name), column_name FROM information_schema.columns
		WHERE table_schema = DATABASE() AND is_nullable = 'YES'" )->fetchAll( PDO::FETCH_NUM );
	$isNull   = array();
	foreach ( $nullable as $r ) {
		$isNull[ $r[0] . '.' . $r[1] ] = true;
	}
	foreach ( $statements as $sql ) {
		if ( ! preg_match( '/^\s*ALTER\s+TABLE\s+`?(\w+)`?\s+(.*)$/is', $sql, $m ) ) {
			continue;
		}
		$t    = strtolower( $m[1] );
		$body = $m[2];
		// split the ALTER body on top-level commas
		$parts = array();
		$depth = 0;
		$cur   = '';
		$quote = '';
		for ( $i = 0, $n = strlen( $body ); $i < $n; $i++ ) {
			$ch = $body[ $i ];
			if ( $quote !== '' ) {
				$cur .= $ch;
				if ( $ch === $quote ) {
					$quote = '';
				}
				continue;
			}
			if ( $ch === "'" || $ch === '"' ) {
				$quote = $ch;
			} elseif ( $ch === '(' ) {
				$depth++;
			} elseif ( $ch === ')' ) {
				$depth--;
			} elseif ( $ch === ',' && $depth === 0 ) {
				$parts[] = $cur;
				$cur     = '';
				continue;
			}
			$cur .= $ch;
		}
		$parts[] = $cur;
		$newPk   = null;
		foreach ( $parts as $p ) {
			if ( preg_match( '/^\s*ADD\s+PRIMARY\s+KEY\s*\(([^)]*)\)/i', $p, $k ) ) {
				$newPk = array_map( function ( $c ) { return trim( $c, " `\t\n" ); }, explode( ',', $k[1] ) );
			}
		}
		$redefined = array();
		foreach ( $parts as $p ) {
			$col  = null;
			$defn = '';
			if ( preg_match( '/^\s*MODIFY\s+(?:COLUMN\s+)?`?(\w+)`?\s+(.*)$/is', $p, $c ) ) {
				$col  = $c[1];
				$defn = $c[2];
			} elseif ( preg_match( '/^\s*CHANGE\s+(?:COLUMN\s+)?`?(\w+)`?\s+`?(\w+)`?\s+(.*)$/is', $p, $c ) ) {
				$col  = $c[1];
				$defn = $c[3];
			}
			if ( $col === null ) {
				continue;
			}
			$redefined[ $col ] = ! preg_match( '/\bNOT\s+NULL\b/i', $defn );
			$inPk              = isset( $pk[ "$t.$col" ] ) || ( $newPk && in_array( $col, $newPk, true ) );
			if ( $inPk && $redefined[ $col ] ) {
				$problems[] = "`$t`.`$col` is part of the primary key but this statement redefines it without NOT NULL "
				            . "(MySQL error 1171). Add NOT NULL to the column definition: " . trim( preg_replace( '/\s+/', ' ', substr( $sql, 0, 200 ) ) );
			}
		}
		if ( $newPk ) {
			foreach ( $newPk as $col ) {
				$willBeNull = array_key_exists( $col, $redefined ) ? $redefined[ $col ] : isset( $isNull[ "$t.$col" ] );
				if ( $willBeNull ) {
					$problems[] = "ADD PRIMARY KEY on `$t` includes `$col`, which allows NULL (MySQL error 1171). "
					            . "Make it NOT NULL in the same statement (after fixing rows where it is NULL).";
				}
			}
		}
	}

	return $problems;
}

/** Database server facts used by --preflight. */
function sp_schema_server( PDO $pdo ) {
	$v       = (string) $pdo->query( 'SELECT VERSION()' )->fetchColumn();
	$maria   = stripos( $v, 'mariadb' ) !== false;
	$num     = preg_replace( '/^(\d+\.\d+\.\d+).*$/', '$1', $v );
	$min     = $maria ? '10.6.0' : '8.0.0';
	$mode    = (string) $pdo->query( 'SELECT @@SESSION.sql_mode' )->fetchColumn();
	$grants  = implode( "\n", $pdo->query( 'SHOW GRANTS' )->fetchAll( PDO::FETCH_COLUMN ) );
	$canDdl  = (bool) preg_match( '/ALL PRIVILEGES|\bALTER\b/i', $grants ) && (bool) preg_match( '/ALL PRIVILEGES|\bCREATE\b/i', $grants );

	return array(
		'product'   => $maria ? 'MariaDB' : 'MySQL',
		'version'   => $num,
		'supported' => version_compare( $num, $min, '>=' ),
		'minimum'   => $min,
		'sql_mode'  => $mode,
		'can_ddl'   => $canDdl,
		'charset'   => (string) $pdo->query( 'SELECT @@character_set_database' )->fetchColumn(),
	);
}

/**
 * Referential-integrity report (read-only). Counts rows that point at something that no longer
 * exists. Only relationships between tables that exist in this database are checked.
 */
function sp_schema_integrity( PDO $pdo ) {
	$checks = array(
		'pluslet_section rows whose box is gone'       => array( 'pluslet_section', 'pluslet_id', 'pluslet', 'pluslet_id' ),
		'pluslet_section rows whose section is gone'   => array( 'pluslet_section', 'section_id', 'section', 'section_id' ),
		'section rows whose tab is gone'               => array( 'section', 'tab_id', 'tab', 'tab_id' ),
		'tab rows whose guide is gone'                 => array( 'tab', 'subject_id', 'subject', 'subject_id' ),
		'staff_subject rows whose guide is gone'       => array( 'staff_subject', 'subject_id', 'subject', 'subject_id' ),
		'staff_subject rows whose staff member is gone' => array( 'staff_subject', 'staff_id', 'staff', 'staff_id' ),
		'rank rows whose record is gone'               => array( 'rank', 'title_id', 'title', 'title_id' ),
		'rank rows whose guide is gone'                => array( 'rank', 'subject_id', 'subject', 'subject_id' ),
		'location_title rows whose record is gone'     => array( 'location_title', 'title_id', 'title', 'title_id' ),
		'location_title rows whose location is gone'   => array( 'location_title', 'location_id', 'location', 'location_id' ),
		'faq_subject rows whose FAQ is gone'           => array( 'faq_subject', 'faq_id', 'faq', 'faq_id' ),
	);
	$tables = array_map( 'strtolower', $pdo->query( 'SHOW TABLES' )->fetchAll( PDO::FETCH_COLUMN ) );
	$out    = array();
	foreach ( $checks as $label => list( $child, $fk, $parent, $pkCol ) ) {
		if ( ! in_array( $child, $tables, true ) || ! in_array( $parent, $tables, true ) ) {
			continue;
		}
		$n             = (int) $pdo->query( "SELECT COUNT(*) FROM `$child` c LEFT JOIN `$parent` p ON p.`$pkCol` = c.`$fk` WHERE p.`$pkCol` IS NULL" )->fetchColumn();
		$out[ $label ] = $n;
	}
	if ( in_array( 'subject', $tables, true ) ) {
		$out['guides sharing a short name (shortform)'] = (int) $pdo->query( 'SELECT COUNT(*) FROM (SELECT shortform FROM subject GROUP BY shortform HAVING COUNT(*) > 1) d' )->fetchColumn();
	}
	if ( in_array( 'staff', $tables, true ) ) {
		$out['staff accounts sharing an email address'] = (int) $pdo->query( "SELECT COUNT(*) FROM (SELECT LOWER(email) e FROM staff WHERE email <> '' GROUP BY LOWER(email) HAVING COUNT(*) > 1) d" )->fetchColumn();
	}

	return $out;
}
