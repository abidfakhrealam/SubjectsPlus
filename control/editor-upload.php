<?php
/**
 * Upload endpoint of the rich-text editor (replaces ckeditor/php/uploader.php).
 *
 * POST multipart: file, kind = image|file, sp_csrf. Staff session required.
 * Files go to the signed-in person's folder assets/users/_<name>/ (the folder the guide file
 * manager shows), keep a cleaned version of their name and never overwrite an existing file.
 * Answers JSON: {url, name} or {error}.
 */

require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/functions.php';

header( 'Content-Type: application/json; charset=utf-8' );
header( 'Cache-Control: no-store' );
header( 'X-Content-Type-Options: nosniff' );

function sp_editor_upload_reply( int $status, array $payload ): void {
	http_response_code( $status );
	echo json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE );
	exit;
}

if ( ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'POST' ) {
	header( 'Allow: POST' );
	sp_editor_upload_reply( 405, array( 'error' => 'POST required.' ) );
}
require_once __DIR__ . '/includes/staff_only.php'; // staff session + same-origin
if ( ! sp_csrf_valid() ) {
	sp_editor_upload_reply( 403, array( 'error' => 'Your session has expired. Reload the page and try again.' ) );
}
require_once dirname( __DIR__ ) . '/lib/SubjectsPlus/Control/ImageUploadPolicy.php';

$kind = ( $_POST['kind'] ?? '' ) === 'image' ? 'image' : 'file';
$file = $_FILES['file'] ?? null;
if ( ! is_array( $file ) || ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) !== UPLOAD_ERR_OK || ! is_uploaded_file( (string) ( $file['tmp_name'] ?? '' ) ) ) {
	$code = is_array( $file ) ? (int) ( $file['error'] ?? 0 ) : 0;
	sp_editor_upload_reply( in_array( $code, array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ? 413 : 400,
		array( 'error' => in_array( $code, array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ? 'The file is larger than the server accepts.' : 'No file was uploaded.' ) );
}
$tmp  = (string) $file['tmp_name'];
$mime = (string) ( new finfo( FILEINFO_MIME_TYPE ) )->file( $tmp );
$name = sp_safe_filename( iconv( 'UTF-8', 'ASCII//TRANSLIT//IGNORE', (string) ( $file['name'] ?? '' ) ) ?: '' );
$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
$images = array( 'image/jpeg' => array( 'jpg', 'jpeg' ), 'image/png' => array( 'png' ), 'image/gif' => array( 'gif' ), 'image/webp' => array( 'webp' ) );

if ( $kind === 'image' ) {
	$meta = sp_image_upload_validate_metadata( array( 'error' => UPLOAD_ERR_OK, 'size' => (int) $file['size'], 'tmp_name' => $tmp ) );
	if ( $meta !== null ) {
		sp_editor_upload_reply( (int) $file['size'] > 5242880 ? 413 : 400, array( 'error' => $meta ) );
	}
	if ( ! isset( $images[ $mime ] ) ) {
		sp_editor_upload_reply( 415, array( 'error' => 'Only JPEG, PNG, GIF or WebP images are accepted.' ) );
	}
	if ( ! sp_image_upload_validate_dimensions( @getimagesize( $tmp ), $mime ) ) {
		sp_editor_upload_reply( 415, array( 'error' => 'The image is damaged or too large (at most 10,000 pixels a side).' ) );
	}
	if ( ! in_array( $ext, $images[ $mime ], true ) ) {
		$name = ( pathinfo( $name, PATHINFO_FILENAME ) ?: 'image' ) . '.' . $images[ $mime ][0];
		$ext  = $images[ $mime ][0];
	}
} else {
	global $upload_whitelist;
	$allowed = array_map( 'strtolower', (array) ( $upload_whitelist ?? array() ) );
	// Never anything a web server might run or a browser render as active content.
	if ( preg_match( '/\.(php\d?|phtml|phar|pht|shtml?|cgi|pl|py|sh|asp|aspx|jsp|html?|xhtml|svg|js|mjs|htaccess|htpasswd)(\.|$)/i', $name )
		|| $ext === '' || ! in_array( $ext, $allowed, true ) ) {
		sp_editor_upload_reply( 415, array( 'error' => 'This type of file is not accepted. Allowed: ' . implode( ', ', $allowed ) . '.' ) );
	}
	$isImageExt = in_array( $ext, array( 'jpg', 'jpeg', 'png', 'gif', 'webp' ), true );
	if ( ( $isImageExt && ! isset( $images[ $mime ] ) ) || preg_match( '#^(text/html|image/svg|application/(x-)?(php|httpd|javascript|x-sh))#', $mime ) ) {
		sp_editor_upload_reply( 415, array( 'error' => 'The file content does not match its name.' ) );
	}
	$max = 20 * 1024 * 1024; // matches the upload_max_filesize recommended in INSTALL.md
	if ( (int) $file['size'] > $max ) {
		sp_editor_upload_reply( 413, array( 'error' => 'Files can be at most 20 MB.' ) );
	}
}
if ( pathinfo( $name, PATHINFO_FILENAME ) === '' ) {
	$name = ( $kind === 'image' ? 'image' : 'file' ) . '.' . $ext;
}

$folder = sp_user_folder_name( (string) ( $_SESSION['email'] ?? '' ) );
if ( $folder === '' ) {
	sp_editor_upload_reply( 403, array( 'error' => 'Your account name cannot be used as an upload folder. Ask an administrator.' ) );
}
$usersRoot = dirname( __DIR__ ) . '/assets/users';
$dir       = $usersRoot . '/' . $folder;
if ( ! is_dir( $usersRoot ) || is_link( $usersRoot ) || is_link( $dir ) ) {
	sp_editor_upload_reply( 503, array( 'error' => 'Upload storage is not available.' ) );
}
if ( ! is_dir( $dir ) && ! @mkdir( $dir, 0755 ) && ! is_dir( $dir ) ) {
	sp_editor_upload_reply( 503, array( 'error' => 'Your upload folder could not be created.' ) );
}

// Keep the name readable; add -2, -3 … instead of replacing an existing file.
$base   = pathinfo( $name, PATHINFO_FILENAME );
$target = $name;
for ( $i = 2; file_exists( $dir . '/' . $target ); $i++ ) {
	if ( $i > 999 ) {
		sp_editor_upload_reply( 409, array( 'error' => 'Too many files with this name. Rename the file and try again.' ) );
	}
	$target = $base . '-' . $i . '.' . $ext;
}
if ( ! move_uploaded_file( $tmp, $dir . '/' . $target ) ) {
	sp_editor_upload_reply( 500, array( 'error' => 'The file could not be saved.' ) );
}
@chmod( $dir . '/' . $target, 0644 );
\SubjectsPlus\Core\Log::info( 'editor upload', array( 'kind' => $kind, 'file' => $folder . '/' . $target, 'bytes' => (int) $file['size'] ) );

sp_editor_upload_reply( 201, array(
	'url'  => getRewriteBase() . 'assets/users/' . rawurlencode( $folder ) . '/' . rawurlencode( $target ),
	'name' => $target,
) );
