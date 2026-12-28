<?php
namespace App\Libraries;

class StaffBaseline
{
    public const MIGRATION='2026_12_28_000005_CreateStaffSecurityBaseline';
    public const TABLES=['staff_security_state','staff_sessions','staff_login_challenges','staff_security_events'];
    public static function inspect($db,int $ownerRole): array
    {
        $db->resetDataCache();
        $required=[
            'admins'=>['id','username','email','password_hash','role_id','is_active','two_factor_enabled','created_at','updated_at'],
            'roles'=>['id','name','description','is_active'],
            'modules'=>['id','name','slug','parent_id','is_sub_module','icon','url','order'],
            'permissions'=>['id','name','slug'],
            'role_module_permissions'=>['id','role_id','module_id','permission_id'],
            'albums'=>['id','client_names','event_date','category_id','is_locked','is_active','album_code'],
            'album_images'=>['id','album_id','filename','file_url','caption'],
            'album_access'=>['id','album_id','email','password_hash','is_active'],
            'album_auth_tokens'=>['id','album_id','token','expires_at'],
            'captchas'=>['id','captcha_id','text','ip_address','created_at','expires_at'],
            'login_attempts'=>['id','ip_address','attempts','locked_until','created_at','updated_at'],
            'packages'=>['id','category','name','price','features','is_active'],
            'tasks'=>['id','date','task','status','status_updated_by'],
            'enquiries'=>['id','name','email','phone','eventType','eventDate','message'],
        ];
        $errors=[];
        foreach ($required as $table=>$fields) {
            if (!$db->tableExists($table)) { $errors[]='Missing table: '.$table;continue; }
            foreach ($fields as $field) if (!$db->fieldExists($field,$table)) $errors[]='Missing column: '.$table.'.'.$field;
        }
        if ($errors) return $errors;
        if (!$db->table('roles')->where('id',$ownerRole)->where('is_active',1)->countAllResults() || !$db->table('admins')->where('role_id',$ownerRole)->where('is_active',1)->countAllResults()) $errors[]='Selected Owner role must be active and assigned to active staff.';
        foreach (['create','read','update','delete'] as $slug) if ($db->table('permissions')->where('slug',$slug)->countAllResults()!==1) $errors[]='Permission slug must exist exactly once: '.$slug;
        foreach (config('StaffSecurity')->moduleSlugs as $capability => $slug) {
            // An Owner-only capability requires no fabricated module row or grants.
            if (in_array($capability, config('StaffSecurity')->ownerOnlyModules, true)) continue;
            if ($db->table('modules')->where('slug', $slug)->countAllResults() !== 1) {
                $errors[] = 'Module slug must exist exactly once for '.$capability.': '.$slug;
            }
        }
        // Verify engines before relying on the singleton-row transaction lock.
        if ($db->DBDriver==='MySQLi') {
            foreach (array_merge(['admins','roles','modules','permissions','role_module_permissions'],array_filter(self::TABLES,fn($t)=>$db->tableExists($t))) as $table) {
                $row=$db->query('SHOW TABLE STATUS WHERE Name = ?',[$table])->getRowArray();
                if (strtolower($row['Engine']??'')!=='innodb') $errors[]='InnoDB is required for: '.$table;
            }
        }
        return $errors;
    }
}
