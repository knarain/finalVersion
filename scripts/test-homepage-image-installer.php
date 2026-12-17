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
    define('ROOTPATH',in_array('--outside-staging',$argv,true)?'/production/backend/':'/fixture/public_html/staging/backend/');
    define('APPPATH',__DIR__.'/../backend/app/');
    define('WRITEPATH',sys_get_temp_dir().'/');
    define('EXIT_SUCCESS',0); define('EXIT_ERROR',1);
    class InstallerDatabaseFixture {public $exists=false;public function tableExists($table){return $this->exists;}}
    class InstallerRunnerFixture {
        public $history=[];public $calls=0;
        public function setNamespace($name){}
        public function getHistory(){return $this->history;}
        public function force($path,$namespace){
            if(basename($path)!=='2026_12_17_000001_CreateHomepageImageConfig.php'||$namespace!=='App')throw new \RuntimeException('Wrong target');
            $this->calls++;$this->history[]=(object)['version'=>'2026_12_17_000001'];$GLOBALS['database']->exists=true;return true;
        }
    }
    $database=new InstallerDatabaseFixture();$runner=new InstallerRunnerFixture();
    function db_connect(){return $GLOBALS['database'];}
    function service($name){return $GLOBALS['runner'];}
    function check($value,$label){if(!$value)throw new \RuntimeException($label);}
    require __DIR__.'/../backend/app/Commands/InstallHomepageImages.php';
    $command=new \App\Commands\InstallHomepageImages();
    if(in_array('--outside-staging',$argv,true)){
        \CodeIgniter\CLI\CLI::$apply=true;
        check($command->run([])===EXIT_ERROR && $runner->calls===0,'Production path guard');
        echo "PASS non-staging path rejected before database access\n";exit;
    }
    check($command->run([])===EXIT_SUCCESS && $runner->calls===0,'Check-only mode');
    $runner->history=[(object)['version'=>'2024_01_01_000000']];
    \CodeIgniter\CLI\CLI::$apply=true;
    check($command->run([])===EXIT_SUCCESS && $runner->calls===1,'Targeted install');
    check($command->run([])===EXIT_SUCCESS && $runner->calls===1,'Repeat must never call force again');
    $runner->history=[];$database->exists=true;
    check($command->run([])===EXIT_ERROR && $runner->calls===1,'Untracked table guard');
    $runner->history=[(object)['version'=>'2026_12_17_000001']];$database->exists=false;
    check($command->run([])===EXIT_ERROR && $runner->calls===1,'Missing table guard');
    echo "PASS mocked installer: check-only, exact file, older migrations untouched, repeat safety, inconsistent state guards\n";
}
