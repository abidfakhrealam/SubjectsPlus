<?php
if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } // theme page: runs only through subjects/<page>.php
/**
 *   @file video.php
 *   @brief Display the videos
 *
 *   @author adarby
 *   @date feb 2012
 */

use SubjectsPlus\Control\Querier;

require_once "../control/includes/config.php";
require_once "../control/includes/functions.php";
require_once "../control/includes/autoloader.php";




$page_title = sp__("Library Videos");
$description = sp__("A collection of videos produced at this library.");
$keywords = sp__("library, research, videos, instruction");

$extra_sql = "";
// Intro text
$intro = "<p>A collection of videos produced at this library.</p>";
$display = "<br class=\"clear\" />";

try {
  } catch (Exception $e) {
  echo $e;
}

// Get Tags
// create the option
$vtag_items = "
  <ul>
  <li><a href=\"video.php?tag=all\">All</a></li>";

foreach ($all_vtags as $value) {
  $vtag_items .= "<li><a href=\"video.php?tag=" . rawurlencode((string)$value) . "\">" . htmlspecialchars(ucfirst((string)$value), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8") . "</a></li>";
}

$vtag_items .= "</ul>";

// Clean up user submission
if (isset($_GET["video_id"])) {
	$video_id = scrubData($_GET["video_id"], "integer");

	$db = new Querier;
	$connection = $db->getConnection();
	$statement = $connection->prepare("select distinct video_id, title, description, source, foreign_id, duration, date
        FROM video
        WHERE display = '1'
	    and video_id = :video_id
  		ORDER BY date");

	$statement->bindParam(":video_id", $video_id);
	$statement->execute();
	$r = $statement->fetchAll();
}

if (isset($_GET["tag"])) {
	if (in_array($_GET["tag"], $all_vtags)) {
			
		$pretty_tag = "%" . ucfirst($_GET["tag"]) . "%";

        if (!empty($pretty_tag)) {

            $db = new Querier;
            $connection = $db->getConnection();
            $statement = $connection->prepare("select distinct video_id, title, description, source, foreign_id, duration, date
        FROM video
        WHERE display = '1'
	    and vtags like :tag
  		ORDER BY date");

            $statement->bindParam(":tag", $pretty_tag);
            $statement->execute();
            $r = $statement->fetchAll();
        }

	}
}

if (empty($_GET) || ( ($_GET["tag"] ?? '') === 'all' && ! isset($_GET["video_id"]) )) { // 4.8.5: the "All" link showed nothing
	$db = new Querier;
	$connection = $db->getConnection();
	$statement = $connection->prepare("select distinct video_id, title, description, source, foreign_id, duration, date
        FROM video
        WHERE display = '1'
  		ORDER BY date");
	
	$statement->execute();
	$r = $statement->fetchAll();
}

$num_rows = count($r ?? array()); // unknown ?tag= left $r undefined (TypeError / HTTP 500 on PHP 8)
$r = $r ?? array();


$e = fn( $v ) => \SubjectsPlus\Core\Html::e( (string) $v );
if ($num_rows) {
  $display = '<ul class="sp-video-grid">';
  foreach ($r as $myrow) {
    $item_id = (int) $myrow["video_id"];
    $item_title = html_entity_decode( (string) $myrow["title"], ENT_QUOTES, 'UTF-8' );
    // where to watch it (the video service's own page; nothing is embedded, so no frame needs allowing)
    $fid = rawurlencode( (string) $myrow["foreign_id"] );
    $watch = $myrow["source"] === "Vimeo" ? "https://vimeo.com/" . $fid : ( $myrow["source"] === "YouTube" ? "https://www.youtube.com/watch?v=" . $fid : "" );
    // thumbnails are checked on disk (4.8.5: they were fetched over HTTP, one request per video)
    $thumb = "";
    foreach ( array( "_medium.jpg", "_small.jpg" ) as $sfx ) {
      if ( is_file( dirname( __DIR__, 3 ) . "/assets/images/video_thumbs/" . $item_id . $sfx ) ) {
        $thumb = $AssetPath . "images/video_thumbs/" . $item_id . $sfx;
        break;
      }
    }
    $mins = intdiv( (int) $myrow["duration"], 60 );
    $secs = (int) $myrow["duration"] % 60;
    $runtime = ( $mins ? sprintf( sp__( '%d min' ), $mins ) . ' ' : '' ) . sprintf( sp__( '%d s' ), $secs );
    $display .= '<li class="sp-video">'
      . ( $thumb !== '' ? '<img class="sp-video__img" src="' . $e( $thumb ) . '" alt="" loading="lazy">' : '<span class="sp-video__img sp-video__img--none" aria-hidden="true">▶</span>' )
      . '<div class="sp-video__text"><h2 class="sp-video__title">' . ( $watch !== '' ? '<a href="' . $e( $watch ) . '" target="_blank" rel="noopener">' . $e( $item_title ) . '<span class="sp-visually-hidden"> ' . $e( sp__( '(opens the video in a new tab)' ) ) . '</span></a>' : $e( $item_title ) ) . '</h2>'
      . '<p class="sp-meta">' . $e( $runtime ) . ( $myrow["source"] ? ' · ' . $e( $myrow["source"] ) : '' ) . '</p>'
      . ( trim( strip_tags( (string) $myrow["description"] ) ) !== '' ? '<details><summary>' . $e( sp__( 'About this video' ) ) . '</summary><div class="sp-video__about">' . $myrow["description"] . '</div></details>' : '' )
      . '</div></li>';
  }
  $display .= '</ul>';
} else {
  $display = '<p class="sp-empty">' . sp__("Sorry, no videos match this criteria.") . '</p>';
}

////////////////////////////
// Now we are finally read to display the page
////////////////////////////

include(theme_file("includes/header.php", $subjects_theme));
?>
<div class="sp-listing">
	<div class="sp-listing__main">
		<?php echo $intro . $display; ?>
	</div>
	<aside class="sp-listing__aside" aria-label="<?php echo $e( sp__( 'Browse videos' ) ); ?>">
		<?php echo sp_card( sp__( 'Browse by Tag' ), str_replace( '<ul>', '<ul class="sp-link-list">', $vtag_items ) ); ?>
	</aside>
</div>
<?php
include(theme_file("includes/footer.php", $subjects_theme));
