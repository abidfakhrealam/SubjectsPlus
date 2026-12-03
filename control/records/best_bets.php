<?php
/**
 * @file best_bets.php
 * @brief Records → Best for a subject: up to 6 databases per subject that the public Databases page shows
 *        first, as "Best for <subject>, chosen by your librarian", when a visitor filters by that subject.
 * @since 4.8.4
 */

use SubjectsPlus\Control\AuditLog;
use SubjectsPlus\Control\Schema;
use SubjectsPlus\Core\Html;

$subcat     = "records";
$subsubcat  = "best_bets.php";
$page_title = "Best for a subject";

include( "../includes/header.php" );

$e    = fn( $s ) => Html::e( (string) $s );
$conn = Schema::conn();
$max  = 6;
$msg  = '';
$err  = '';

print '<div class="sp-page sp-section-page">' . sp_section_head( sp__( 'Records' ), sp__( 'Best for a subject' ),
	sp__( 'Choose up to 6 databases per subject. When a visitor filters the Databases page by that subject, they are shown first.' ),
	array( array( sp__( 'Databases page' ), $GLOBALS['PublicPath'] . 'databases.php' ) ) );

if ( ! Schema::hasColumn( 'rank', 'best_bet' ) ) {
	print '<p class="sp-alert sp-alert--warning">' . $e( sp__( 'Apply the database updates first (Admin → Database Updates).' ) ) . '</p></div>';
	include( "../includes/footer.php" );
	return;
}

$subjects = $conn->query( "SELECT DISTINCT s.subject_id, s.subject FROM subject s JOIN `rank` r ON r.subject_id = s.subject_id
	WHERE s.active = 1 AND r.dbbysub_active = 1 ORDER BY s.subject" )->fetchAll( PDO::FETCH_NUM );
$sid      = isset( $_REQUEST['subject_id'] ) && ctype_digit( (string) $_REQUEST['subject_id'] ) ? (int) $_REQUEST['subject_id'] : (int) ( $subjects[0][0] ?? 0 );

if ( $_SERVER['REQUEST_METHOD'] === 'POST' && $sid ) { // header.php has checked the origin and the CSRF token
	$chosen = array_values( array_unique( array_map( 'intval', array_filter( (array) ( $_POST['best'] ?? array() ), 'is_scalar' ) ) ) );
	if ( count( $chosen ) > $max ) {
		$err = sprintf( sp__( 'Choose at most %d databases.' ), $max );
	} else {
		$conn->prepare( 'UPDATE `rank` SET best_bet = 0 WHERE subject_id = ?' )->execute( array( $sid ) );
		if ( $chosen ) {
			$in = implode( ',', array_fill( 0, count( $chosen ), '?' ) );
			$conn->prepare( "UPDATE `rank` SET best_bet = 1 WHERE subject_id = ? AND title_id IN ($in)" )->execute( array_merge( array( $sid ), $chosen ) );
		}
		\SubjectsPlus\Control\DatabaseFinder::clearCache();
		AuditLog::add( 'records.best_bets', 'subject', (string) $sid, 'Best databases for a subject changed', array( 'titles' => $chosen ) );
		$msg = sp__( 'Saved.' );
	}
}

$rows = array();
if ( $sid ) {
	$st = $conn->prepare( "SELECT t.title_id, t.title, MAX(r.best_bet) AS best FROM `rank` r JOIN title t ON t.title_id = r.title_id
		WHERE r.subject_id = ? AND r.dbbysub_active = 1 GROUP BY t.title_id, t.title ORDER BY t.title" );
	$st->execute( array( $sid ) );
	$rows = $st->fetchAll( PDO::FETCH_ASSOC );
}
?>
<?php if ( $msg ) : ?><p class="sp-alert sp-alert--success" role="status"><?php echo $e( $msg ); ?></p><?php endif; ?>
<?php if ( $err ) : ?><p class="sp-alert sp-alert--danger" role="alert"><?php echo $e( $err ); ?></p><?php endif; ?>

<?php if ( ! $subjects ) : ?>
	<p><?php echo $e( sp__( 'No subject has databases linked to it yet (Records → a record → Subjects).' ) ); ?></p>
<?php else : ?>
<form method="get" action="best_bets.php" class="sp-form-inline">
	<label for="bb-subject"><?php echo $e( sp__( 'Subject' ) ); ?></label>
	<select id="bb-subject" name="subject_id">
		<?php foreach ( $subjects as $s ) : ?><option value="<?php echo (int) $s[0]; ?>"<?php echo (int) $s[0] === $sid ? ' selected' : ''; ?>><?php echo $e( $s[1] ); ?></option><?php endforeach; ?>
	</select>
	<button type="submit" class="button"><?php echo $e( sp__( 'Show' ) ); ?></button>
</form>

<form method="post" action="best_bets.php?subject_id=<?php echo (int) $sid; ?>">
	<input type="hidden" name="sp_csrf" value="<?php echo $e( sp_csrf_token() ); ?>">
	<fieldset>
		<legend><?php echo $e( sprintf( sp__( 'Databases linked to this subject (choose up to %d)' ), $max ) ); ?></legend>
		<ul class="sp-checklist">
		<?php foreach ( $rows as $r ) : ?>
			<li><input type="checkbox" id="bb-<?php echo (int) $r['title_id']; ?>" name="best[]" value="<?php echo (int) $r['title_id']; ?>"<?php echo (int) $r['best'] === 1 ? ' checked' : ''; ?>>
				<label for="bb-<?php echo (int) $r['title_id']; ?>"><?php echo $e( $r['title'] ); ?></label></li>
		<?php endforeach; ?>
		</ul>
	</fieldset>
	<button type="submit" class="button pure-button pure-button-primary"><?php echo $e( sp__( 'Save' ) ); ?></button>
</form>
<?php endif; ?>
</div>
<?php
include( "../includes/footer.php" );
