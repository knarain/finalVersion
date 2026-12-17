<?php
namespace CodeIgniter\HTTP { interface ResponseInterface {const HTTP_BAD_REQUEST=400,HTTP_UNAUTHORIZED=401,HTTP_NOT_FOUND=404,HTTP_OK=200;} }
namespace App\Controllers {class BaseController {public $request;public $response;}}
namespace App\Models {
 class FixtureModel {
  public $conditions=[];
  public function where($key,$value){$this->conditions[$key]=$value;return $this;}
  public function first(){foreach($GLOBALS['rows'][static::class]??[] as $row){$ok=true;foreach($this->conditions as $key=>$value){if(str_ends_with($key,' >')){$ok=$ok&&($row[substr($key,0,-2)]??'')>$value;}else{$ok=$ok&&($row[$key]??null)==$value;}}if($ok){$this->conditions=[];return $row;}}$this->conditions=[];return null;}
 }
 class AlbumModel extends FixtureModel{} class AlbumImageModel extends FixtureModel{}
 class AlbumAuthCredentialModel extends FixtureModel{} class AlbumAuthTokenModel extends FixtureModel{} class CategoryModel extends FixtureModel{}
}
namespace App\Libraries {
 class Utils {
  public static $user=['role_id'=>1],$allow=true;
  public static function getAuthenticatedUser(){return self::$user;}
  public static function checkPermission($role,$module,$action){return self::$allow&&$module==='Albums';}
  public static function formatApiResponse($results=null,$message='',$status=200){return ['status'=>$status,'results'=>$results,'message'=>$message];}
  public static function getPaginationData($model,$filters,$page,$size,$order){
   $rows=array_values(array_filter($GLOBALS['rows'][get_class($model)],fn($row)=>$row['album_id']===$filters['album_id']));
   usort($rows,function($a,$b)use($order){foreach($order as $field=>$dir){$comparison=is_string($a[$field])?strcasecmp($a[$field],$b[$field]):$a[$field]<=>$b[$field];if($comparison)return $dir==='DESC'?-$comparison:$comparison;}return 0;});
   return ['data'=>array_slice($rows,($page-1)*$size,$size),'pagination'=>['total_items'=>count($rows),'total_pages'=>max(1,(int)ceil(count($rows)/$size)),'page_number'=>$page,'page_size'=>$size]];
  }
 }
}
namespace Config {class Database {public static $db;public static function connect(){return self::$db;}}}
namespace {
 class RequestFixture {public $query=[],$body=[],$auth='';public function getGet($key){return $this->query[$key]??null;}public function getHeaderLine($name){return $this->auth;}public function getJSON($assoc){return $this->body;}}
 class ResponseFixture {public function setHeader($name,$value){return $this;}}
 class DatabaseFixture {
  public $row=['id'=>1,'page_size'=>2,'revision'=>0];public $affected=0;public $promotionReady=true;
  public function fieldExists($field,$table){return $this->promotionReady;}public function table($name){return new BuilderFixture($this);}public function affectedRows(){return $this->affected;}
 }
 class BuilderFixture {
  private $db;private $conditions=[];public function __construct($db){$this->db=$db;}
  public function where($key,$value){$this->conditions[$key]=$value;return $this;}
  public function get(){return $this;}public function getRowArray(){return $this->db->row;}
  public function update($data){$this->db->affected=0;if($this->db->row['revision']===$this->conditions['revision']){$this->db->row=array_merge($this->db->row,$data);$this->db->affected=1;}}
 }
 function check($ok,$label){if(!$ok)throw new \RuntimeException($label);}
 require __DIR__.'/../backend/app/Libraries/AlbumGalleryOptions.php';require __DIR__.'/../backend/app/Controllers/Api/Albums.php';require __DIR__.'/../backend/app/Controllers/Api/AlbumGallerySettings.php';
 $rows=[\App\Models\AlbumModel::class=>[['id'=>1,'album_code'=>'public','is_locked'=>0,'is_download'=>1],['id'=>2,'album_code'=>'private','is_locked'=>1,'is_download'=>0]],\App\Models\AlbumImageModel::class=>[],\App\Models\AlbumAuthTokenModel::class=>[['token'=>'fixture-token','album_id'=>2,'expires_at'=>date('Y-m-d H:i:s',time()+3600)]]];
 foreach(['Z.jpg','B.jpg','A.jpg','D.jpg','C.jpg','A.jpg']as $i=>$name)$rows[\App\Models\AlbumImageModel::class][]=['id'=>$i+1,'album_id'=>1,'filename'=>$name,'file_url'=>'uploads/albums/1/'.$name,'caption'=>''];
 $rows[\App\Models\AlbumImageModel::class][]=['id'=>99,'album_id'=>2,'filename'=>'private.jpg','file_url'=>'uploads/albums/2/private.jpg','caption'=>''];
 $db=new DatabaseFixture();\Config\Database::$db=$db;
 $album=new \App\Controllers\Api\Albums();$album->request=new RequestFixture();
 foreach([['oldest',1,[1,2]],['newest',1,[6,5]],['name_asc',1,[3,6]],['name_asc',2,[2,5]],['name_desc',1,[1,4]]]as [$sort,$page,$ids]){
  $album->request->query=['sort'=>$sort,'page'=>$page];$result=$album->imagesByCode('public');check(array_column($result['results']['images'],'id')===$ids,'Global stable sorting '.$sort);check($result['results']['pagination']['page_size']===2,'Configured pagination');
 }
 $album->request->query=['sort'=>'filename; DROP TABLE albums','page_size'=>100000];$result=$album->imagesByCode('public');check($result['results']['galleryOptions']['sort']==='oldest'&&count($result['results']['images'])===2,'Unknown sort/size fallback');
 check($album->imagesByCode('private')['status']===401,'Private album rejects missing token');$album->request->auth='Bearer wrong';check($album->imagesByCode('private')['status']===401,'Wrong token rejected');
 $album->request->auth='Bearer fixture-token';$result=$album->imagesByCode('private');check($result['results']['images'][0]['id']===99&&$result['results']['images'][0]['isDownload']===false,'Private scope/download restriction');
 $rows[\App\Models\AlbumAuthTokenModel::class][0]['expires_at']='2000-01-01 00:00:00';check($album->imagesByCode('private')['status']===401,'Expired token rejected');
 $settings=new \App\Controllers\Api\AlbumGallerySettings();$settings->request=new RequestFixture();$settings->response=new ResponseFixture();
 \App\Libraries\Utils::$user=null;check($settings->update()['status']===401,'Guest settings write rejected');\App\Libraries\Utils::$user=['role_id'=>2];\App\Libraries\Utils::$allow=false;check($settings->adminIndex()['status']===403,'Album permission enforced');\App\Libraries\Utils::$allow=true;
 $settings->request->body=['pageSize'=>24,'revision'=>0];check($settings->update()['status']===200,'Save default page size');check($settings->adminIndex()['results']['pageSize']===24,'Setting persists');check($settings->update()['status']===409,'Concurrent edit rejected');
 foreach([0,101,1.5,'bad']as $value){$settings->request->body=['pageSize'=>$value,'revision'=>1];check($settings->update()['status']===422,'Invalid page size');}
 $settings->request->body=['pageSize'=>24,'revision'=>1,'promotion'=>['enabled'=>true,'message'=>'For events call our studio.','phone'=>'97059 97571']];check($settings->update()['status']===200,'Save banner');
 check($settings->index()['results']['promotion']['phone']==='+919705997571','Public phone normalization');
 $settings->request->body=['pageSize'=>24,'revision'=>2,'promotion'=>['enabled'=>false,'message'=>'Contact the studio.','phone'=>'+919705997571']];check($settings->update()['status']===200&&!$settings->index()['results']['promotion']['enabled'],'Hide banner globally');
 $settings->request->body=['pageSize'=>24,'revision'=>3,'promotion'=>['enabled'=>true,'message'=>'Call us','phone'=>'javascript:alert(1)']];check($settings->update()['status']===422,'Reject unsafe phone');
 $db->promotionReady=false;$settings->request->body=['pageSize'=>24,'revision'=>3,'promotion'=>['enabled'=>true,'message'=>'Call us','phone'=>'9705997571']];check($settings->update()['status']===503,'Missing banner migration rejects banner write');
 echo "PASS actual PHP controllers/options with fixtures: global stable sorting before pagination, admin persistence/permissions/conflicts, safe bounds, private token and download rules\n";
}
