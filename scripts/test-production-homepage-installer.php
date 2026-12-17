<?php
namespace CodeIgniter\CLI {
    class BaseCommand {}
    class CLI {
        public static $apply=false;
        public static function getOption($name){return self::$apply;}
        public static function write($text){}
        public static function error($text){}
    }
}
namespace {
    define('ROOTPATH',in_array('--staging',$argv,true)?'/fixture/domains/rashmiphotography.com/public_html/staging/backend/':'/fixture/domains/rashmiphotography.com/public_html/backend/');
    define('APPPATH',__DIR__.'/../backend/app/');define('WRITEPATH',sys_get_temp_dir().'/');
    define('EXIT_SUCCESS',0);define('EXIT_ERROR',1);
    class ProductionDatabaseFixture {
        public $tables=['hero_images'=>true,'homepage_image_config'=>false];
        public function tableExists($name){return $this->tables[$name]??false;}
    }
    class ProductionRunnerFixture {
        public $history=[];public $calls=0;
        public function setNamespace($name){}
        public function getHistory(){return $this->history;}
        public function force($path,$namespace){
            if(basename($path)!=='2026_12_17_000001_CreateHomepageImageConfig.php'||$namespace!=='App')throw new \RuntimeException('Wrong migration');
            $this->calls++;$this->history[]=(object)['version'=>'2026_12_17_000001'];$GLOBALS['db']->tables['homepage_image_config']=true;return true;
        }
    }
    $db=new ProductionDatabaseFixture();$runner=new ProductionRunnerFixture();
    function db_connect(){return $GLOBALS['db'];}function service($name){return $GLOBALS['runner'];}
    function check($ok,$label){if(!$ok)throw new \RuntimeException($label);}
    require __DIR__.'/../backend/app/Commands/InstallProductionHomepageImages.php';
    $command=new \App\Commands\InstallProductionHomepageImages();
    if(in_array('--staging',$argv,true)){
        \CodeIgniter\CLI\CLI::$apply=true;check($command->run([])===1&&$runner->calls===0,'Staging must be rejected');echo "PASS staging rejected\n";exit;
    }
    check($command->run([])===0&&$runner->calls===0,'Check only');
    \CodeIgniter\CLI\CLI::$apply=true;
    $db->tables['hero_images']=false;check($command->run([])===1&&$runner->calls===0,'Missing existing library');$db->tables['hero_images']=true;
    check($command->run([])===0&&$runner->calls===1,'Single targeted migration');
    check($command->run([])===0&&$runner->calls===1,'Never force a recorded migration again');
    check($db->tables['hero_images']===true,'Original table preserved');
    $runner->history=[];check($command->run([])===1&&$runner->calls===1,'Untracked configuration table');
    $runner->history=[(object)['version'=>'2026_12_17_000001']];$db->tables['homepage_image_config']=false;
    check($command->run([])===1&&$runner->calls===1,'Missing recorded table');
    echo "PASS mocked production installer: check-only, original library required/preserved, exact migration, repeat safety, inconsistent-state guards\n";
}
