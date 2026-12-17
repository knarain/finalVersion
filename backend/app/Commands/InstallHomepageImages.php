<?php
namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/** Staging-only, single-file installer. Does not run other pending migrations. */
class InstallHomepageImages extends BaseCommand
{
    protected $group = 'Homepage Images';
    protected $name = 'homepage-images:install';
    protected $description = 'Check or install only the homepage image configuration migration on staging.';
    protected $usage = 'homepage-images:install [--apply]';
    protected $options = ['--apply'=>'Apply the single migration after reviewing the check output.'];

    public function run(array $params)
    {
        $root = str_replace('\\','/',rtrim(ROOTPATH,'/\\'));
        if (!str_ends_with($root,'/public_html/staging/backend')) {
            CLI::error('Refusing to run outside public_html/staging/backend.'); return EXIT_ERROR;
        }
        $path = APPPATH.'Database/Migrations/2026_12_17_000001_CreateHomepageImageConfig.php';
        if (!is_file($path) || filesize($path) === 0) {
            CLI::error('The homepage image migration file is missing or empty.'); return EXIT_ERROR;
        }
        CLI::write('Target: '.$root);
        CLI::write('Migration: 2026_12_17_000001_CreateHomepageImageConfig only');
        if (!CLI::getOption('apply')) {
            CLI::write('Check only. No database changes. Run with --apply to install this migration.'); return EXIT_SUCCESS;
        }
        $lock = fopen(WRITEPATH.'homepage-images-install.lock','c');
        if (!$lock || !flock($lock,LOCK_EX | LOCK_NB)) {
            if (is_resource($lock)) fclose($lock);
            CLI::error('Another installer is running.'); return EXIT_ERROR;
        }
        try {
            $db = db_connect();
            $runner = service('migrations');
            $runner->setNamespace('App');
            foreach ($runner->getHistory() as $history) {
                if (preg_replace('/[^0-9]/','',(string)$history->version) === '20261217000001') {
                    if (!$db->tableExists('homepage_image_config')) {
                        CLI::error('Migration is recorded but the table is missing. Manual review required.'); return EXIT_ERROR;
                    }
                    CLI::write('Already installed. No changes made.'); return EXIT_SUCCESS;
                }
            }
            if ($db->tableExists('homepage_image_config')) {
                CLI::error('Table already exists without migration history. Manual review required; nothing changed.'); return EXIT_ERROR;
            }
            if (!$runner->force($path,'App')) {
                CLI::error('Installation did not complete. Check migration status before retrying.'); return EXIT_ERROR;
            }
            CLI::write('Homepage image configuration installed. Other pending migrations were not run.');
            return EXIT_SUCCESS;
        } catch (\Throwable $error) {
            CLI::error('Installation failed. Check server logs and migration status before retrying.'); return EXIT_ERROR;
        } finally {
            flock($lock,LOCK_UN); fclose($lock);
        }
    }
}
