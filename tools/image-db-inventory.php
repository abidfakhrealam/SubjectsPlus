<?php
/** CLI-only read-only MySQL/MariaDB image reference inventory. No mutation. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
if ($argc !== 2 || $argv[1] !== '--inventory') {
    fwrite(STDERR, "Usage: SP_IMAGE_DB_DSN='mysql:host=...;dbname=...' SP_IMAGE_DB_USER=... SP_IMAGE_DB_PASSWORD=... php tools/image-db-inventory.php --inventory > inventory.json\n"); exit(2);
}
$dsn = sp_getenv('SP_IMAGE_DB_DSN'); $user = sp_getenv('SP_IMAGE_DB_USER'); $password = sp_getenv('SP_IMAGE_DB_PASSWORD');
if (!$dsn || !str_starts_with($dsn, 'mysql:') || $user === false || $password === false) {
    fwrite(STDERR, "Missing MySQL connection environment.\n"); exit(2);
}
try {
    $db = new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::MYSQL_ATTR_USE_BUFFERED_QUERY=>false]);
    $db->exec('SET SESSION TRANSACTION READ ONLY');
    $db->beginTransaction();
    $meta = $db->query("SELECT c.TABLE_NAME, c.COLUMN_NAME FROM information_schema.COLUMNS c JOIN information_schema.TABLES t ON c.TABLE_SCHEMA=t.TABLE_SCHEMA AND c.TABLE_NAME=t.TABLE_NAME WHERE c.TABLE_SCHEMA=DATABASE() AND t.TABLE_TYPE='BASE TABLE' AND c.DATA_TYPE IN ('char','varchar','tinytext','text','mediumtext','longtext','json') ORDER BY c.TABLE_NAME,c.ORDINAL_POSITION")->fetchAll();
    if (!$meta) throw new RuntimeException('No textual columns discovered');
    $refs=[]; $scanned=[]; $failures=[];
    foreach ($meta as $item) {
        $table=$item['TABLE_NAME']; $col=$item['COLUMN_NAME'];
        if (!preg_match('/\A[a-zA-Z0-9_]+\z/D',$table) || !preg_match('/\A[a-zA-Z0-9_]+\z/D',$col)) { $failures[]='Unexpected identifier'; continue; }
        $key=$table.'.'.$col;
        try {
            $stmt=$db->query("SELECT `$col` FROM `$table` WHERE `$col` LIKE '%assets/users/%'");
            $count=0;
            while ($row=$stmt->fetch(PDO::FETCH_NUM)) {
                $value=(string)$row[0];
                if (preg_match_all('~assets/users/__[a-f0-9]{32}/[a-f0-9]{40}\\.(?:jpg|png|gif|webp)~i',$value,$matches)) {
                    foreach ($matches[0] as $match) $refs[strtolower($match)]=true;
                }
                $count++;
            }
            $stmt->closeCursor(); $scanned[$key]=$count;
        } catch (Throwable $e) { $failures[]=$key; }
    }
    $db->commit();
    $paths=array_keys($refs); sort($paths,SORT_STRING);
    echo json_encode(['mode'=>'read_only_inventory','complete'=>count($failures)===0,'warning'=>'Database-only scan; external, file-based, archived and dynamically constructed references may be absent. Never use alone to authorize deletion.','columns_scanned'=>count($scanned),'matching_rows_by_column'=>$scanned,'failed_columns'=>$failures,'references'=>$paths], JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),"\n";
    if ($failures) exit(3);
} catch (Throwable $e) {
    fwrite(STDERR,"Database inventory failed; no safe completeness claim.\n"); exit(3);
}
