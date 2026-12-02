<?php

/**
 *   @file control/update.php
 *   @brief help updating to SubjectsPlus 3.0
 *   @description This file will help a user walk through basic steps to update
 * 	 to SubjectsPlus 3.0
 *
 *   @author dgonzalez
 *   @date Feb 2013
 *   @todo
 */

use SubjectsPlus\Control\Updater;

// error display follows $sp_debug in config.php


//set varirables needed in header
$subcat = "update";
$page_title = "Update";
$sessionCheck = 'no';
$no_header = "yes";
$updateCheck = 'no';

include("includes/header.php");

//logo only header
displayLogoOnlyHeader();

//find what step we are in
$lintStep = ( isset( $_GET['step'] ) ? (int) $_GET['step'] : 0 );

//if at SubjectsPlus 3.0 already, display message and discontinue
if( isUpdated() )
{
	?>
	<div id="maincontent" class="update-main">
<div class="box required_field">
		<h2 class="bw_head"><?php echo _( "Already Updated" ); ?></h2>

			<p><?php echo _( 'Already at SubjectsPlus 3.0. No need to run updater.' ) ?></p>
			<p><a href="login.php"><?php echo _( 'Log In.' ) ?></a></p>
		</div>
	</div>
	<?php
}else
{
	//new of Updater
	$lobjUpdater = new Updater();

	// SPA-11: this page needs no sign-in (staff cannot sign in until the database is updated), so
	// running the update now needs the one-time code that only someone with server access can create:
	//   php tools/install-code.php --update      (or the SP_INSTALL_CODE environment variable)
	// It used to run for anyone who opened update.php?step=1.
	$sp_update_form = function ( $error = '' ) {
		echo '<div class="box required_field" id="run-updater" style="max-width:40em;margin:1em auto;">';
		if ( $error !== '' ) {
			echo '<p style="background:#fbebeb;padding:.5em;">' . sp_h( $error ) . '</p>';
		}
		echo '<form method="post" action="update.php?step=1">'
		     . '<p><label for="sp_update_code">' . sp_h( _( 'Install code' ) ) . '</label><br />'
		     . '<input type="password" id="sp_update_code" name="code" autocomplete="off" required size="24" /></p>'
		     . '<p style="font-size:smaller;">' . sp_h( _( 'Create it on the server with: php tools/install-code.php --update' ) ) . '</p>'
		     . '<p><button type="submit" class="pure-button pure-button-primary">' . sp_h( _( 'Run Updater' ) ) . '</button></p>'
		     . '</form></div>';
	};

	//depending on step, display content
	switch( $lintStep )
	{
		case 0:
			//first show updater message
			$lobjUpdater->displayStartingUpdaterPage();
			$sp_update_form();
			break;
		case 1:
			if ( ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'POST' || ! sp_is_same_origin_request()
			     || ! \SubjectsPlus\Control\Install\Environment::codeMatches( $_POST['code'] ?? '' ) ) {
				usleep( 800000 ); // slow down guessing
				$lobjUpdater->displayStartingUpdaterPage();
				$sp_update_form( \SubjectsPlus\Control\Install\Environment::expectedCode() === ''
					? _( 'No install code has been created yet. Run php tools/install-code.php --update on the server.' )
					: _( 'That code is not correct.' ) );
				break;
			}
			//update and on success show complete page
			if( $lobjUpdater->update( ) )
			{
				\SubjectsPlus\Control\Install\Environment::removeCode();
				$lobjUpdater->displayUpdaterCompletePage();
				$_SESSION['firstUpdate'] = 1;
			}
			break;
	}
}

include("includes/footer.php");

?>