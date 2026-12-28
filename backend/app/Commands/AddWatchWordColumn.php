<?php
namespace App\Commands;
use CodeIgniter\CLI\{BaseCommand,CLI};

class AddWatchWordColumn extends BaseCommand
{
    protected $group='Security';
    protected $name='db:add-watch-word';
    protected $description='Deprecated: plaintext password storage is not supported.';
    public function run(array $params)
    {
        CLI::error('This command is disabled. Use security:clear-plaintext after reviewing the cleanup plan.');
        return EXIT_ERROR;
    }
}
