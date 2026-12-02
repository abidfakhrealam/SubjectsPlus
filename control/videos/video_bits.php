<?php

/**
 *   @file video_bits.php
 *   @brief Ingesting videos via load; called by 
 *
 *   @author adarby
 *   @date 
 *   @todo 
 */
$subsubcat = "";
$subcat = "videos";
$page_title = "Video Bits include";
$header = "noshow";
    
use SubjectsPlus\Control\Querier;

include("../includes/header.php");


// Connect to database


/**
 * Download a provider thumbnail and store it as $dest. Returns true when an image was written.
 */
function sp_video_save_thumbnail($url, $dest) {
    $url = trim((string) $url);
    if ($url === '') {
        return false;
    }
    $hosts = array('ytimg.com', 'ggpht.com', 'vimeocdn.com');
    $image = sp_http_get($url, 2097152, 15, $hosts);
    if ($image === false || $image === '') {
        return false;
    }
    $info = @getimagesizefromstring($image);
    if (!$info || !in_array($info[2], array(IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP), true)) {
        return false;
    }
    return @file_put_contents($dest, $image) !== false;
}

switch ($_REQUEST["type"] ?? '') {

    case "ingest":
        $db = new Querier;
        
      // check if we already have a record like this
      $our_id = scrubData($_REQUEST["foreign_id"]);
      
      $qcheck = "SELECT video_id FROM video WHERE foreign_id = " . ( new Querier )->quote( html_entity_decode( (string) $our_id, ENT_QUOTES, 'UTF-8' ) );
      //print $qcheck;
      $rcheck = $db->query($qcheck);
      
      if (count($rcheck) == 0) {
        // every value quoted: the posted values were pasted between double quotes (SQL injection)
        $qinsert = "INSERT INTO video (title, description, source, foreign_id, duration, date, display) VALUES (" .
            $db->quote(scrubData($_POST['title'] ?? '')) . "," .
            $db->quote(scrubData($_POST['description'] ?? '', 'richtext')) . "," .
            $db->quote(scrubData($_POST['source'] ?? '')) . "," .
            $db->quote(scrubData($_POST['foreign_id'] ?? '')) . "," .
            $db->quote(scrubData($_POST['duration'] ?? '')) . "," .
            $db->quote(date('Y-m-d', strtotime($_POST['upload_date'] ?? 'now') ?: time())) . ",1)";

       //   print_r ($qinsert);
        $rinsert = $db->exec($qinsert);
        $video_id = $db->last_id();
        
        
      } else {
        // Do an update
          $db = new Querier;


          $qupdate = "UPDATE video SET title = " .
              $db->quote(scrubData($_POST['title'])) .
              ",description = " . $db->quote(scrubData($_POST['description'], 'richtext')) .
              ",source = " . $db->quote(scrubData($_POST['source'])) .
              ",foreign_id = " . $db->quote(scrubData($_POST['foreign_id'])) .
              ",duration = " . $db->quote(scrubData($_POST['duration'])) .
              ",date = " . $db->quote(scrubData(date("Y-m-d", strtotime($_POST["upload_date"])))) .
              " WHERE foreign_id = " . $db->quote($our_id);

          //print_r ($qupdate);

          $rupdate = $db->exec($qupdate);

          $video_idq = "SELECT video_id FROM video WHERE foreign_id =" . $db->quote($our_id) . "LIMIT 1";
          $video_q_result = $db->query($video_idq);
          $video_q_result_array = $video_q_result[0];
          $video_id = $video_q_result_array[0];


      }
      // insert/update image
      // Thumbnails are fetched only from the video providers' image hosts, over http(s), with
      // private/loopback addresses refused (sp_http_get), and saved only if they really are images.
      // curl_get() fetched any URL with any protocol (file://, gopher://, internal hosts) and wrote
      // the response into this public folder (SSRF / local file disclosure, SPA-01).
      $video_id = (int) $video_id;
      if ($video_id > 0) {
        sp_video_save_thumbnail($_POST["thumbnail_small"] ?? '', "../../assets/images/video_thumbs/" . $video_id . "_small.jpg");
        sp_video_save_thumbnail($_POST["thumbnail_medium"] ?? '', "../../assets/images/video_thumbs/" . $video_id . "_medium.jpg");
      }

      print "<p><strong>" . _("Modified.") . "</strong>  <a href=\"video.php?video_id=$video_id\">" . _("Check metadata for accuracy.  New videos are now active.") . "</a>.</p>";
      
     

        break;

}
