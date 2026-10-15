<?php
declare(strict_types=1);
// Integration check: requires local MySQL CREATE/DROP privileges. Only a uniquely
// named temporary database is written; the configured catalogue is read-only.
$config=array_replace_recursive(require __DIR__.'/../config.example.php',require __DIR__.'/../config.local.php');
$db=new PDO($config['dsn'],$config['db_user'],$config['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
if($db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql') throw new RuntimeException('MySQL is required');
$source=$db->query('SELECT data,deleted FROM games ORDER BY id')->fetchAll();
$sql=file_get_contents(__DIR__.'/../db/catalog.sql');
if(!$sql || preg_match('/^\s*(?:DROP|DELETE|TRUNCATE|USE)\s/im',$sql)) throw new RuntimeException('Snapshot must not delete records or select a different database');
$test='tq_catalog_test_'.bin2hex(random_bytes(6));
if(!preg_match('/^tq_catalog_test_[a-f0-9]{12}$/D',$test)) throw new RuntimeException('Invalid test database');
try {
    $db->exec("CREATE DATABASE `$test` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $db->exec("USE `$test`");
    $db->exec('CREATE TABLE games (id INTEGER PRIMARY KEY AUTO_INCREMENT,data TEXT NOT NULL,deleted INTEGER NOT NULL DEFAULT 0) ENGINE=InnoDB');
    $db->exec('CREATE TABLE genres (code VARCHAR(64) PRIMARY KEY,name_en VARCHAR(80) NOT NULL,name_fr VARCHAR(80) NOT NULL) ENGINE=InnoDB');
    $db->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY,details TEXT NOT NULL) ENGINE=InnoDB');
    $db->exec("INSERT INTO orders VALUES (1,'retain this receipt')");
    $q=$db->prepare('INSERT INTO games (id,data,deleted) VALUES (?,?,0)');
    $unrelated=json_encode(['name'=>'Unrelated teammate game','stock'=>19],JSON_THROW_ON_ERROR);
    $q->execute([7,$unrelated]);
    $q->execute([41,json_encode(['name'=>'UNO','stock'=>999],JSON_THROW_ON_ERROR)]);
    $db->exec($sql);
    $first=$db->query('SELECT * FROM games ORDER BY id')->fetchAll();
    $db->exec($sql);
    if($db->query('SELECT * FROM games ORDER BY id')->fetchAll()!==$first) throw new RuntimeException('Repeated import changed IDs, values or row count');
    if($db->query('SELECT data FROM games WHERE id=7')->fetchColumn()!==$unrelated) throw new RuntimeException('Conflicting local ID overwritten');
    if($db->query('SELECT details FROM orders WHERE id=1')->fetchColumn()!=='retain this receipt') throw new RuntimeException('Order data changed');
    $uno=$db->query("SELECT id FROM games WHERE LOWER(JSON_UNQUOTE(JSON_EXTRACT(data,'$.name')))='uno'")->fetchColumn();
    if((int)$uno!==41) throw new RuntimeException('Existing UNO ID was not retained');
    foreach($source as $row) {
        $expected=json_decode($row['data'],true,512,JSON_THROW_ON_ERROR); unset($expected['id']);
        if(isset($expected['image']) && str_starts_with($expected['image'],'/assets/uploads/games/')) {
            $image=__DIR__.'/../public'.$expected['image'];
            $type=getimagesize($image)[2];
            $ext=[IMAGETYPE_JPEG=>'jpg',IMAGETYPE_PNG=>'png',IMAGETYPE_WEBP=>'webp'][$type];
            $expected['image']='/assets/games/shared/'.hash_file('sha256',$image).'.'.$ext;
            if(!is_file(__DIR__.'/../public'.$expected['image'])) throw new RuntimeException('Shared image missing');
        }
        $query=$db->prepare("SELECT data,deleted FROM games WHERE LOWER(TRIM(JSON_UNQUOTE(JSON_EXTRACT(data,'$.name'))))=?");
        $query->execute([mb_strtolower(trim($expected['name']))]);
        $actual=$query->fetchAll();
        if(count($actual)!==1 || json_decode($actual[0]['data'],true,512,JSON_THROW_ON_ERROR)!==$expected || (int)$actual[0]['deleted']!==(int)$row['deleted']) throw new RuntimeException('Snapshot differs from current catalogue');
    }
    echo 'PASS: '.count($source).' games match current stock/details; images present; repeated import is stable; conflicting IDs and existing receipts preserved.'.PHP_EOL;
} finally {
    $db->exec("DROP DATABASE IF EXISTS `$test`");
}
