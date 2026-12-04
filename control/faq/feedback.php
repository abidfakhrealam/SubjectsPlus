<?php
/**
 * FAQs → Feedback (4.8.7): "Was this helpful?" votes per FAQ, least helpful first, with visitors' notes.
 * @since 4.8.7
 */
use SubjectsPlus\Control\Feedback;
use SubjectsPlus\Core\Html;

$subcat     = "faq";
$page_title = "FAQ Feedback";
include( "../includes/header.php" );

$days = (int) ( $_GET['days'] ?? 90 );
if ( ! in_array( $days, array( 30, 90, 365 ), true ) ) {
	$days = 90;
}
$rows = Feedback::faqReport( $days );
$e    = fn( $v ) => Html::e( (string) $v );

$out = '<div class="sp-page sp-section-page">' . sp_section_head( sp__( 'FAQs' ), sp__( 'Feedback' ),
	sp__( 'What visitors answered to “Was this answer helpful?” under each FAQ. The least helpful answers come first: they are the ones to rewrite. Votes are anonymous; notes are what visitors typed after “No”.' ),
	array( array( sp__( 'All FAQs' ), 'index.php' ) ) );
if ( ! Feedback::ready() ) {
	$out .= '<div class="sp-notice sp-notice--error" role="alert">' . $e( sp__( 'Apply the pending database updates (Admin → Database Updates) to collect feedback.' ) ) . '</div>';
}
$out .= '<nav class="sp-feedback-period" aria-label="' . $e( sp__( 'Period' ) ) . '"><ul>';
foreach ( array( 30 => sp__( 'Last 30 days' ), 90 => sp__( 'Last 90 days' ), 365 => sp__( 'Last year' ) ) as $d => $label ) {
	$out .= '<li><a href="?days=' . $d . '"' . ( $d === $days ? ' aria-current="page"' : '' ) . '>' . $e( $label ) . '</a></li>';
}
$out .= '</ul></nav>';

if ( ! $rows ) {
	$out .= '<p class="sp-empty">' . $e( sp__( 'No feedback in this period yet.' ) ) . '</p>';
} else {
	$out .= '<table class="sp-table sp-feedback-report"><caption class="sp-visually-hidden">' . $e( sp__( 'Feedback per FAQ' ) ) . '</caption><thead><tr>'
		. '<th scope="col">' . $e( sp__( 'Question' ) ) . '</th><th scope="col">' . $e( sp__( 'Helpful' ) ) . '</th><th scope="col">' . $e( sp__( 'Yes' ) ) . '</th><th scope="col">' . $e( sp__( 'No' ) ) . '</th><th scope="col">' . $e( sp__( 'Notes' ) ) . '</th></tr></thead><tbody>';
	foreach ( $rows as $r ) {
		$total = $r['yes'] + $r['no'];
		$pct   = $total ? (int) round( 100 * $r['yes'] / $total ) : 0;
		$notes = '';
		foreach ( $r['notes'] as $n ) {
			$notes .= '<li><span class="sp-meta">' . $e( $n['date'] ) . '</span> ' . $e( $n['text'] ) . '</li>';
		}
		$out .= '<tr><th scope="row"><a href="faq.php?faq_id=' . $r['id'] . '">' . $e( $r['question'] ) . '</a></th>'
			. '<td><meter min="0" max="100" low="50" high="80" optimum="100" value="' . $pct . '" aria-label="' . $e( sprintf( sp__( '%d%% found it helpful' ), $pct ) ) . '"></meter> ' . $pct . '%</td>'
			. '<td>' . $r['yes'] . '</td><td>' . $r['no'] . '</td><td>' . ( $notes !== '' ? '<ul class="sp-feedback-notes">' . $notes . '</ul>' : '—' ) . '</td></tr>';
	}
	$out .= '</tbody></table>';
}
print $out . '</div>';
include( "../includes/footer.php" );
