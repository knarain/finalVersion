<?php
namespace App\Commands;
use CodeIgniter\CLI\{BaseCommand,CLI};
use App\Libraries\{StaffAccess,StaffBaseline};
final class InstallPrivateBusiness extends BaseCommand
{
    protected $group='Business';protected $name='business:install';
    protected $description='Check or install exactly one reviewed private business migration. No legacy migrations or grants.';
    protected $options=['--stage'=>'clients, documents or payments','--apply'=>'Apply only the selected migration'];
    public function run(array $params)
    {
        $stages=[
            'clients'=>['2026_12_28_000006_CreatePrivateClientsEvents',['biz_state','biz_clients','biz_events','biz_sessions','biz_album_links','biz_operations','biz_audit'],null],
            'documents'=>['2026_12_28_000007_CreatePrivateBusinessDocuments',['biz_settings','biz_logos','biz_sequences','biz_documents','biz_document_history'],'biz_clients'],
            'payments'=>['2026_12_28_000008_CreatePrivatePaymentsReceipts',['biz_payments','biz_allocations'],'biz_documents'],
        ];$stage=CLI::getOption('stage');if(!isset($stages[$stage])){CLI::error('Specify --stage clients, documents or payments.');return EXIT_ERROR;}
        [$migration,$tables,$prior]=$stages[$stage];CLI::write('Target: '.ROOTPATH);CLI::write('Database group: '.config('Database')->defaultGroup);CLI::write('Migration: '.$migration.' only');
        try {
            $db=db_connect();$owner=StaffAccess::ownerRoleId();if(!$owner)throw new \RuntimeException('Phase 0 must be installed first.');
            $errors=StaffBaseline::inspect($db,$owner);if($errors)throw new \RuntimeException(implode(' ', $errors));
            if($db->DBDriver==='MySQLi'){$albumStatus=$db->query('SHOW TABLE STATUS WHERE Name = ?', ['albums'])->getRowArray();if(strtolower($albumStatus['Engine']??'')!=='innodb')throw new \RuntimeException('The linked albums table must use InnoDB; do not convert it automatically.');}
            if($prior&&!$db->tableExists($prior))throw new \RuntimeException('Install the preceding business stage first.');
            $present=array_filter($tables,fn($t)=>$db->tableExists($t));
            if($present&&count($present)!==count($tables))throw new \RuntimeException('Partial stage detected. Restore/reconcile before retrying.');
            if(!is_file(APPPATH.'Database/Migrations/'.$migration.'.php'))throw new \RuntimeException('Selected migration file is missing.');
            if(!CLI::getOption('apply')){CLI::write('Preflight passed. Check only; no changes made.');return EXIT_SUCCESS;}
            $lock=fopen(WRITEPATH.'private-business-install.lock','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))throw new \RuntimeException('Another installer is running.');
            try {
                $runner=\Config\Services::migrations(null,$db,false);$runner->setNamespace('App');$recorded=false;
                $version=preg_replace('/[^0-9]/','',substr($migration,0,17));
                foreach($runner->getHistory(config('Database')->defaultGroup) as$row)if(preg_replace('/[^0-9]/','',(string)$row->version)===$version)$recorded=true;
                if($present){if(!$recorded)throw new \RuntimeException('Tables exist without matching migration history.');CLI::write('Already installed. No changes made.');return EXIT_SUCCESS;}
                if($recorded)throw new \RuntimeException('Recorded stage has missing tables.');
                if(!$runner->force(APPPATH.'Database/Migrations/'.$migration.'.php','App'))throw new \RuntimeException('Selected migration did not complete.');
                CLI::write('Selected private business stage installed. Existing staff, grants, galleries and legacy migrations were not changed.');return EXIT_SUCCESS;
            }finally{flock($lock,LOCK_UN);fclose($lock);}
        }catch(\Throwable $e){CLI::error('Stopped: '.$e->getMessage());return EXIT_ERROR;}
    }
}
