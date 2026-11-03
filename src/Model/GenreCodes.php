<?php
declare(strict_types=1);
namespace App\Model;
use PDO;

final class GenreCodes
{
    public static function choose(PDO $db, string $name, ?string $ignore = null): string
    {
        $genres=[];
        foreach($db->query('SELECT code,name_en,name_fr FROM genres ORDER BY code') as $genre) {
            if($genre['code']===$ignore)continue;
            if(mb_strtolower(trim($genre['name_en']))===mb_strtolower(trim($name)))return $genre['code'];
            $genres[$genre['code']]=$genre;
        }
        $ascii=function_exists('iconv')?iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$name):$name;
        $base=trim(preg_replace('/[^a-z0-9]+/','-',strtolower($ascii===false?$name:$ascii)),'-');
        $base=rtrim(substr($base?:'category',0,54),'-');
        $candidate=$base;$number=2;
        while(isset($genres[$candidate]))$candidate=$base.'-'.$number++;
        return $candidate;
    }

    public static function migrate(PDO $db): array
    {
        $changes=[];
        $db->beginTransaction();
        try {
            $genres=$db->query('SELECT code,name_en,name_fr FROM genres ORDER BY code')->fetchAll(PDO::FETCH_ASSOC);
            foreach($genres as $genre) {
                $old=$genre['code'];
                if(!preg_match('/^genre-[a-f0-9]{40}$/D',$old))continue;
                $new=self::choose($db,$genre['name_en'],$old);
                // Never discard a distinct translated category when labels collide.
                $check=$db->prepare('SELECT name_en,name_fr FROM genres WHERE code=?');$check->execute([$new]);$existing=$check->fetch(PDO::FETCH_ASSOC);
                if($existing && ($existing['name_en']!==$genre['name_en'] || $existing['name_fr']!==$genre['name_fr'])) {
                    $base=rtrim(substr($new,0,54),'-');$number=2;
                    do{$new=$base.'-'.$number++;$check->execute([$new]);}while($check->fetch());
                    $existing=false;
                }
                if(!$existing)$db->prepare('INSERT INTO genres(code,name_en,name_fr) VALUES(?,?,?)')->execute([$new,$genre['name_en'],$genre['name_fr']]);
                $db->prepare('UPDATE games SET genre=? WHERE genre=?')->execute([$new,$old]);
                $db->prepare('DELETE FROM genres WHERE code=?')->execute([$old]);
                $changes[$old]=$new;
            }
            $db->commit();return $changes;
        } catch(\Throwable $error){if($db->inTransaction())$db->rollBack();throw $error;}
    }
}
