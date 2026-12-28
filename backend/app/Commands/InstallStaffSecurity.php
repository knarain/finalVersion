<?php
namespace App\Commands;
use CodeIgniter\CLI\{BaseCommand,CLI};
use App\Libraries\StaffBaseline;

class InstallStaffSecurity extends BaseCommand
{
    protected $group='Security';
    protected $name='security:baseline';
    protected $description='Read-only schema preflight, or install only the reviewed Phase 0 migration.';
    protected $usage='security:baseline --owner-role ID [--apply]';
    protected $options=['--owner-role'=>'Explicit existing Owner role ID; never inferred from role 1 or its name.','--apply'=>'Install only the Phase 0 migration and select the reviewed Owner role.'];
    public function run(array $params)
    {
        $owner=filter_var(CLI::getOption('owner-role'),FILTER_VALIDATE_INT);
        if (!$owner || $owner<1) { CLI::error('Specify the reviewed --owner-role ID.'); return EXIT_ERROR; }
        CLI::write('Owner role candidate: '.$owner.' (check-only does not assign authority)');
        foreach (config('StaffSecurity')->ownerOnlyModules as $capability) CLI::write('Owner-only capability: '.$capability.' (no borrowed module grants)');
        CLI::write('Target: '.ROOTPATH);CLI::write('Database group: '.config('Database')->defaultGroup);CLI::write('Migration: '.StaffBaseline::MIGRATION.' only');
        try {
            $db=db_connect();$errors=StaffBaseline::inspect($db,$owner);
            foreach ($errors as $error) CLI::error($error);
            if ($errors) { CLI::error('Reconcile the schema first. No changes made.');return EXIT_ERROR; }
            $existing=array_filter(StaffBaseline::TABLES,fn($t)=>$db->tableExists($t));
            if ($existing && count($existing)!==count(StaffBaseline::TABLES)) { CLI::error('Partial security schema detected. Review before retrying.');return EXIT_ERROR; }
            if (!CLI::getOption('apply')) { CLI::write('Preflight passed. Check only; no changes made.'); return EXIT_SUCCESS; }
            // Refuse concurrent installers. This is separate from runtime database locking.
            $lock=fopen(WRITEPATH.'staff-security-install.lock','c');
            if (!$lock || !flock($lock,LOCK_EX|LOCK_NB)) { CLI::error('Another installer is running.');return EXIT_ERROR; }
            try {
                $runner=service('migrations');$runner->setNamespace('App');$recorded=false;
                foreach ($runner->getHistory(config('Database')->defaultGroup) as $history) if (preg_replace('/[^0-9]/','',(string)$history->version)==='20261228000005') $recorded=true;
                if ($existing) {
                    if (!$recorded) throw new \RuntimeException('Tables exist without the matching migration history.');
                    $state=$db->table('staff_security_state')->where('id',1)->get()->getRowArray();
                    if ((int)($state['owner_role_id']??0)!==$owner) throw new \RuntimeException('Owner role does not match. It cannot be reassigned by rerunning the installer.');
                    CLI::write('Already installed. No changes made.');return EXIT_SUCCESS;
                }
                if ($recorded) throw new \RuntimeException('Recorded migration has missing tables.');
                if (!$runner->force(APPPATH.'Database/Migrations/'.StaffBaseline::MIGRATION.'.php','App')) throw new \RuntimeException('Targeted migration did not complete.');
                if (!$db->table('staff_security_state')->where('id',1)->update(['owner_role_id'=>$owner])) throw new \RuntimeException('Owner selection failed.');
                CLI::write('Phase 0 baseline installed. Existing staff, album and catalogue data were not changed.');
                return EXIT_SUCCESS;
            } finally { flock($lock,LOCK_UN);fclose($lock); }
        } catch (\Throwable $e) { CLI::error('Baseline operation stopped. Review schema and migration history before retrying.');return EXIT_ERROR; }
    }
}
