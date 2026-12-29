<?php
namespace App\Database\Migrations;
class CreatePrivateBusinessDocuments extends \CodeIgniter\Database\Migration
{
    public function up() { \App\Libraries\Business\Schema::stage2($this->forge); }
    public function down() { throw new \RuntimeException('Business records require a reviewed restore plan; automatic rollback is disabled.'); }
}
