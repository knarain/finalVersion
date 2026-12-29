<?php
// Test-only worker. It refuses every database except a generated local fixture path.
require dirname(__DIR__).'/security/bootstrap.php';
$input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
$path=$input['database']??'';
if(!is_string($path)||!str_starts_with($path,sys_get_temp_dir().DIRECTORY_SEPARATOR.'rashmi-business-race-')||!str_ends_with($path,'.sqlite'))exit(2);
config('Database')->defaultGroup='tests';
config('Database')->tests=array_replace(config('Database')->tests,['database'=>$path,'DBDriver'=>'SQLite3','DBPrefix'=>'','DBDebug'=>true]);
$db=\Config\Database::connect('tests');$db->query('PRAGMA busy_timeout=15000');
$request=new \CodeIgniter\HTTP\IncomingRequest(config('App'),new \CodeIgniter\HTTP\URI('http://localhost/'),'{}',new \CodeIgniter\HTTP\UserAgent());
$request->setHeader('Authorization','Bearer '.$input['token']);\Config\Services::injectMock('request',$request);
try{
    if($input['operation']==='issue')$result=\App\Libraries\Business\Documents::issue((int)$input['id'],['version'=>1],$input['key']);
    elseif($input['operation']==='payment')$result=\App\Libraries\Business\Documents::payment($input['body'],$input['key']);
    else exit(2);
    echo json_encode(['ok'=>true,'id'=>$result['id'],'number'=>$result['number']??null],JSON_THROW_ON_ERROR);
}catch(\Throwable $e){echo json_encode(['ok'=>false,'error'=>get_class($e),'code'=>$e->getCode()],JSON_THROW_ON_ERROR);exit(1);}
