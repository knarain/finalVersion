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
    protected $usage = 'homepage-images:install [--hero-library] [--apply]';
    protected $options = ['--apply'=>'Apply the selected single migration.', '--hero-library'=>'Select the missing original hero image library table instead of section configuration.'];

    public function run(array $params)
    {
        $root = str_replace('\\','/',rtrim(ROOTPATH,'/\\'));
        if (!str_ends_with($root,'/public_html/staging/backend')) {
            CLI::error('Refusing to run outside public_html/staging/backend.'); return EXIT_ERROR;
        }
        $library = (bool) CLI::getOption('hero-library');
        $name = $library ? '2026_12_17_000002_CreateHeroImagesTable' : '2026_12_17_000001_CreateHomepageImageConfig';
        $version = $library ? '20261217000002' : '20261217000001';
        $table = $library ? 'hero_images' : 'homepage_image_config';
        $path = APPPATH.'Database/Migrations/'.$name.'.php';
        if ($library) {
            foreach (['Controllers/Api/HeroImages.php','Models/HeroImageModel.php'] as $file) {
                if (!is_file(APPPATH.$file) || filesize(APPPATH.$file) === 0) {
                    CLI::error('Upload the original non-empty '.$file.' first.'); return EXIT_ERROR;
                }
            }
        }
        if (!is_file($path) || filesize($path) === 0) {
            CLI::error('The homepage image migration file is missing or empty.'); return EXIT_ERROR;
        }
        CLI::write('Target: '.$root);
        CLI::write('Migration: '.$name.' only');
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
                if (preg_replace('/[^0-9]/','',(string)$history->version) === $version) {
                    if (!$db->tableExists($table)) {
                        CLI::error('Migration is recorded but the table is missing. Manual review required.'); return EXIT_ERROR;
                    }
                    CLI::write('Already installed. No changes made.'); return EXIT_SUCCESS;
                }
            }
            if ($db->tableExists($table)) {
                CLI::error('Table already exists without migration history. Manual review required; nothing changed.'); return EXIT_ERROR;
            }
            if (!$runner->force($path,'App')) {
                CLI::error('Installation did not complete. Check migration status before retrying.'); return EXIT_ERROR;
            }
            CLI::write($table.' installed. Other pending migrations were not run.');
            return EXIT_SUCCESS;
        } catch (\Throwable $error) {
            CLI::error('Installation failed. Check server logs and migration status before retrying.'); return EXIT_ERROR;
        } finally {
            flock($lock,LOCK_UN); fclose($lock);
        }
    }
}
