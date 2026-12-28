<?php
namespace App\Commands;
use CodeIgniter\CLI\{BaseCommand,CLI};

class ClearPlaintextPasswords extends BaseCommand
{
    protected $group='Security';protected $name='security:clear-plaintext';
    protected $description='Count legacy plaintext password fields, or clear them without printing their values.';
    protected $options=['--apply'=>'Clear only admins.watch_word after backup review.'];
    public function run(array $params)
    {
        CLI::write('Target: '.ROOTPATH);
        try {
            $db=db_connect();
            if (!$db->fieldExists('watch_word','admins')) { CLI::write('No legacy plaintext column.');return EXIT_SUCCESS; }
            $count=$db->table('admins')->where('watch_word !=','')->where('watch_word IS NOT NULL',null,false)->countAllResults();
            CLI::write('Legacy fields needing cleanup: '.$count);
            if (!CLI::getOption('apply')) { CLI::write('Check only. No changes made.');return EXIT_SUCCESS; }
            // Empty string supports legacy NOT NULL schemas without rewriting the table.
            if (!$db->table('admins')->where('watch_word IS NOT NULL',null,false)->update(['watch_word'=>''])) throw new \RuntimeException();
            CLI::write('Legacy plaintext values cleared. Password hashes were not changed. Review account password resets separately.');return EXIT_SUCCESS;
        } catch (\Throwable $e) { CLI::error('Cleanup stopped. No values were printed.');return EXIT_ERROR; }
    }
}
