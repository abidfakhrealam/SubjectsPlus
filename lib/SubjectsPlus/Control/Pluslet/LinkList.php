<?php
/**
 * Created by PhpStorm.
 * User: cbrownroberts
 * Date: 3/18/16
 * Time: 3:04 PM
 */

namespace SubjectsPlus\Control;
require_once 'Pluslet.php';
use DOMDocument;
use DOMXPath;

#[\AllowDynamicProperties] // PHP 8.2+ compatibility
class Pluslet_LinkList extends Pluslet
{

    /** Context text shown above the links in the edit view (views/LinkListEdit.php). */
    protected $_contextHtml = '';



    public function __construct($pluslet_id, $flag, $subject_id, $isclone=0) {
        parent::__construct($pluslet_id, $flag, $subject_id, $isclone);

        $this->_type = "LinkList";
        $this->_pluslet_id = $pluslet_id;
        $this->_subject_id = $subject_id;
        $this->_isclone = $isclone;

    }


    static function getMenuIcon()
    {
        $icon="<i class=\"fa fa-list-ul\" title=\"" . sp__("Link List") . "\" ></i><span class=\"icon-text\">" . sp__("Link List") . "</span>";
        return $icon;
    }

    static function getMenuName()
    {
        return sp__('Link List');
    }



    protected function onViewOutput() {

    }

    protected function getLinkListId() {
        $link_list_id = "";

        if (isset($this->_body)) {
            $dom = new DOMDocument();
            $dom->loadHTML($this->_body);
            $xpath = new DOMXPath($dom);
            $query = "//div[@data-link-list-id]";
            $entries = $xpath->query($query);
            $link_list_id = $entries[0]->getAttribute("data-link-list-id");
        }
        return $link_list_id;
    }


    /** Inner HTML of the context block (div.link-list-text-top / -bottom) for the editor. */
    protected function getContextHtml(string $linkText): string {
        if (trim($linkText) === '') {
            return '';
        }
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><div id="sp-ll-root">' . $linkText . '</div>', LIBXML_NONET);
        libxml_clear_errors();
        $xpath = new DOMXPath($dom);
        $block = $xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " link-list-text-top ") or contains(concat(" ", normalize-space(@class), " "), " link-list-text-bottom ")]')->item(0);
        if (!$block) {
            return '';
        }
        $html = '';
        foreach ($block->childNodes as $child) {
            $html .= $dom->saveHTML($child);
        }
        return $html;
    }

    protected function getLinkListText() {
        $link_list_text = "";

        if (isset($this->_body)) {
            $dom = new DOMDocument();
            libxml_use_internal_errors(true);
            $dom->loadHTML($this->_body);

            $xpath = new DOMXPath($dom);
            $query = '//ul[contains(@class, "link-list-display")]';
            $list = $xpath->query($query);

            if( (is_object($list) == true) && ($list->length > 0) ) {

                $newEl = $dom->createElement('div');
                $newNode = $dom->appendChild($newEl);
                $theList = $list->item(0);
                $newNode->appendChild($theList);
                $dom->removeChild($newNode);
                $link_list_text = $dom->saveHTML();
            }

        }

        return $link_list_text;
    }


    protected function onEditOutput() {

        $this->_linkText = $this->getLinkListText();
        $this->_contextHtml = $this->getContextHtml((string) $this->_linkText);
        $this->_editor = '';

        $this->_body .= $this->loadHtml(__DIR__ . '/views/LinkListEdit.php');

    }


}