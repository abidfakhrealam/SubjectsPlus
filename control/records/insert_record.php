<?php
include("../includes/autoloader.php");
include("../includes/config.php");
include("../includes/functions.php");
require_once( __DIR__ . "/../includes/staff_only.php" ); // staff only
use SubjectsPlus\Control\Querier;
use SubjectsPlus\Control\AzRecord\TitleFactory;
use SubjectsPlus\Control\AzRecord\LocationFactory;

$db = new Querier();


// Return one JSON response after all record/location operations, not before them.
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo json_encode(array('response' => 'error', 'error' => 'POST required'));
    exit;
}
$title_json = file_get_contents('php://input');
$title_array = json_decode((string) $title_json, true);
if (!is_array($title_array) || !isset($title_array['title']) ||
    !is_string($title_array['title']) || trim($title_array['title']) === '' ||
    !isset($title_array['locations']) || !is_array($title_array['locations']) ||
    count($title_array['locations']) === 0) {
    http_response_code(400);
    echo json_encode(array('response' => 'error', 'error' => 'Invalid record or missing locations'));
    exit;
}
foreach ($title_array['locations'] as $location) {
    if (!is_array($location)) {
        http_response_code(400);
        echo json_encode(array('response' => 'error', 'error' => 'Invalid location'));
        exit;
    }
}

try {
    // One PDO connection and one transaction for all related rows.
    // Use exception mode locally: the legacy DAL silently ignores failed statements.
    $pdo = $db->getConnection();
    $previousMode = $pdo->getAttribute(\PDO::ATTR_ERRMODE);
    $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    if (!$pdo->beginTransaction()) {
        throw new \RuntimeException('Could not start record transaction');
    }
    $title = TitleFactory::create($title_array);
    $insertTitle = $pdo->prepare('INSERT INTO title (title, alternate_title, description, pre, last_modified_by) VALUES (?, ?, ?, ?, ?)');
    $insertTitle->execute(array($title->getTitle(), $title->getAlternateTitle(), $title->getDescription(), $title->getPre(), $title->getLastModifiedBy()));
    $title_insert_id = (int) $pdo->lastInsertId();
    if ($title_insert_id <= 0) throw new \RuntimeException('No title ID returned');
    $subjects = $title->getSubjects();
    if (is_array($subjects)) {
        $insertRank = $pdo->prepare('INSERT INTO `rank` (title_id, subject_id, source_id, `rank`) VALUES (?, ?, 3, 1)');
        foreach ($subjects as $subject) {
            if (!isset($subject['subject_id']) || !filter_var($subject['subject_id'], FILTER_VALIDATE_INT)) throw new \InvalidArgumentException('Invalid subject ID');
            $insertRank->execute(array($title_insert_id, (int) $subject['subject_id']));
        }
    }
    $insertLocation = $pdo->prepare('INSERT INTO location (format, call_number, location, access_restrictions, eres_display, display_note, helpguide, citation_guide, ctags, record_status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $insertLink = $pdo->prepare('INSERT INTO location_title (location_id, title_id) VALUES (?, ?)');
    foreach ($title_array['locations'] as $location) {
        $item = LocationFactory::create($location);
        $insertLocation->execute(array($item->getFormat(), $item->getCallNumber(), $item->getLocation(), $item->getAccessRestrictions(), $item->getEresDisplay(), $item->getDisplayNote(), $item->getHelpguide(), $item->getCitationGuide(), $item->getCtags(), $item->getRecordStatus()));
        $locationId = (int) $pdo->lastInsertId();
        if ($locationId <= 0) throw new \RuntimeException('No location ID returned');
        $insertLink->execute(array($locationId, $title_insert_id));
    }
    if (!$pdo->commit()) throw new \RuntimeException('Record transaction commit failed');
    $pdo->setAttribute(\PDO::ATTR_ERRMODE, $previousMode);
    echo json_encode(array(
        'response' => getControlURL() . '/records/record.php?record_id=' . $title_insert_id,
        'record_id' => $title_insert_id,
        'record' => $title_array
    ));
} catch (\Throwable $error) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    if (isset($pdo, $previousMode)) $pdo->setAttribute(\PDO::ATTR_ERRMODE, $previousMode);
    error_log('SubjectsPlus record insertion failed: ' . $error->getMessage());
    http_response_code(500);
    echo json_encode(array('response' => 'error', 'error' => 'Record could not be fully saved; contact an administrator before retrying to avoid duplicates'));
}
