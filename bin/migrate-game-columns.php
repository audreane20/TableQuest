<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
$config=array_replace_recursive(require __DIR__.'/../config.example.php',is_file(__DIR__.'/../config.local.php')?require __DIR__.'/../config.local.php':[]);
$db=new PDO($config['dsn'],$config['db_user'],$config['db_password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
if(in_array('data',App\Model\GameSchema::columns($db),true)) {
    $folder=__DIR__.'/../var/database-backups';
    if(!is_dir($folder)&&!mkdir($folder,0700,true)&&!is_dir($folder))throw new RuntimeException('Cannot create private backup directory');
    file_put_contents($folder.'/.htaccess',"Require all denied\n");
    $mysql=$db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql';
    if($mysql) {$row=$db->query('SHOW CREATE TABLE games')->fetch(PDO::FETCH_NUM);$create=$row[1];}
    else $create=$db->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='games'")->fetchColumn();
    $sql="-- Legacy games backup: restore into a separate database for recovery.\n".$create.";\n";
    foreach($db->query('SELECT * FROM games ORDER BY id') as $row) {
        $sql.='INSERT INTO games (`'.implode('`,`',array_keys($row)).'`) VALUES ('.implode(',',array_map(fn($v)=>$v===null?'NULL':$db->quote((string)$v),array_values($row))).");\n";
    }
    $backup=$folder.'/games-before-columns-'.date('Ymd-His').'-'.bin2hex(random_bytes(3)).'.sql';
    if(file_put_contents($backup,$sql,LOCK_EX)!==strlen($sql))throw new RuntimeException('Backup failed; migration stopped');
    echo 'Legacy game backup saved: '.basename($backup).PHP_EOL;
}
echo App\Model\GameSchema::migrate($db)." legacy games migrated and verified. Game IDs and existing orders preserved.\n";
