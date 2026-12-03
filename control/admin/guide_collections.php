<?php
/**
 * @file guide_collections.php
 * @brief Admin → Guide Collections (4.8.5): create, edit, order and publish collections of guides.
 *
 * A collection has a name, short name (its address: collection.php?d=<short name>), description, optional
 * cover image and librarian, a "featured" flag (homepage) and a published/draft state. Its guides are kept
 * in the order chosen here. Plain forms (no JavaScript needed); every change is a POST that header.php has
 * checked for origin and CSRF token. Drag and drop (assets/js/admin/sp-collections-admin.js) only adds a
 * quicker way to set the same orders.
 */

use SubjectsPlus\Control\Collections;
use SubjectsPlus\Core\Html;

$subsubcat  = "";
$subcat     = "admin";
$page_title = "Guide Collections";

include( "../includes/header.php" );

$e     = fn( $s ) => Html::e( (string) $s );
$self  = 'guide_collections.php';
$msg   = '';
$errs  = array();
$id    = isset( $_REQUEST['id'] ) && ctype_digit( (string) $_REQUEST['id'] ) ? (int) $_REQUEST['id'] : 0;
$isNew = isset( $_GET['new'] );

print '<div class="sp-page sp-section-page">' . sp_section_head( sp__( 'Admin' ), sp__( 'Guide collections' ),
	sp__( 'Sets of guides for a course, a program or a group of readers. Visitors find them on the Guide collections page, in search and, when featured, on the homepage.' ),
	array( array( sp__( 'Guide collections page' ), $PublicPath . 'collection.php' ) ) );

if ( ! Collections::ready() ) {
	print '<p class="sp-alert sp-alert--warning">' . $e( sp__( 'Apply the database updates first (Admin → Database Updates).' ) ) . '</p></div>';
	include( "../includes/footer.php" );
	return;
}

// ---------------------------------------------------------------- changes (POST)
if ( $_SERVER['REQUEST_METHOD'] === 'POST' ) {
	$do = (string) ( $_POST['do'] ?? '' );
	switch ( $do ) {
		case 'save':
			list( $saved, $errs ) = Collections::save( $_POST, $id );
			if ( $saved ) {
				if ( ! empty( $_POST['remove_cover'] ) ) {
					Collections::removeCover( $saved );
				}
				if ( isset( $_FILES['cover'] ) && (int) ( $_FILES['cover']['error'] ?? UPLOAD_ERR_NO_FILE ) !== UPLOAD_ERR_NO_FILE ) {
					$ce = Collections::setCover( $saved, (array) $_FILES['cover'] );
					if ( $ce !== '' ) {
						$errs[] = $ce;
					}
				}
				$id    = $saved;
				$isNew = false;
				$msg   = $errs ? '' : sp__( 'Saved.' );
			}
			break;
		case 'delete':
			if ( $id ) {
				Collections::delete( $id );
				$id  = 0;
				$msg = sp__( 'The collection was deleted. Its guides were not changed.' );
			}
			break;
		case 'up':
		case 'down':
			Collections::move( (int) ( $_POST['cid'] ?? 0 ), $do === 'up' ? -1 : 1 );
			break;
		case 'order':
			Collections::order( array_filter( array_map( 'intval', explode( ',', (string) ( $_POST['ids'] ?? '' ) ) ) ) );
			$msg = sp__( 'Order saved.' );
			break;
		case 'guides':
			if ( $id ) {
				$list = array_map( fn( $g ) => (int) $g['subject_id'], Collections::guidesOf( $id ) );
				$g    = (int) ( $_POST['gid'] ?? 0 );
				$i    = array_search( $g, $list, true );
				$act  = (string) ( $_POST['act'] ?? '' );
				if ( $act === 'add' && $g && $i === false ) {
					$list[] = $g;
				} elseif ( $act === 'remove' && $i !== false ) {
					array_splice( $list, $i, 1 );
				} elseif ( ( $act === 'up' || $act === 'down' ) && $i !== false ) {
					$j = $i + ( $act === 'up' ? -1 : 1 );
					if ( isset( $list[ $j ] ) ) {
						list( $list[ $i ], $list[ $j ] ) = array( $list[ $j ], $list[ $i ] );
					}
				} elseif ( $act === 'order' ) {
					$list = array_map( 'intval', array_filter( explode( ',', (string) ( $_POST['ids'] ?? '' ) ) ) );
				}
				Collections::setGuides( $id, $list );
			}
			break;
	}
}

$all  = Collections::all( false, 0 );
$cur  = null;
foreach ( $all as $c ) {
	if ( $c['id'] === $id ) {
		$cur = $c;
	}
}
$pdo    = \SubjectsPlus\Control\Schema::conn();
$staff  = $pdo->query( "SELECT staff_id, fname, lname FROM staff WHERE active = 1 ORDER BY lname, fname" );
$hidden = '<input type="hidden" name="sp_csrf" value="' . $e( sp_csrf_token() ) . '">';
?>
<?php if ( $msg ) : ?><p class="sp-alert sp-alert--success" role="status"><?php echo $e( $msg ); ?></p><?php endif; ?>
<?php if ( $errs ) : ?><div class="sp-alert sp-alert--danger" role="alert"><ul><?php foreach ( $errs as $x ) : ?><li><?php echo $e( $x ); ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<div class="sp-collections-admin">
<section class="sp-panel sp-collections-admin__list" aria-labelledby="gc-list-h">
	<h2 id="gc-list-h"><?php echo $e( sp__( 'Collections' ) ); ?></h2>
	<p><a class="button pure-button pure-button-primary" href="<?php echo $e( $self ); ?>?new=1"><?php echo $e( sp__( 'New collection' ) ); ?></a></p>
	<?php if ( ! $all ) : ?>
		<p><?php echo $e( sp__( 'No collections yet.' ) ); ?></p>
	<?php else : ?>
	<p class="sp-help"><?php echo $e( sp__( 'Visitors see them in this order. Drag a row, or use the arrows.' ) ); ?></p>
	<ol class="sp-sortable" data-sp-sortable="collections">
		<?php foreach ( $all as $i => $c ) : ?>
		<li data-id="<?php echo (int) $c['id']; ?>"<?php echo $c['id'] === $id ? ' aria-current="true"' : ''; ?>>
			<a href="<?php echo $e( $self ); ?>?id=<?php echo (int) $c['id']; ?>"><?php echo $e( $c['title'] ); ?></a>
			<span class="sp-collections-admin__badges">
				<?php if ( ! $c['published'] ) : ?><span class="sp-badge"><?php echo $e( sp__( 'Draft' ) ); ?></span><?php endif; ?>
				<?php if ( $c['featured'] ) : ?><span class="sp-badge sp-badge--success"><?php echo $e( sp__( 'Featured' ) ); ?></span><?php endif; ?>
				<?php if ( $c['inactive'] ) : ?><span class="sp-badge sp-badge--danger" title="<?php echo $e( sp__( 'Guides that are not public are not shown to visitors' ) ); ?>"><?php echo $e( sprintf( sp__( '%d not public' ), $c['inactive'] ) ); ?></span><?php endif; ?>
				<span class="sp-count"><?php echo (int) $c['count']; ?></span>
			</span>
			<span class="sp-move">
				<form method="post" action="<?php echo $e( $self ); ?>?id=<?php echo (int) $id; ?>"><?php echo $hidden; ?><input type="hidden" name="cid" value="<?php echo (int) $c['id']; ?>">
					<button type="submit" name="do" value="up" class="sp-icon-btn"<?php echo $i === 0 ? ' disabled' : ''; ?> aria-label="<?php echo $e( sprintf( sp__( 'Move %s up' ), $c['title'] ) ); ?>">↑</button>
					<button type="submit" name="do" value="down" class="sp-icon-btn"<?php echo $i === count( $all ) - 1 ? ' disabled' : ''; ?> aria-label="<?php echo $e( sprintf( sp__( 'Move %s down' ), $c['title'] ) ); ?>">↓</button>
				</form>
			</span>
		</li>
		<?php endforeach; ?>
	</ol>
	<form method="post" action="<?php echo $e( $self ); ?>?id=<?php echo (int) $id; ?>" data-sp-sortable-form="collections" hidden><?php echo $hidden; ?><input type="hidden" name="do" value="order"><input type="hidden" name="ids" value=""></form>
	<?php endif; ?>
</section>

<?php if ( $cur || $isNew ) : $c = $cur ?? array( 'id' => 0, 'title' => '', 'shortform' => '', 'description' => '', 'staff_id' => 0, 'featured' => false, 'published' => true, 'cover' => '', 'cover_url' => '', 'url' => '' );
	$posted = $errs && $_SERVER['REQUEST_METHOD'] === 'POST' && ( $_POST['do'] ?? '' ) === 'save'; // show what was typed when saving failed
	$v = fn( $k ) => $posted ? (string) ( $_POST[ $k ] ?? '' ) : (string) $c[ $k ]; ?>
<section class="sp-panel sp-collections-admin__edit" aria-labelledby="gc-edit-h">
	<h2 id="gc-edit-h"><?php echo $e( $c['id'] ? sprintf( sp__( 'Edit “%s”' ), $c['title'] ) : sp__( 'New collection' ) ); ?></h2>
	<?php if ( $c['id'] && $c['published'] ) : ?><p><a href="<?php echo $e( $PublicPath . $c['url'] ); ?>" target="_blank" rel="noopener"><?php echo $e( sp__( 'See it on the public site' ) ); ?></a></p>
	<?php elseif ( $c['id'] ) : ?><p class="sp-help"><?php echo $e( sp__( 'Draft: visitors cannot see it until you tick “Published”.' ) ); ?></p><?php endif; ?>
	<form method="post" action="<?php echo $e( $self ); ?><?php echo $c['id'] ? '?id=' . (int) $c['id'] : '?new=1'; ?>" enctype="multipart/form-data" class="pure-form pure-form-stacked">
		<?php echo $hidden; ?><input type="hidden" name="do" value="save">
		<label for="gc-title"><?php echo $e( sp__( 'Name' ) ); ?></label>
		<input id="gc-title" name="title" type="text" maxlength="200" required value="<?php echo $e( $v( 'title' ) ); ?>">
		<label for="gc-short"><?php echo $e( sp__( 'Short name (its address; letters, digits and dashes; made from the name when empty)' ) ); ?></label>
		<input id="gc-short" name="shortform" type="text" maxlength="60" pattern="[A-Za-z0-9-]*" value="<?php echo $e( $v( 'shortform' ) ); ?>">
		<label for="gc-desc"><?php echo $e( sp__( 'Description' ) ); ?></label>
		<textarea id="gc-desc" name="description" rows="4" maxlength="2000"><?php echo $e( $v( 'description' ) ); ?></textarea>
		<label for="gc-staff"><?php echo $e( sp__( 'Librarian (shown as “Put together by”)' ) ); ?></label>
		<select id="gc-staff" name="staff_id">
			<option value="0"><?php echo $e( sp__( '— nobody —' ) ); ?></option>
			<?php foreach ( $staff ? $staff->fetchAll( PDO::FETCH_ASSOC ) : array() as $s ) : ?>
			<option value="<?php echo (int) $s['staff_id']; ?>"<?php echo (int) $s['staff_id'] === (int) $v( 'staff_id' ) ? ' selected' : ''; ?>><?php echo $e( $s['lname'] . ', ' . $s['fname'] ); ?></option>
			<?php endforeach; ?>
		</select>
		<label class="sp-check"><input type="checkbox" name="published" value="1"<?php echo ( $posted ? ! empty( $_POST['published'] ) : $c['published'] ) ? ' checked' : ''; ?>> <?php echo $e( sp__( 'Published (visitors can see it)' ) ); ?></label>
		<label class="sp-check"><input type="checkbox" name="featured" value="1"<?php echo ( $posted ? ! empty( $_POST['featured'] ) : $c['featured'] ) ? ' checked' : ''; ?>> <?php echo $e( sp__( 'Featured on the homepage' ) ); ?></label>
		<fieldset>
			<legend><?php echo $e( sp__( 'Cover image' ) ); ?></legend>
			<?php if ( $c['cover_url'] !== '' ) : ?>
				<img src="<?php echo $e( $c['cover_url'] ); ?>" alt="" class="sp-collections-admin__cover">
				<label class="sp-check"><input type="checkbox" name="remove_cover" value="1"> <?php echo $e( sp__( 'Remove the cover' ) ); ?></label>
			<?php endif; ?>
			<label for="gc-cover"><?php echo $e( sp__( 'JPEG, PNG or WebP, up to 2 MB, at least 200 × 100 pixels; wide images work best' ) ); ?></label>
			<input id="gc-cover" name="cover" type="file" accept="image/jpeg,image/png,image/webp">
		</fieldset>
		<button type="submit" class="button pure-button pure-button-primary"><?php echo $e( sp__( 'Save' ) ); ?></button>
	</form>
	<?php if ( $c['id'] ) : ?>
	<form method="post" action="<?php echo $e( $self ); ?>?id=<?php echo (int) $c['id']; ?>" class="sp-collections-admin__delete"><?php echo $hidden; ?>
		<button type="submit" name="do" value="delete" class="button sp-danger-button" data-sp-confirm="<?php echo $e( sp__( 'Delete this collection? Its guides are not changed.' ) ); ?>"><?php echo $e( sp__( 'Delete collection' ) ); ?></button>
	</form>
	<?php endif; ?>
</section>

	<?php if ( $c['id'] ) :
		$guides = Collections::guidesOf( (int) $c['id'] );
		$in     = array_map( fn( $g ) => (int) $g['subject_id'], $guides );
		$any    = $pdo->query( "SELECT subject_id, subject, type, active FROM subject WHERE type != 'Placeholder' ORDER BY type, subject" );
		$bytype = array();
		foreach ( $any ? $any->fetchAll( PDO::FETCH_ASSOC ) : array() as $g ) {
			if ( ! in_array( (int) $g['subject_id'], $in, true ) ) {
				$bytype[ (string) $g['type'] ][] = $g;
			}
		} ?>
<section class="sp-panel sp-collections-admin__guides" aria-labelledby="gc-guides-h">
	<h2 id="gc-guides-h"><?php echo $e( sprintf( sp__( 'Guides in “%s”' ), $c['title'] ) ); ?></h2>
	<?php if ( count( array_filter( $guides, fn( $g ) => (int) $g['active'] !== 1 ) ) ) : ?>
		<p class="sp-alert sp-alert--warning"><?php echo $e( sp__( 'Guides marked “not public” are hidden from visitors until the guide is made public again.' ) ); ?></p>
	<?php endif; ?>
	<?php if ( ! $guides ) : ?><p><?php echo $e( sp__( 'No guides yet. Add the first one below.' ) ); ?></p><?php else : ?>
	<ol class="sp-sortable" data-sp-sortable="guides">
		<?php foreach ( $guides as $i => $g ) : ?>
		<li data-id="<?php echo (int) $g['subject_id']; ?>">
			<span><?php echo $e( html_entity_decode( (string) $g['subject'], ENT_QUOTES, 'UTF-8' ) ); ?> <span class="sp-meta"><?php echo $e( $g['type'] ); ?></span>
				<?php if ( (int) $g['active'] !== 1 ) : ?><span class="sp-badge sp-badge--danger"><?php echo $e( sp__( 'not public' ) ); ?></span><?php endif; ?></span>
			<span class="sp-move">
				<form method="post" action="<?php echo $e( $self ); ?>?id=<?php echo (int) $c['id']; ?>"><?php echo $hidden; ?><input type="hidden" name="do" value="guides"><input type="hidden" name="gid" value="<?php echo (int) $g['subject_id']; ?>">
					<button type="submit" name="act" value="up" class="sp-icon-btn"<?php echo $i === 0 ? ' disabled' : ''; ?> aria-label="<?php echo $e( sp__( 'Move up' ) ); ?>">↑</button>
					<button type="submit" name="act" value="down" class="sp-icon-btn"<?php echo $i === count( $guides ) - 1 ? ' disabled' : ''; ?> aria-label="<?php echo $e( sp__( 'Move down' ) ); ?>">↓</button>
					<button type="submit" name="act" value="remove" class="sp-icon-btn" aria-label="<?php echo $e( sp__( 'Remove from this collection' ) ); ?>">✕</button>
				</form>
			</span>
		</li>
		<?php endforeach; ?>
	</ol>
	<form method="post" action="<?php echo $e( $self ); ?>?id=<?php echo (int) $c['id']; ?>" data-sp-sortable-form="guides" hidden><?php echo $hidden; ?><input type="hidden" name="do" value="guides"><input type="hidden" name="act" value="order"><input type="hidden" name="ids" value=""></form>
	<?php endif; ?>
	<form method="post" action="<?php echo $e( $self ); ?>?id=<?php echo (int) $c['id']; ?>" class="pure-form sp-collections-admin__add"><?php echo $hidden; ?>
		<input type="hidden" name="do" value="guides"><input type="hidden" name="act" value="add">
		<label for="gc-add"><?php echo $e( sp__( 'Add a guide' ) ); ?></label>
		<select id="gc-add" name="gid" required>
			<option value=""><?php echo $e( sp__( '— choose —' ) ); ?></option>
			<?php foreach ( $bytype as $t => $list ) : ?>
			<optgroup label="<?php echo $e( $t ); ?>"><?php foreach ( $list as $g ) : ?>
				<option value="<?php echo (int) $g['subject_id']; ?>"><?php echo $e( html_entity_decode( (string) $g['subject'], ENT_QUOTES, 'UTF-8' ) . ( (int) $g['active'] !== 1 ? ' (' . sp__( 'not public' ) . ')' : '' ) ); ?></option>
			<?php endforeach; ?></optgroup>
			<?php endforeach; ?>
		</select>
		<button type="submit" class="button pure-button"><?php echo $e( sp__( 'Add' ) ); ?></button>
	</form>
</section>
	<?php endif; ?>
<?php endif; ?>
</div>
</div>
<script src="<?php echo $e( $AssetPath ); ?>js/admin/sp-collections-admin.js<?php echo $e( sp_asset_v() ); ?>" defer></script>
<?php
include( "../includes/footer.php" );
