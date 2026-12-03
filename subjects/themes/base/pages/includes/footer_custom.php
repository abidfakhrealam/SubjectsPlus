<?php if ( ! defined( 'SP_THEME_PAGE' ) ) { http_response_code( 404 ); exit; } ?>

</div> <!--end #body_inner_wrap-->
</div> <!--end pure-u-1-->
</div> <!--end pure-g-->
</div> <!-- end #wrapper-full-->

<div id="push"></div>
</div><!--end #wrap-->

<div id="footer">
    <p class="close">

    <?php 
        if (isset($last_mod) && $last_mod != "") {
            print sp__("Revised: ") . $last_mod;
        } else {
            print sp__("This page maintained by: ") . "<a href=\"mailto:$administrator_email\">
    $administrator</a>";
        }

    ?>
    <br />
    Powered by <a href="http://www.subjectsplus.com/">SubjectsPlus</a>
    </p>
</div><!-- end #footer div -->




<script nonce="<?php echo $GLOBALS['sp_csp_nonce'] ?? ''; ?>">
  function printView() {
      var visible_tab;

    $('#tab-body').children().each(function () {
        if ($(this).is(":visible")) {
            visible_tab = $(this);        
        } 
        else {
            $(this).show();        
        }

        
      });
      window.print();
      
      
      $('#tab-body').children().each(function () {
    $(this).hide(); 
    
      });
      
      $(visible_tab).show();

  } //end printView()


// print buttons in the dialog (were onclick="window.print();" / onclick="printView();", blocked by the strict CSP)
$(document).on("click", "[data-sp-print]", function (e) {
  e.preventDefault();
  if ($(this).attr("data-sp-print") === "all" && typeof printView === "function") { printView(); } else { window.print(); }
});

//show print dialog
function showPrintDialog() {
  
  $(".printer_tabs").colorbox({html: "<h1>Print Selection</h1><div class=\"printDialog\"><ul><li><a data-sp-print=\"tab\" class=\"pure-button pure-button-topsearch\">Print Current Tab</a></li><li><a data-sp-print=\"all\" class=\"pure-button pure-button-topsearch\">Print All Tabs</a></li></ul></div>", innerWidth:640, innerHeight:480});

}


$(".print-img-tabs").click(function() {    
    showPrintDialog()
});

$('.print-img-no-tabs').click(function(){ window.print(); });

  //fix FOUC
  $('#tab-container').attr('style', 'visibility:visible;');

  //remove favorites from DOM
    $(".uml-quick-links").remove();
  
</script>


<?php include sp_theme_page( 'includes/track-outbound.php' ); // usage reports ?>
</body>
</html>
