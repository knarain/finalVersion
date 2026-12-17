<?php
namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/** Installs only the separate gallery settings table, preserving the live album image table. */
class InstallAlbumGallery extends BaseCommand
{
    protected $group = 'Album Gallery';
    protected $name = 'album-gallery:install';
    protected $description = 'Check or install only the album gallery preferences on Rashmi staging or production.';
    protected $usage = 'album-gallery:install [--banner] [--apply]';
    protected $options = ['--apply'=>'Apply only the selected gallery migration.','--banner'=>'Select the banner column migration after gallery settings are installed.'];

    public function run(array $params)
    {
        $root = str_replace('\\','/',rtrim(ROOTPATH,'/\\'));
        if (!str_ends_with($root,'/domains/rashmiphotography.com/public_html/backend') && !str_ends_with($root,'/domains/rashmiphotography.com/public_html/staging/backend')) {
            CLI::error('Refusing to run outside the Rashmi staging or production backend.'); return EXIT_ERROR;
        }
        $banner=(bool)CLI::getOption('banner');
        $name=$banner?'2026_12_17_000004_AddAlbumPromotion':'2026_12_17_000003_CreateAlbumGallerySettings';
        $version=$banner?'20261217000004':'20261217000003';
        $path = APPPATH.'Database/Migrations/'.$name.'.php';
        foreach ([$path,APPPATH.'Libraries/AlbumGalleryOptions.php',APPPATH.'Controllers/Api/AlbumGallerySettings.php'] as $file) {
            if (!is_file($file) || filesize($file) === 0) {
                CLI::error('A required gallery module file is missing or empty: '.basename($file)); return EXIT_ERROR;
            }
        }
        CLI::write('Target: '.$root);
        CLI::write('Migration: '.$name.' only');
        try {
            $db = db_connect();
            if (!$db->tableExists('album_images')) {
                CLI::error('The existing album_images table is missing. Stop for manual review.'); return EXIT_ERROR;
            }
            CLI::write('Existing album_images table detected; it will not be changed.');
            if($banner&&!$db->tableExists('album_gallery_settings')){CLI::error('Install gallery settings before adding the banner column.');return EXIT_ERROR;}
            if (!CLI::getOption('apply')) {
                CLI::write($banner ? ($db->fieldExists('promotion_json','album_gallery_settings') ? 'Banner column already exists; apply mode will check its migration history.' : 'Banner column is not installed yet.') : ($db->tableExists('album_gallery_settings') ? 'Configuration table already exists; apply mode will check its migration history.' : 'Configuration table is not installed yet.'));
                CLI::write('Check only. No database changes.'); return EXIT_SUCCESS;
            }
        } catch (\Throwable $error) {
            CLI::error('Could not check the configured database. No migration was started.'); return EXIT_ERROR;
        }
        $lock = fopen(WRITEPATH.'album-gallery-install.lock','c');
        if (!$lock || !flock($lock,LOCK_EX | LOCK_NB)) {
            if (is_resource($lock)) fclose($lock);
            CLI::error('Another gallery installer is running.'); return EXIT_ERROR;
        }
        try {
            $runner = service('migrations'); $runner->setNamespace('App');
            foreach ($runner->getHistory() as $history) {
                if (preg_replace('/[^0-9]/','',(string)$history->version) === $version) {
                    if (!$db->tableExists('album_gallery_settings') || ($banner&&!$db->fieldExists('promotion_json','album_gallery_settings'))) {
                        CLI::error('Migration is recorded but the configuration table is missing. Manual review required.'); return EXIT_ERROR;
                    }
                    CLI::write('Already installed. No changes made.'); return EXIT_SUCCESS;
                }
            }
            if ($banner?$db->fieldExists('promotion_json','album_gallery_settings'):$db->tableExists('album_gallery_settings')) {
                CLI::error('Configuration table exists without matching history. Manual review required; nothing changed.'); return EXIT_ERROR;
            }
            if (!$runner->force($path,'App')) {
                CLI::error('Installation did not complete. Check migration status before retrying.'); return EXIT_ERROR;
            }
            CLI::write('Album gallery settings installed. Existing images and other pending migrations were not changed.');
            return EXIT_SUCCESS;
        } catch (\Throwable $error) {
            CLI::error('Installation failed. Check server logs and migration status before retrying.'); return EXIT_ERROR;
        } finally { flock($lock,LOCK_UN); fclose($lock); }
    }
}
