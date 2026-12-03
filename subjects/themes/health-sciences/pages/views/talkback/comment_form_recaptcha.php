<?php if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } ?>
<!-- start pluslet -->
<div class="pluslet">
    <div class="titlebar">
        <div class="titlebar_text"><?php print sp__( "Tell Us What You Think" ); ?>
        </div>
    </div>
    <div class="pluslet_body">
        <h2>Need help <strong>now</strong>? <br/><a href="">Ask a Librarian</a>.</h2>

	    <?php

	    $siteKey = $talkback_recaptcha_site_key;

	    if ( $siteKey === '' ):
		    ?>
            <h2>Add your keys</h2>
            <p>If you do not have keys already then visit <kbd> <a href="https://www.google.com/recaptcha/admin">https://www.google.com/recaptcha/admin</a></kbd>
                to generate them. Edit this file and set the respective keys in <kbd>$siteKey</kbd> and <kbd>$secret</kbd>.
                Reload the page after this.</p>
	    <?php
	    else:
	    // Add the g-recaptcha tag to the form you want to include the reCAPTCHA element
	    ?>


            <form id="tellus" action="<?php print $form_action; ?>" method="post" class="pure-form">
                <div class="talkback_form <?php print $tb_bonus_css; ?>">
                    <p><label for="tb_comment"><strong><?php print sp__( "Your comment:" ); ?></strong></label><br/>
                        <textarea name="the_suggestion" id="tb_comment" cols="26" rows="6" class="form-item"><?php echo htmlspecialchars( html_entity_decode( (string) $this_comment, ENT_QUOTES, 'UTF-8' ), ENT_QUOTES, 'UTF-8' ); // 4.7.1: was echoed raw (reflected XSS) ?></textarea><br/><br/>
                        <label for="tb_email"><strong><?php print sp__( "Your email (optional):" ); ?></strong></label><br/>
                        <input type="text" name="name" id="tb_email" size="20" value="<?php echo htmlspecialchars( html_entity_decode( (string) $this_name, ENT_QUOTES, 'UTF-8' ), ENT_QUOTES, 'UTF-8' ); // 4.7.1: was echoed raw (reflected XSS) ?>"
                               class="form-item"/>
                        <br/>
					    <?php print sp__( "(In case we need to contact you)" ); ?>
                        <input type="hidden" name="recaptcha_response" id="recaptchaResponse">

                        <br/><br/>

                        <button type="submit" name="submit_comment" class="pure-button pure-button-topsearch"
                        ><?php print sp__( "Submit" ); ?>
                        </button>
                    </p>
                </div>
            </form>

            <script src="https://www.google.com/recaptcha/api.js?render=<?php echo $siteKey; ?>"></script>
            <script nonce="<?php echo $GLOBALS['sp_csp_nonce'] ?? ''; ?>">
                grecaptcha.ready(function () {
                    grecaptcha.execute('<?php echo $siteKey; ?>', { action: 'talkback' }).then(function (token) {
                        var recaptchaResponse = document.getElementById('recaptchaResponse');
                        recaptchaResponse.value = token;
                    });
                });
            </script>

	    <?php
	    endif; ?>

    </div>
</div>
<!-- end pluslet -->