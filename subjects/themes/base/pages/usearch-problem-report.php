<?php
if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } // theme page: runs only through subjects/<page>.php
/**
 * Search problem report: a visitor reports a problem with an item found in the library search (Primo links here with
 * ?item_title=…&item_permalink=…&v=<view>). Staff get an email and/or a Slack message ($problem_report_use_email,
 * $problem_report_use_slack in config.php).
 *
 * 4.8.6: rebuilt on the theme layout. Its templates were removed with the old themes in 4.8.4, so the page stopped
 * working; and a request without "use_recaptcha" skipped reCAPTCHA. Open it and choose its check under
 * Admin → Form Security (or $problem_report_use = TRUE in config.php, as before).
 */

use SubjectsPlus\Control\FormGuard;
use SubjectsPlus\Control\Mailer;
use SubjectsPlus\Control\MailMessage;
use SubjectsPlus\Control\ProblemReportService;
use SubjectsPlus\Control\SlackMessenger;

global $BaseURL, $administrator_email, $email_host, $email_port, $email_smtp_auth, $email_smtp_debug;
global $problem_report_use_email, $problem_report_email_recipients, $problem_report_use_slack, $problem_report_slack_channel,
	$problem_report_slack_webhook_url, $problem_report_slack_emoji;

if ( ! FormGuard::config( 'problem' )['open'] ) {
	header( 'Location: ' . $BaseURL );
	exit;
}

$page_title  = sp__( 'Report a problem' );
$description = sp__( 'Tell the library about a problem with an item you found in the search.' );
$h           = function ( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
};
$types       = array(
	'Connecting'        => sp__( 'Connecting to the resource (sign-in or browser errors)' ),
	'Viewing Full-text' => sp__( 'Viewing the full text (broken link, asked for a password or payment)' ),
	'Description Error' => sp__( 'Mistake in the catalogue description' ),
	'Not on Shelf'      => sp__( 'Item not on the shelf' ),
	'Other'             => sp__( 'Other' ),
);
$affils      = array( 'Student' => sp__( 'Student' ), 'Faculty/Staff' => sp__( 'Faculty or staff' ), 'Unaffiliated' => sp__( 'Not affiliated' ) );
$clip        = function ( $s, $n ) {
	return mb_substr( trim( strip_tags( (string) $s ) ), 0, $n );
};
$v = array(
	'user_name'      => '',
	'user_email'     => '',
	'affiliation'    => 'Student',
	'problem_type'   => 'Other',
	'description'    => '',
	'item_title'     => $clip( $_GET['item_title'] ?? '', 300 ),
	'item_permalink' => $clip( $_GET['item_permalink'] ?? '', 1000 ),
	'primo_view'     => preg_replace( '/[^A-Za-z0-9_:.-]/', '', (string) ( $_GET['v'] ?? '' ) ),
);
$errors = array();
$done   = false;

if ( $_SERVER['REQUEST_METHOD'] === 'POST' ) {
	foreach ( array( 'user_name' => 150, 'user_email' => 254, 'description' => 5000, 'item_title' => 300, 'item_permalink' => 1000 ) as $k => $n ) {
		$v[ $k ] = $clip( $_POST[ $k ] ?? '', $n );
	}
	$v['affiliation']  = isset( $affils[ $_POST['affiliation'] ?? '' ] ) ? $_POST['affiliation'] : 'Unaffiliated';
	$v['problem_type'] = isset( $types[ $_POST['problem_type'] ?? '' ] ) ? $_POST['problem_type'] : 'Other';
	$v['primo_view']   = preg_replace( '/[^A-Za-z0-9_:.-]/', '', (string) ( $_POST['primo_view'] ?? '' ) );
	if ( $v['user_name'] === '' ) {
		$errors[] = sp__( 'Please enter your name.' );
	}
	if ( ! filter_var( $v['user_email'], FILTER_VALIDATE_EMAIL ) ) {
		$errors[] = sp__( 'Please enter a valid email address.' );
	}
	if ( mb_strlen( $v['description'] ) < 5 ) {
		$errors[] = sp__( 'Please describe the problem.' );
	}
	if ( $v['item_permalink'] !== '' && ! preg_match( '#^https?://#i', $v['item_permalink'] ) ) {
		$v['item_permalink'] = '';
	}
	if ( ! $errors ) {
		// the item's address is not counted as a link
		list( $fg, $fgReason ) = FormGuard::check( 'problem', $_POST, $v['user_name'] . ' ' . $v['description'] . ' ' . $v['item_title'] );
		if ( $fg !== 'ok' ) {
			$errors[] = FormGuard::message( $fgReason );
		}
	}
	if ( ! $errors ) {
		$date = date( 'D M j, Y, g:i a' );
		$rows = array(
			sp__( 'Name' )        => $v['user_name'],
			sp__( 'Email' )       => $v['user_email'],
			sp__( 'Affiliation' ) => $affils[ $v['affiliation'] ],
			sp__( 'Item' )        => $v['item_title'],
			sp__( 'Permalink' )   => $v['item_permalink'],
			sp__( 'Search view' ) => $v['primo_view'],
			sp__( 'Problem' )     => $types[ $v['problem_type'] ],
			sp__( 'Description' ) => $v['description'],
			sp__( 'Sent' )        => $date,
		);
		$text = '';
		$html = '<h1 style="font:bold 18px sans-serif">' . $h( sp__( 'Search problem report' ) ) . '</h1><table cellpadding="6" style="font:14px sans-serif;border-collapse:collapse">';
		foreach ( $rows as $label => $value ) {
			$text .= $label . ': ' . $value . PHP_EOL;
			$cell  = $label === sp__( 'Permalink' ) && $value !== '' ? '<a href="' . $h( $value ) . '">' . $h( $value ) . '</a>' : nl2br( $h( $value ) );
			$html .= '<tr><th align="left" valign="top" style="border-bottom:1px solid #ddd">' . $h( $label ) . '</th><td style="border-bottom:1px solid #ddd">' . $cell . '</td></tr>';
		}
		$html .= '</table>';

		$mail = new MailMessage();
		// sent from the site's own address; the visitor's address goes in Reply-To (SPA-08)
		$mail->setFromAddress( $administrator_email );
		$mail->setFromLabel( 'SubjectsPlus problem report' );
		$mail->setReplyToAddress( $v['user_email'] );
		$mail->setReplyToLabel( $v['user_name'] );
		$mail->setToAddress( $administrator_email );
		if ( ! empty( $problem_report_email_recipients ) ) {
			$mail->setToCcAddresses( $problem_report_email_recipients );
		}
		$mail->setSubject( 'Search problem report' );
		$mail->setMsgHTML( $html );
		$mail->setAltBody( $text );
		$mailer            = new Mailer( $mail );
		$mailer->Host      = $email_host;
		$mailer->Port      = $email_port;
		$mailer->SMTPAuth  = $email_smtp_auth;
		$mailer->SMTPDebug = $email_smtp_debug;

		$slack = new SlackMessenger();
		$slack->setChannel( $problem_report_slack_channel ?? '' );
		$slack->setIcon( $problem_report_slack_emoji ?? '' );
		$slack->setWebhookurl( $problem_report_slack_webhook_url ?? '' );
		$slack->setMessage( sp__( 'Search problem report' ) . PHP_EOL . $text );

		try {
			$done = ( new ProblemReportService() )->sendCommunications( ( $problem_report_use_email ?? true ) === true, $mailer, ( $problem_report_use_slack ?? false ) === true, $slack );
		} catch ( \Throwable $e ) {
			error_log( 'SubjectsPlus problem report: ' . $e->getMessage() );
			$done = false;
		}
		if ( ! $done ) {
			$errors[] = sp__( 'Sorry, your report could not be sent. Please contact the library directly.' );
		}
	}
}

include( theme_file( "includes/header.php", $subjects_theme ) );
?>
<div class="sp-listing">
	<div class="sp-listing__main">
		<section class="sp-card">
			<div class="sp-card__body">
<?php if ( $done ) : ?>
				<p role="status"><strong><?php echo $h( sp__( 'Thank you for reporting this problem. Someone will contact you shortly.' ) ); ?></strong></p>
				<?php if ( $v['item_permalink'] !== '' ) : ?><p><a href="<?php echo $h( $v['item_permalink'] ); ?>"><?php echo $h( sp__( 'Back to the item' ) ); ?></a></p><?php endif; ?>
<?php else : ?>
	<?php if ( $errors ) : ?>
				<div class="sp-alert sp-alert--danger" role="alert"><ul><li><?php echo implode( '</li><li>', array_map( $h, $errors ) ); ?></li></ul></div>
	<?php endif; ?>
				<p><?php echo $h( sp__( 'Fields marked * are required.' ) ); ?></p>
				<form method="post" action="usearch-problem-report.php" class="pure-form pure-form-stacked sp-request-form">
					<?php echo FormGuard::fields( 'problem' ); ?>
					<input type="hidden" name="primo_view" value="<?php echo $h( $v['primo_view'] ); ?>">
					<fieldset>
						<legend><?php echo $h( sp__( 'The item' ) ); ?></legend>
						<label for="p_title"><?php echo $h( sp__( 'Title' ) ); ?></label>
						<input id="p_title" name="item_title" type="text" class="pure-input-1" maxlength="300" value="<?php echo $h( $v['item_title'] ); ?>">
						<label for="p_link"><?php echo $h( sp__( 'Permalink' ) ); ?></label>
						<input id="p_link" name="item_permalink" type="url" class="pure-input-1" readonly value="<?php echo $h( $v['item_permalink'] ); ?>">
						<label for="p_type"><?php echo $h( sp__( 'Type of problem' ) ); ?> *</label>
						<select id="p_type" name="problem_type" class="pure-input-1">
						<?php foreach ( $types as $k => $l ) : ?><option value="<?php echo $h( $k ); ?>"<?php echo $k === $v['problem_type'] ? ' selected' : ''; ?>><?php echo $h( $l ); ?></option><?php endforeach; ?>
						</select>
						<label for="p_desc"><?php echo $h( sp__( 'What happened? Please give as much detail as you can.' ) ); ?> *</label>
						<textarea id="p_desc" name="description" rows="6" class="pure-input-1" maxlength="5000" required><?php echo $h( $v['description'] ); ?></textarea>
					</fieldset>
					<fieldset>
						<legend><?php echo $h( sp__( 'About you' ) ); ?></legend>
						<label for="p_name"><?php echo $h( sp__( 'Your name' ) ); ?> *</label>
						<input id="p_name" name="user_name" type="text" class="pure-input-1" maxlength="150" required autocomplete="name" value="<?php echo $h( $v['user_name'] ); ?>">
						<label for="p_email"><?php echo $h( sp__( 'Your email' ) ); ?> *</label>
						<input id="p_email" name="user_email" type="email" class="pure-input-1" required autocomplete="email" value="<?php echo $h( $v['user_email'] ); ?>">
						<label for="p_aff"><?php echo $h( sp__( 'You are' ) ); ?></label>
						<select id="p_aff" name="affiliation" class="pure-input-1">
						<?php foreach ( $affils as $k => $l ) : ?><option value="<?php echo $h( $k ); ?>"<?php echo $k === $v['affiliation'] ? ' selected' : ''; ?>><?php echo $h( $l ); ?></option><?php endforeach; ?>
						</select>
					</fieldset>
					<input type="hidden" name="problem_report_form" value="1">
					<button type="submit" name="send" value="1" class="pure-button pure-button-primary"><?php echo $h( sp__( 'Send report' ) ); ?></button>
				</form>
<?php endif; ?>
			</div>
		</section>
	</div>
</div>
<?php
include( theme_file( "includes/footer.php", $subjects_theme ) );
