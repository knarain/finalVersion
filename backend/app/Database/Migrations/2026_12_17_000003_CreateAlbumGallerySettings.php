<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
class CreateAlbumGallerySettings extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'=>['type'=>'INT','unsigned'=>true],
            'page_size'=>['type'=>'INT','unsigned'=>true,'default'=>12],
            'revision'=>['type'=>'INT','unsigned'=>true,'default'=>0],
            'updated_at'=>['type'=>'DATETIME','null'=>true],
        ]);
        $this->forge->addKey('id',true);$this->forge->createTable('album_gallery_settings');
        $this->db->table('album_gallery_settings')->insert(['id'=>1,'page_size'=>12,'revision'=>0]);
    }
    public function down(){$this->forge->dropTable('album_gallery_settings');}
}
