<?php
namespace SubjectsPlus\Control;

require_once __DIR__ . '/Pluslet.php';

/**
 * "Reading List" box (4.8.8): shows one course reading list (Guides → Reading Lists) with live availability.
 * The list is chosen in the box (extra: {"list": id}). Offered in the guide editor when reading lists are switched
 * on in Admin → Reading lists.
 */
#[\AllowDynamicProperties] // PHP 8.2+ compatibility
class Pluslet_ReadingList extends Pluslet {

	public function __construct( $pluslet_id, $flag, $subject_id, $isclone = 0 ) {
		parent::__construct( $pluslet_id, $flag, $subject_id, $isclone );
		$this->_type                  = 'ReadingList';
		$this->_pluslet_bonus_classes = 'type-readinglist';
	}

	private function listId(): int {
		$e = is_array( $this->_extra ) ? $this->_extra : json_decode( (string) $this->_extra, true );

		return is_array( $e ) && isset( $e['list'] ) && is_scalar( $e['list'] ) ? (int) $e['list'] : 0;
	}

	protected function onEditOutput() {
		$current = $this->listId();
		$h       = fn( $s ) => htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
		$id      = 'rl-' . (int) $this->_pluslet_id . '-' . mt_rand( 1000, 9999 );
		$out     = '<label for="' . $id . '">' . $h( sp__( 'Reading list' ) ) . '</label> <select id="' . $id . '" name="ReadingList-extra-list"><option value="">' . $h( sp__( '(choose a list)' ) ) . '</option>';
		foreach ( ReadingList::lists() as $l ) {
			$label = trim( $l['course_code'] . ' ' . $l['title'] ) . ( (int) $l['visible'] ? '' : ' (' . sp__( 'hidden' ) . ')' );
			$out  .= '<option value="' . (int) $l['list_id'] . '"' . ( (int) $l['list_id'] === $current ? ' selected' : '' ) . '>' . $h( $label ) . '</option>';
		}
		$out .= '</select><p class="faq-alert">' . $h( sp__( 'Lists are made under Guides → Reading Lists.' ) ) . '</p>';
		$this->_body = $out;
	}

	protected function onViewOutput() {
		$id          = $this->listId();
		$this->_body = $id > 0 && ReadingList::enabled() ? ReadingList::render( $id, true ) : '<p class="sp-empty">' . htmlspecialchars( sp__( 'No reading list chosen.' ), ENT_QUOTES, 'UTF-8' ) . '</p>';
	}

	public static function getMenuName() {
		return sp__( 'Reading List' );
	}

	public static function getMenuIcon() {
		return '<i class="fa fa-list-ol" title="' . sp__( 'Reading List' ) . '"></i><span class="icon-text">' . sp__( 'Reading List' ) . '</span>';
	}
}
