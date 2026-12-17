<?php
namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/** Installs only the separate placement table, preserving the live image library. */
class InstallProductionHomepageImages extends BaseCommand
{
    protected $group = 'Homepage Images';
    protected $name = 'homepage-images:install-production';
    protected $description = 'Check or install only the homepage section configuration on Rashmi production.';
    protected $usage = 'homepage-images:install-production [--apply]';
    protected $options = ['--apply'=>'Apply only the reviewed homepage configuration migration.'];

    public function run(array $params)
    {
        $root = str_replace('\\','/',rtrim(ROOTPATH,'/\\'));
        if (!str_ends_with($root,'/domains/rashmiphotography.com/public_html/backend')) {
            CLI::error('Refusing to run outside the Rashmi production backend.'); return EXIT_ERROR;
        }
        $path = APPPATH.'Database/Migrations/2026_12_17_000001_CreateHomepageImageConfig.php';
        foreach ([$path,APPPATH.'Libraries/HomepageImageAssignments.php',APPPATH.'Controllers/Api/HomepageImages.php'] as $file) {
            if (!is_file($file) || filesize($file) === 0) {
                CLI::error('A required section module file is missing or empty: '.basename($file)); return EXIT_ERROR;
            }
        }
        CLI::write('Target: '.$root);
        CLI::write('Migration: 2026_12_17_000001_CreateHomepageImageConfig only');
        try {
            $db = db_connect();
            if (!$db->tableExists('hero_images')) {
                CLI::error('The existing production hero_images library is missing. Stop for manual review.'); return EXIT_ERROR;
            }
            CLI::write('Existing hero_images library detected; it will not be changed.');
            if (!CLI::getOption('apply')) {
                CLI::write($db->tableExists('homepage_image_config') ? 'Configuration table already exists; apply mode will check its migration history.' : 'Configuration table is not installed yet.');
                CLI::write('Check only. No database changes.'); return EXIT_SUCCESS;
            }
        } catch (\Throwable $error) {
            CLI::error('Could not check the configured database. No migration was started.'); return EXIT_ERROR;
        }
        $lock = fopen(WRITEPATH.'homepage-images-production-install.lock','c');
        if (!$lock || !flock($lock,LOCK_EX | LOCK_NB)) {
            if (is_resource($lock)) fclose($lock);
            CLI::error('Another production installer is running.'); return EXIT_ERROR;
        }
        try {
            $runner = service('migrations'); $runner->setNamespace('App');
            foreach ($runner->getHistory() as $history) {
                if (preg_replace('/[^0-9]/','',(string)$history->version) === '20261217000001') {
                    if (!$db->tableExists('homepage_image_config')) {
                        CLI::error('Migration is recorded but the configuration table is missing. Manual review required.'); return EXIT_ERROR;
                    }
                    CLI::write('Already installed. No changes made.'); return EXIT_SUCCESS;
                }
            }
            if ($db->tableExists('homepage_image_config')) {
                CLI::error('Configuration table exists without matching history. Manual review required; nothing changed.'); return EXIT_ERROR;
            }
            if (!$runner->force($path,'App')) {
                CLI::error('Installation did not complete. Check migration status before retrying.'); return EXIT_ERROR;
            }
            CLI::write('Section configuration installed. Existing images and other pending migrations were not changed.');
            return EXIT_SUCCESS;
        } catch (\Throwable $error) {
            CLI::error('Installation failed. Check server logs and migration status before retrying.'); return EXIT_ERROR;
        } finally { flock($lock,LOCK_UN); fclose($lock); }
    }
}
