<?php
namespace App\Database\Migrations;
use CodeIgniter\Database\Migration;

class CreateStaffSecurityBaseline extends Migration
{
    public function up()
    {
        // Additive only: never rewrite existing staff, roles, permissions or albums.
        $this->forge->addField([
            'id'=>['type'=>'INT','unsigned'=>true],
            'owner_role_id'=>['type'=>'INT','null'=>true],
            'lock_version'=>['type'=>'INT','default'=>0],
        ]);
        $this->forge->addKey('id',true);$this->forge->createTable('staff_security_state',false,$this->db->DBDriver==='MySQLi'?['ENGINE'=>'InnoDB']:[]);
        $this->db->table('staff_security_state')->insert(['id'=>1,'owner_role_id'=>null,'lock_version'=>0]);
        $this->forge->addField([
            'token_hash'=>['type'=>'VARCHAR','constraint'=>64], 'admin_id'=>['type'=>'INT'],
            'password_stamp'=>['type'=>'VARCHAR','constraint'=>64], 'created_at'=>['type'=>'DATETIME'],
            'expires_at'=>['type'=>'DATETIME'], 'revoked_at'=>['type'=>'DATETIME','null'=>true],
        ]);
        $this->forge->addKey('token_hash',true);$this->forge->addKey('admin_id');$this->forge->addKey('expires_at');$this->forge->createTable('staff_sessions',false,$this->db->DBDriver==='MySQLi'?['ENGINE'=>'InnoDB']:[]);
        $this->forge->addField([
            'challenge_hash'=>['type'=>'VARCHAR','constraint'=>64], 'admin_id'=>['type'=>'INT'],
            'code_hash'=>['type'=>'VARCHAR','constraint'=>64], 'password_stamp'=>['type'=>'VARCHAR','constraint'=>64],
            'ip_hash'=>['type'=>'VARCHAR','constraint'=>64], 'attempts'=>['type'=>'INT','default'=>0],
            'expires_at'=>['type'=>'DATETIME'], 'used_at'=>['type'=>'DATETIME','null'=>true],
        ]);
        $this->forge->addKey('challenge_hash',true);$this->forge->addKey('admin_id');$this->forge->createTable('staff_login_challenges',false,$this->db->DBDriver==='MySQLi'?['ENGINE'=>'InnoDB']:[]);
        $this->forge->addField([
            'id'=>['type'=>'INT','unsigned'=>true,'auto_increment'=>true], 'actor_id'=>['type'=>'INT'],
            'action'=>['type'=>'VARCHAR','constraint'=>100], 'target_type'=>['type'=>'VARCHAR','constraint'=>40],
            'target_id'=>['type'=>'INT'], 'details_json'=>['type'=>'TEXT'], 'created_at'=>['type'=>'DATETIME'],
        ]);
        $this->forge->addKey('id',true);$this->forge->addKey('actor_id');$this->forge->createTable('staff_security_events',false,$this->db->DBDriver==='MySQLi'?['ENGINE'=>'InnoDB']:[]);
    }
    public function down()
    {
        // Security history must not disappear during an automatic rollback.
        throw new \RuntimeException('Staff security baseline rollback requires a reviewed backup/restore plan.');
    }
}
