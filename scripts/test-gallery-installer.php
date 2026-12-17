<?php
namespace CodeIgniter\CLI {
    class BaseCommand {}
    class CLI {
        public static $apply=false,$banner=false;
        public static function getOption($name){return $name==='banner'?self::$banner:self::$apply;}
        public static function write($text){}
        public static function error($text){}
    }
}
namespace {
    define('ROOTPATH',in_array('--outside',$argv,true)?'/fixture/other/backend/':(in_array('--staging',$argv,true)?'/fixture/domains/rashmiphotography.com/public_html/staging/backend/':'/fixture/domains/rashmiphotography.com/public_html/backend/'));
    define('APPPATH',__DIR__.'/../backend/app/');define('WRITEPATH',sys_get_temp_dir().'/');
    define('EXIT_SUCCESS',0);define('EXIT_ERROR',1);
    class ProductionDatabaseFixture {
        public $tables=['album_images'=>true,'album_gallery_settings'=>false];public $promotionReady=false;
        public function tableExists($name){return $this->tables[$name]??false;}public function fieldExists($field,$table){return $this->promotionReady;}
    }
    class ProductionRunnerFixture {
        public $history=[];public $calls=0;
        public function setNamespace($name){}
        public function getHistory(){return $this->history;}
        public function force($path,$namespace){
            if(!in_array(basename($path),['2026_12_17_000003_CreateAlbumGallerySettings.php','2026_12_17_000004_AddAlbumPromotion.php'],true)||$namespace!=='App')throw new \RuntimeException('Wrong migration');
            $this->calls++;$banner=str_contains($path,'000004');$this->history[]=(object)['version'=>$banner?'2026_12_17_000004':'2026_12_17_000003'];if($banner)$GLOBALS['db']->promotionReady=true;else $GLOBALS['db']->tables['album_gallery_settings']=true;return true;
        }
    }
    $db=new ProductionDatabaseFixture();$runner=new ProductionRunnerFixture();
    function db_connect(){return $GLOBALS['db'];}function service($name){return $GLOBALS['runner'];}
    function check($ok,$label){if(!$ok)throw new \RuntimeException($label);}
    require __DIR__.'/../backend/app/Commands/InstallAlbumGallery.php';
    $command=new \App\Commands\InstallAlbumGallery();
    if(in_array('--staging',$argv,true)){
        check($command->run([])===0&&$runner->calls===0,'Staging dry-run allowed');
        echo "PASS staging gallery check permitted without writes\n";exit;
    }
    if(in_array('--outside',$argv,true)){
        \CodeIgniter\CLI\CLI::$apply=true;check($command->run([])===1&&$runner->calls===0,'Other server root rejected');echo "PASS other server root rejected\n";exit;
    }
    check($command->run([])===0&&$runner->calls===0,'Check only');
    \CodeIgniter\CLI\CLI::$apply=true;
    $db->tables['album_images']=false;check($command->run([])===1&&$runner->calls===0,'Missing existing library');$db->tables['album_images']=true;
    check($command->run([])===0&&$runner->calls===1,'Single targeted migration');
    check($command->run([])===0&&$runner->calls===1,'Never force a recorded migration again');
    check($db->tables['album_images']===true,'Original table preserved');
    $runner->history=[];check($command->run([])===1&&$runner->calls===1,'Untracked configuration table');
    $runner->history=[(object)['version'=>'2026_12_17_000003']];$db->tables['album_gallery_settings']=false;
    check($command->run([])===1&&$runner->calls===1,'Missing recorded table');
    \CodeIgniter\CLI\CLI::$banner=true;$db->tables['album_gallery_settings']=true;$runner->history=[];
    check($command->run([])===0&&$runner->calls===2&&$db->promotionReady,'Banner migration only');
    check($command->run([])===0&&$runner->calls===2,'Banner repeat safety');
    echo "PASS mocked gallery installer: check-only, original library required/preserved, exact migration, repeat safety, inconsistent-state guards\n";
}
