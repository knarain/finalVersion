<?php
namespace CodeIgniter\CLI {
    class BaseCommand {}
    class CLI {
        public static $apply=false; public static $library=false;
        public static function getOption($name){return $name==='hero-library'?self::$library:self::$apply;}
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
            if(!in_array(basename($path),['2026_12_17_000001_CreateHomepageImageConfig.php','2026_12_17_000002_CreateHeroImagesTable.php'],true)||$namespace!=='App')throw new \RuntimeException('Wrong target');
            $this->calls++;$this->history[]=(object)['version'=>str_contains($path,'000002')?'2026_12_17_000002':'2026_12_17_000001'];$GLOBALS['database']->exists=true;return true;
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
    \CodeIgniter\CLI\CLI::$library=true;$database->exists=false;$runner->history=[];
    check($command->run([])===EXIT_SUCCESS && $runner->calls===2,'Targeted hero library install');
    check($command->run([])===EXIT_SUCCESS && $runner->calls===2,'Hero library repeat guard');
    echo "PASS mocked installer: check-only, exact file, older migrations untouched, repeat safety, inconsistent state guards\n";
}
