<?php
namespace App\Commands;
use CodeIgniter\CLI\{BaseCommand,CLI};

class RevokeStaffSessions extends BaseCommand
{
    protected $group='Security';protected $name='security:revoke-staff';
    protected $description='Count or revoke all staff sessions; album guest tokens are never touched.';
    protected $options=['--apply'=>'Revoke all staff sessions and pending staff login challenges.'];
    public function run(array $params)
    {
        CLI::write('Target: '.ROOTPATH);
        try {
            $db=db_connect();CLI::write('Unrevoked staff sessions: '.$db->table('staff_sessions')->where('revoked_at',null)->countAllResults());
            if (!CLI::getOption('apply')) { CLI::write('Check only. No changes made.');return EXIT_SUCCESS; }
            $db->transBegin();
            $db->table('staff_sessions')->where('revoked_at',null)->update(['revoked_at'=>gmdate('Y-m-d H:i:s')]);
            $db->table('staff_login_challenges')->emptyTable();
            if (!$db->transStatus() || !$db->transCommit()) throw new \RuntimeException();
            CLI::write('Staff sessions revoked. Album guest tokens unchanged.');return EXIT_SUCCESS;
        } catch (\Throwable $e) { if (isset($db)) $db->transRollback();CLI::error('Revocation stopped. Check local/server logs.');return EXIT_ERROR; }
    }
}
