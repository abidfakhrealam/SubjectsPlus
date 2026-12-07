<?php
namespace SubjectsPlus\Control;

require_once __DIR__ . '/Pluslet.php';

/**
 * "Citation Helper" box (4.8.8): a DOI / ISBN field that opens the citation helper (subjects/cite.php) with the
 * reference in five styles, and a link to enter the details by hand. Nothing to set up in the box.
 */
#[\AllowDynamicProperties] // PHP 8.2+ compatibility
class Pluslet_CitationHelper extends Pluslet {

	public function __construct( $pluslet_id, $flag, $subject_id, $isclone = 0 ) {
		parent::__construct( $pluslet_id, $flag, $subject_id, $isclone );
		$this->_type                  = 'CitationHelper';
		$this->_pluslet_bonus_classes = 'type-citationhelper';
	}

	protected function onEditOutput() {
		$this->_body = '<p>' . htmlspecialchars( sp__( 'Shows a DOI / ISBN field that writes a reference in APA, MLA, Chicago, Harvard and IEEE. Nothing to set up.' ), ENT_QUOTES, 'UTF-8' ) . '</p>';
	}

	protected function onViewOutput() {
		$h   = fn( $s ) => htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
		$p   = (string) ( $GLOBALS['PublicPath'] ?? '' );
		$id  = 'sp-cite-box-' . (int) $this->_pluslet_id;
		$this->_body = '<form class="sp-cite-box" method="get" action="' . $h( $p . 'cite.php' ) . '" role="search" aria-label="' . $h( sp__( 'Cite a work' ) ) . '">'
			. '<label for="' . $id . '">' . $h( sp__( 'DOI or ISBN' ) ) . '</label> '
			. '<span class="sp-cite__row"><input type="text" id="' . $id . '" name="q" maxlength="300" placeholder="10.1000/xyz123" autocomplete="off"> '
			. '<button type="submit" class="sp-button">' . $h( sp__( 'Cite' ) ) . '</button></span></form>'
			. '<p class="sp-cite-box__more"><a href="' . $h( $p . 'cite.php?mode=manual' ) . '">' . $h( sp__( 'Enter the details yourself' ) ) . '</a> · '
			. $h( sp__( 'APA, MLA, Chicago, Harvard, IEEE' ) ) . '</p>';
	}

	public static function getMenuName() {
		return sp__( 'Citation Helper' );
	}

	public static function getMenuIcon() {
		return '<i class="fa fa-quote-right" title="' . sp__( 'Citation Helper' ) . '"></i><span class="icon-text">' . sp__( 'Citation Helper' ) . '</span>';
	}
}
