<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
class CreateHomepageImageConfig extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'=>['type'=>'INT','unsigned'=>true],
            'sections_json'=>['type'=>'TEXT','null'=>true],
            'revision'=>['type'=>'INT','unsigned'=>true,'default'=>0],
            'updated_at'=>['type'=>'DATETIME','null'=>true],
        ]);
        $this->forge->addKey('id',true);
        $this->forge->createTable('homepage_image_config');
        $this->db->table('homepage_image_config')->insert(['id'=>1,'sections_json'=>null,'revision'=>0]);
    }
    public function down() { $this->forge->dropTable('homepage_image_config'); }
}
