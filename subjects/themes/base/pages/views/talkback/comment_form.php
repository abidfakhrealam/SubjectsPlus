<?php if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } ?>
<section class="sp-card sp-talkback__form" aria-labelledby="sp-tb-ask">
	<div class="sp-card__body">
		<h2 id="sp-tb-ask"><?php echo htmlspecialchars( sp__( 'Ask a librarian' ), ENT_QUOTES, 'UTF-8' ); ?></h2>
		<p class="sp-meta"><?php echo htmlspecialchars( sp__( 'Send a question or a comment. A librarian replies by email.' ), ENT_QUOTES, 'UTF-8' ); ?></p>
		<form id="tellus" action="<?php echo htmlspecialchars( (string) $form_action, ENT_QUOTES, 'UTF-8' ); ?>" method="post" class="pure-form pure-form-stacked sp-request-form <?php echo htmlspecialchars( (string) $tb_bonus_css, ENT_QUOTES, 'UTF-8' ); ?>">
			<label for="tb_comment"><?php echo htmlspecialchars( sp__( 'Your question or comment' ), ENT_QUOTES, 'UTF-8' ); ?></label>
			<textarea name="the_suggestion" id="tb_comment" rows="6" class="pure-input-1" required maxlength="5000"><?php echo htmlspecialchars( html_entity_decode( (string) $this_comment, ENT_QUOTES, 'UTF-8' ), ENT_QUOTES, 'UTF-8' ); ?></textarea>
			<label for="tb_email"><?php echo htmlspecialchars( sp__( 'Your email (optional, for the reply)' ), ENT_QUOTES, 'UTF-8' ); ?></label>
			<input type="email" name="name" id="tb_email" class="pure-input-1" autocomplete="email" value="<?php $sp_name = (string) ( $this_name ?? '' ); echo $sp_name === ( $GLOBALS['administrator_email'] ?? null ) ? '' : htmlspecialchars( html_entity_decode( $sp_name, ENT_QUOTES, 'UTF-8' ), ENT_QUOTES, 'UTF-8' ); // no address given: the site's own was used ?>">
			<?php echo $form_guard ?? ''; // 4.8.6: form token, trap field and check (Admin → Form Security) ?>
			<p><button type="submit" name="submit_comment" class="pure-button pure-button-primary"><?php echo htmlspecialchars( sp__( 'Send question' ), ENT_QUOTES, 'UTF-8' ); ?></button></p>
			<p class="sp-meta"><?php echo htmlspecialchars( sp__( 'Your email is only used to reply.' ), ENT_QUOTES, 'UTF-8' ); ?></p>
		</form>
	</div>
</section>
