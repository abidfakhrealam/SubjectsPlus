<?php
/**
 * Created by PhpStorm.
 * User: cbrownroberts
 * Date: 11/18/15
 * Time: 11:12 AM
 */

namespace SubjectsPlus\Control;
require_once("Pluslet.php");


#[\AllowDynamicProperties] // PHP 8.2+ compatibility
class Pluslet_Card extends Pluslet
{

    public function __construct($pluslet_id, $flag, $subject_id, $isclone=0) {
        parent::__construct($pluslet_id, $flag, $subject_id, $isclone);

        $this->_type = "Card";
        $this->_pluslet_bonus_classes = "type-card";

        if ($this->_extra != "") {
            $this->_extra = json_decode((string) $this->_extra, true);
        }

        $querier = new Querier();
        if($this->_pluslet_id != '') {

            $qry = "SELECT title FROM pluslet WHERE pluslet_id = {$this->_pluslet_id}";
            $qry_result = $querier->query($qry);
            $this->_card_title = $qry_result;

        } else {

            $this->_card_title = "";
        }


    }

    protected function onEditOutput()
    {




        $this->_editor = '';
        $this->_body = $this->loadHtml(__DIR__ . '/views/CardEdit.php');

    }

    protected function onViewOutput()
    {



        $output = $this->loadHtml(__DIR__ . '/views/Card.php');

        $this->_body = "$output";

    }

    static function getMenuName()
    {
        return sp__('Card Image');
    }

    static function getMenuIcon()
    {
        $icon="<span class=\"icon-text guidesearch-text\">" . sp__("Image Card") . "</span>";
        return $icon;
    }


}