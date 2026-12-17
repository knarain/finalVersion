<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;
class AddAlbumPromotion extends Migration
{
    public function up(){$this->forge->addColumn('album_gallery_settings',['promotion_json'=>['type'=>'TEXT','null'=>true]]);}
    public function down(){$this->forge->dropColumn('album_gallery_settings','promotion_json');}
}
