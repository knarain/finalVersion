<?php
$root=dirname(__DIR__,2).DIRECTORY_SEPARATOR;
$temp=sys_get_temp_dir().DIRECTORY_SEPARATOR.'rashmi-phase0-'.getmypid().DIRECTORY_SEPARATOR;
foreach (['public','writable','writable/logs','writable/cache','writable/session'] as $dir) if (!is_dir($temp.$dir)) mkdir($temp.$dir,0700,true);
define('HOMEPATH',$root);define('CONFIGPATH',$root.'app/Config/');define('PUBLICPATH',$temp.'public/');define('WRITEPATH',$temp.'writable/');
$_SERVER['REMOTE_ADDR']='127.0.0.1';
require $root.'system/Test/bootstrap.php';
config('Database')->tests=array_replace(config('Database')->tests,['database'=>':memory:','DBDriver'=>'SQLite3','DBPrefix'=>'','DBDebug'=>true]);
config('StaffSecurity')->sessionKey=str_repeat('offline-fixture-',4);
config('StaffSecurity')->siteURL='https://studio.example';
register_shutdown_function(function() use ($temp){
 $remove=function($path) use (&$remove){foreach (array_diff(scandir($path),['.','..']) as $name) { $item=$path.DIRECTORY_SEPARATOR.$name; is_dir($item)?$remove($item):unlink($item); }rmdir($path);};
 if (is_dir($temp) && str_starts_with($temp,sys_get_temp_dir().DIRECTORY_SEPARATOR.'rashmi-phase0-')) $remove(rtrim($temp,'/\\'));
});
