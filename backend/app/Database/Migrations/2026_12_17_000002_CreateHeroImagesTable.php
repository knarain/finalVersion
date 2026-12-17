<?php
namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use CodeIgniter\Database\RawSql;

/** Empty image library compatible with the inspected live column metadata/model. */
class CreateHeroImagesTable extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'=>['type'=>'INT','constraint'=>11,'auto_increment'=>true],
            'image_url'=>['type'=>'VARCHAR','constraint'=>500],
            'display_order'=>['type'=>'INT','constraint'=>11,'default'=>0],
            'is_active'=>['type'=>'TINYINT','constraint'=>1,'default'=>1],
            'created_at'=>['type'=>'TIMESTAMP','default'=>new RawSql('CURRENT_TIMESTAMP')],
            'updated_at'=>['type'=>'TIMESTAMP','default'=>new RawSql('CURRENT_TIMESTAMP')],
        ]);
        $this->forge->addKey('id',true);
        $this->forge->createTable('hero_images');
        // No production image rows, storage files, credentials or other tables are copied.
    }
    public function down() { $this->forge->dropTable('hero_images'); }
}
