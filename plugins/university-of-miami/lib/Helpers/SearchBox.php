<?php
/**
 *   @file SearchBox.php
 *   @brief	Outputs a UM Library search box 
 *
 *   @author little9 (Jamie Little)
 *   @date June 2015
 *   
 */

namespace SubjectsPlus\Institution\Miami;


#[\AllowDynamicProperties] // PHP 8.2+ compatibility
class SearchBox {
	function __construct() {
	}

	public function requireToVar($file){
		ob_start();
		require($file);

		return ob_get_clean();
	}

	public function outputBox() {
		$markup = $this->requireToVar(dirname(__DIR__, 2) . '/templates/includes/views/um-searchbox.html');
		return $markup;
	}
}