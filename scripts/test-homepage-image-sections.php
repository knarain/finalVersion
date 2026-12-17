<?php
// Isolated controller/policy integration test. No CI bootstrap or real database.
namespace App\Controllers {
    class BaseController { public $request; public $response; public function __construct(){ $this->response=new \HeaderFixture(); } }
}
namespace App\Libraries {
    class Utils {
        public static $user=['role_id'=>1]; public static $allow=true;
        public static function getAuthenticatedUser(){return self::$user;}
        public static function checkPermission($role,$module,$action){return self::$allow && $module==='Hero Images';}
        public static function formatApiResponse($data=null,$message='',$status=200){return ['status'=>$status,'results'=>$data,'message'=>$message];}
    }
}
namespace Config { class Database { public static $fixture; public static function connect(){return self::$fixture;} } }
namespace {
    class HeaderFixture { public function setHeader($key,$value){return $this;} }
    class RequestFixture { public $body; public function getJSON($assoc){return $this->body;} }
    class DatabaseFixture {
        public $images=[]; public $config=['id'=>1,'sections_json'=>null,'revision'=>0]; public $affected=0;
        public function table($name){return new BuilderFixture($this,$name);}
        public function affectedRows(){return $this->affected;}
    }
    class BuilderFixture {
        private $db; private $name; private $where=[];
        public function __construct($db,$name){$this->db=$db;$this->name=$name;}
        public function orderBy($key,$dir){return $this;}
        public function where($key,$value){$this->where[$key]=$value;return $this;}
        public function get(){return $this;}
        public function getResultArray(){return $this->db->images;}
        public function getRowArray(){return $this->db->config;}
        public function update($data){$this->db->affected=0;if($this->db->config['revision']===$this->where['revision']){$this->db->config=array_merge($this->db->config,$data);$this->db->affected=1;}return true;}
    }
    function check($condition,$message){if(!$condition)throw new \RuntimeException($message);}
    require __DIR__.'/../backend/app/Libraries/HomepageImageAssignments.php';
    require __DIR__.'/../backend/app/Controllers/Api/HomepageImages.php';
    $db=new DatabaseFixture(); \Config\Database::$fixture=$db;
    for($i=1;$i<=10;$i++)$db->images[]=['id'=>$i,'image_url'=>'uploads/hero/'.$i.'.jpg','is_active'=>1];
    $controller=new \App\Controllers\Api\HomepageImages();$controller->request=new RequestFixture();
    $policy=\App\Libraries\HomepageImageAssignments::class;
    $default=$policy::defaults($db->images);check(count($default['hero'])===10 && $default['portfolio']===[],'All unique photos default to hero without automatic allocation');
    check($controller->index()['status']===200 && $db->config['sections_json']===null,'Read must not persist assignments');
    \App\Libraries\Utils::$user=null;check($controller->adminIndex()['status']===401 && $controller->update()['status']===401,'Guest must be rejected');
    \App\Libraries\Utils::$user=['role_id'=>5];\App\Libraries\Utils::$allow=false;
    check($controller->adminIndex()['status']===403 && $controller->update()['status']===403,'Permission enforcement');
    \App\Libraries\Utils::$allow=true;
    $sections=array_fill_keys(array_keys($policy::LIMITS),[]);$sections['hero']=[1,2];$sections['portfolio']=[3,4];$sections['login']=[1];
    $controller->request->body=['revision'=>0,'sections'=>$sections];
    check($controller->update()['status']===200 && $db->config['revision']===1,'Persist independent section selections');
    check($controller->update()['status']===409,'Reject lost-update conflict');
    $controller->request->body=['revision'=>1,'sections'=>array_merge($sections,['weddings'=>[1]])];
    check($controller->update()['status']===422,'Reject duplicate homepage photo');
    $db->images[]=['id'=>11,'image_url'=>'uploads/hero/1.jpg?v=other','is_active'=>1];
    $controller->request->body=['revision'=>1,'sections'=>array_merge($sections,['weddings'=>[11]])];
    check($controller->update()['status']===422,'Reject same file at different cache-busting URLs');
    $controller->request->body=['revision'=>1,'sections'=>array_merge($sections,['weddings'=>[999]])];
    check($controller->update()['status']===422,'Reject arbitrary photo IDs');
    $controller->request->body=['revision'=>1,'sections'=>array_merge($sections,['about'=>[8,9]])];
    check($controller->update()['status']===422,'Enforce section capacity');
    $db->images[0]['is_active']=0;
    $public=$controller->index()['results']['sections'];check(count($public['hero'])===1 && !$public['login'],'Hidden image absent from every public section');
    $db->images=array_values(array_filter($db->images,fn($image)=>$image['id']!==3));
    check($controller->adminIndex()['results']['sections']['portfolio']===[4],'Deleted assignment pruned');
    $empty=array_fill_keys(array_keys($policy::LIMITS),[]);$controller->request->body=['revision'=>1,'sections'=>$empty];
    check($controller->update()['status']===200 && !$controller->index()['results']['sections']['hero'],'Explicitly empty section stays empty');
    $many=[];for($i=1;$i<=101;$i++)$many[]=['id'=>$i,'image_url'=>'uploads/hero/'.$i.'.jpg','is_active'=>1];
    $unlimited=$empty;$unlimited['hero']=range(1,101);
    check(count($policy::validate($unlimited,$many)['hero'])===101,'Hero must accept more than 20 photographs');
    echo "PASS controller/policy with mocked database: auth, permissions, default read without writes, durable assignment payload, duplicate files, capacities, hidden/deleted images, revision conflict, empty sections\n";
}
