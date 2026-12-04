<?php if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } // theme page: runs only through subjects/<page>.php
/**
 * TalkBack page (4.8.6: on the theme layout). The form is in comment_form.php; the question and answer HTML is as stored
 * (questions are cleaned when they are sent, answers are written by staff).
 */
$sp_e = function ( $v ) {
	return htmlspecialchars( (string) $v, ENT_QUOTES, 'UTF-8' );
};
?>
<div class="sp-listing sp-talkback">
	<div class="sp-listing__main">
		<?php if ( isset( $insertCommentFeedback ) && $insertCommentFeedback !== '' ) : ?>
		<div class="sp-talkback__feedback" role="status"><?php echo strpos( (string) $insertCommentFeedback, '<' ) === 0 ? $insertCommentFeedback : '<p class="sp-alert sp-alert--success">' . $sp_e( $insertCommentFeedback ) . '</p>'; ?></div>
		<?php endif; ?>
		<?php
		if ( ( $form_guard ?? null ) === null ) { // the form is closed (Admin → Form Security)
			echo '<section class="sp-card"><div class="sp-card__body"><p>' . $sp_e( sp__( 'The question form is not available at the moment.' ) ) . '</p></div></section>';
		} else {
			include 'comment_form.php';
		}
		?>
		<section class="sp-talkback__answers" aria-labelledby="sp-tb-answers">
			<div class="sp-talkback__answers-head"><h2 id="sp-tb-answers"><?php echo $sp_e( strip_tags( (string) $comment_header ) ); ?></h2>
				<a href="<?php echo $sp_e( $form_action . $current_comments_link ); ?>"><?php echo $sp_e( strip_tags( (string) $current_comments_label ) ); ?></a></div>
			<?php if ( is_array( $comments ) ) : ?>
			<ol class="sp-talkback__list">
			<?php foreach ( $comments as $comment ) :
				$name_id = explode( '@', (string) $comment['email'] ); ?>
				<li class="sp-card sp-talkback__item" id="tb-<?php echo (int) $comment['talkback_id']; ?>">
					<div class="sp-card__body">
						<p class="sp-talkback__q"><?php echo $comment['question']; ?></p>
						<p class="sp-meta"><?php echo $sp_e( sprintf( sp__( 'Asked %s' ), date( 'j M Y', strtotime( $comment['date_submitted'] ) ) ) ); ?></p>
						<div class="sp-talkback__a">
							<?php if ( $talkback_show_headshot === true ) { echo getHeadshot( $comment['email'] ); } ?>
							<?php echo $comment['answer']; ?>
						</div>
						<p class="sp-meta"><?php echo $sp_e( sp__( 'Answered by' ) ); ?> <a href="staff_details.php?name=<?php echo rawurlencode( $name_id[0] ); ?>"><?php echo $sp_e( trim( $comment['fname'] . ' ' . $comment['lname'] ) ); ?></a><?php echo trim( (string) $comment['title'] ) !== '' ? ', ' . $sp_e( $comment['title'] ) : ''; ?></p>
					</div>
				</li>
			<?php endforeach; ?>
			</ol>
			<?php else : ?>
			<p><?php echo $comments; ?></p>
			<?php endif; ?>
		</section>
	</div>
	<aside class="sp-listing__aside" aria-label="<?php echo $sp_e( sp__( 'Quick answers' ) ); ?>">
		<?php
		echo sp_card( sp__( 'Quick answers first?' ), '<p>' . $sp_e( sp__( 'Many questions are already answered.' ) ) . '</p>' . sp_side_search( 'faq.php', sp__( 'Search the FAQs' ), 'searchterm' ) );
		echo sp_card( sp__( 'About TalkBack' ), sp__( "<p><strong>Talk Back</strong> is where you can <strong>ask a question</strong> or <strong>make a suggestion</strong> about library services.</p>
<p>So, please let us know what you think, and we will post your suggestion and an answer from one of our helpful staff members.</p>" ) );
		?>
	</aside>
</div>
