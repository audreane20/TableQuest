<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
$directory = __DIR__.'/../var/build1';
if (!is_dir($directory)) mkdir($directory,0700,true);
foreach (['populated','empty'] as $name) {
    $db = App\Model\Database::connect(['dsn'=>'sqlite:'.$directory.'/'.$name.'.sqlite','db_user'=>null,'db_password'=>null]);
    // Only the dedicated demonstration databases are reset, never the configured database.
    $db->exec('DELETE FROM games');
    App\Model\Catalog::seedLocations($db);
    if ($name === 'populated') App\Model\Catalog::seed($db);
    echo $name.': '.$db->query('SELECT COUNT(*) FROM games')->fetchColumn()." games\n";
}

