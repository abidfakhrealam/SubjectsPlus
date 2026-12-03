<?php
namespace SubjectsPlus\Control;

/**
 *   @file sp_CompleteMe
 *   @brief Another page calls sp_CompleteMe, passes in paramaters.
 *      sp_CompleteMe passes GET parameters to includes/autocomplete_data.php
 *      and this generates our list of json possibilities
 *   Called by sp_BuildNav in the admin, and various public pages
 *
 *   @author adarby
 *   @date mar 2011
 */
#[\AllowDynamicProperties] // PHP 8.2+ compatibility
class CompleteMe {

  protected static $_counter = 0;
  public $input_id;
  public $action;
  public $target_url;
  public $default_text;
  
  
  public function __construct($input_id, $action, $target_url, $default_text = "Search", $collection = "guides", $box_size="", $display="public", $value="", $sortby="") {

    self::$_counter++;
    $this->num = self::$_counter;
    $this->input_id = $input_id;
    $this->action = $action;
    $this->target_url = $target_url;
    $this->default_text = $default_text;
    $this->collection = $collection;
    $this->search_box_size = $box_size;
    $this->display = $display;
    $this->value = $value;
    $this->sortby = $sortby;
  }

  public function displayBox($printout = true) {

    global $CpanelPath;
    global $PublicPath;
    $auto_complete_url = "";

    //print "input_id = $this->input_id, action = $this->action, target_url = $this->target_url, collection = $this->collection";
    if ($this->display == "public") {
      $data_location = $PublicPath . "includes/autocomplete_data.php?collection=" . $this->collection;
    } else {
      $data_location = $CpanelPath . "includes/autocomplete_data.php?collection=" . $this->collection;
    }

    switch($this->display) {
      case "public":
        $auto_complete_url = $PublicPath;
        break;
      case "control":
        $auto_complete_url = $CpanelPath;
        break;
    }

    // Handle category selection when searching on a page other than search.php
    $category = $this->collection;
    switch($category) {
      // Intentional fall-through condition
      // if the category is of any of these, no change necessary
      case "guides":
      case "records":
      case "talkback":
      case "faq":
      case "all":
        break;
      
      // Admin refers to staff category for the purposes of searching
      case "admin":
        $category = "staff";
        break;
      
      // Any other values will refer to all categories for the purposes of searching
      default:
        $category = "all";
        break;
    }

    
    // HTML for the Search Form. 4.7.1: every value is escaped for its attribute (the search term was echoed
    // as cleaned by scrubData(), which turns &quot; back into ", so ?searchterm=x" onfocus="… broke out of value=).
    $e = function ($v) { return htmlspecialchars(html_entity_decode((string) $v, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8'); };
    $f_action = $e($this->action); $f_id = $e($this->input_id); $f_text = $e($this->default_text); $f_size = (int) $this->search_box_size ?: '';
    $f_value = $e($this->value); $f_cat = $e($category); $f_sort = $e($this->sortby);
    $f_label = $e($this->default_text !== '' ? $this->default_text : (function_exists('sp__') ? sp__('Search') : 'Search'));
    $search_form_html = "
    <div id=\"autoC\" class=\"autoC\">
       <form action=\"$f_action\" method=\"get\" class=\"pure-form\" id=\"sp_admin_search\" role=\"search\">
        <input type=\"text\" id=\"$f_id\" title=\"$f_text\" size=\"$f_size\" name=\"searchterm\" autocomplete=\"on\" placeholder=\"$f_text\" aria-label=\"$f_label\" value=\"$f_value\" />
        <input type=\"hidden\" value=\"$f_cat\" name=\"category\"/>
        <input type=\"hidden\" value=\"$f_sort\" name=\"sortby\"/>
        <input type=\"submit\" value=\"" . sp__("Go") . "\" class=\"pure-button pure-button-topsearch\" id=\"topsearch_button\" name=\"\" alt=\"" . sp__("Search") . "\" />
       </form>
   </div>";

   // Script Tag for the Autocomplete
    $js_autocomplete_html = "<script nonce=\"{$GLOBALS['sp_csp_nonce']}\" type=\"text/javascript\">

    jQuery(document).ready(function() {
    
     var parents = [];
    
    $.widget(\"custom.catcomplete\", $.ui.autocomplete, {
      
    _renderMenu: function( ul, items ) {
          var that = this;
          pluslet_category = [];
             
          currentCategory = \"\";
    
          $.each( items, function( index, item ) {
           
    if (item.content_type === 'Pluslet') {
    
    if (parents.indexOf(item.parent) > -1) {
    
    } else {
    parents.push(item.parent);
    
    ul.append('<li class=\'ui-autocomplete-category content-in\'>Content in ' + '\"' + item.parent + '\"' + '</li>');
    
    }
    
    var autocomplete_labels = jQuery('.autocomplete-parent-guide');
    
    } else {
    
    if (item.content_type != undefined) {
    
     if( item.content_type != jQuery('.ui-autocomplete-category').html()) {
    
              ul.append( \"<li class='ui-autocomplete-category'>\" + item.content_type + \"</li>\" );
    }
    }
    
    
    }
       
    
            that._renderItemData( ul, item );
          });
        }
      });
    
    
      var startURL = '$auto_complete_url';
            
      jQuery('#" . $this->input_id . "').catcomplete({
        minLength	: 3,
        source		: '" . $data_location . "',
        focus: function(event, ui) {
    
                    event.preventDefault();
    
    
        },
        select: function(event, ui) {
     
            if (ui.item.url.indexOf('http://') === 0) {
                
                location.href = ui.item.url;      
                
            } else {
            
              location.href = startURL + ui.item.url;
    }   
    
        
        
                   }
      });
      $('#" . $this->input_id . "').attr('autocomplete', 'on');
    });
      </script>";
    
    // 4.8.5: public pages get suggestions from assets/js/public/sp-suggest.js (no jQuery UI). The public
    // endpoint only answers guides and the A–Z list; other searches are a plain form.
    if ($this->display == "public") {
      $kind = array("guides" => "guides", "guide" => "guides", "records" => "azrecords", "azrecords" => "azrecords")[$this->collection] ?? "";
      if ($kind !== "") {
        $search_form_html = str_replace("<input type=\"text\" id=\"$f_id\"", "<input type=\"search\" id=\"$f_id\" data-sp-suggest=\"$kind\" data-sp-suggest-url=\"" . $e($PublicPath . "includes/autocomplete_data.php") . "\"", $search_form_html);
        $search_form_html = str_replace("autocomplete=\"on\"", "autocomplete=\"off\"", $search_form_html);
        $js_autocomplete_html = function_exists('sp_suggest_script') ? sp_suggest_script() : "<script src=\"" . $e(($GLOBALS['AssetPath'] ?? '') . "js/public/sp-suggest.js") . "\" defer></script>";
      } else {
        $js_autocomplete_html = "";
      }
    }

    if ($printout) {
      echo $search_form_html;
      echo $js_autocomplete_html;
    } else {
      return $search_form_html . $js_autocomplete_html;
    }
 
 }

}
