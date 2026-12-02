<?php
namespace SubjectsPlus\Core;

/**
 * Connection for the platform layer (settings, themes, plugins, events, recycle bin …).
 * It is separate from the legacy Querier connection on purpose: this one throws exceptions
 * and uses utf8mb4, while legacy code relies on the Querier's silent error mode.
 * Always use prepared statements with it.
 */
final class Db {
	private static ?\PDO $pdo = null;

	public static function pdo(): ?\PDO {
		if ( self::$pdo instanceof \PDO ) {
			return self::$pdo;
		}
		$g = $GLOBALS;
		if ( empty( $g['hname'] ) || empty( $g['dbName_SPlus'] ) ) {
			return null; // config.php not loaded (yet)
		}
		$port = ! empty( $g['db_port'] ) ? (string) $g['db_port'] : '3306';
		$dsn  = 'mysql:dbname=' . $g['dbName_SPlus'] . ';host=' . $g['hname'] . ';port=' . $port . ';charset=utf8mb4';
		$opt  = array(
			\PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
			\PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
			\PDO::ATTR_EMULATE_PREPARES   => false,
		);
		if ( ! empty( $g['db_cert_path'] ) ) {
			$opt[ \PDO::MYSQL_ATTR_SSL_CA ] = $g['db_cert_path'];
		}
		self::$pdo = new \PDO( $dsn, (string) ( $g['uname'] ?? '' ), (string) ( $g['pword'] ?? '' ), $opt );
		$mode      = isset( $g['sp_db_sql_mode'] ) ? (string) $g['sp_db_sql_mode'] : 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';
		if ( $mode !== 'server' && preg_match( '/^[A-Z_,]*$/', $mode ) ) {
			self::$pdo->exec( "SET SESSION sql_mode = '" . $mode . "'" );
		}

		self::syncTimezone();

		return self::$pdo;
	}

	/**
	 * Make NOW() / CURDATE() on this connection use PHP's time zone, so values written by PHP
	 * (e.g. an event's publish time) compare correctly with the database clock.
	 */
	public static function syncTimezone(): void {
		if ( self::$pdo instanceof \PDO ) {
			self::$pdo->exec( "SET time_zone = '" . ( new \DateTimeImmutable() )->format( 'P' ) . "'" );
		}
	}

	/** For tests and CLI tools: use this connection. */
	public static function use( ?\PDO $pdo ): void {
		self::$pdo = $pdo;
	}

	public static function hasTable( string $table ): bool {
		try {
			$pdo = self::pdo();
			if ( ! $pdo ) {
				return false;
			}
			$st = $pdo->prepare( 'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?' );
			$st->execute( array( $table ) );

			return (bool) $st->fetchColumn();
		} catch ( \Throwable $e ) {
			return false;
		}
	}
}
