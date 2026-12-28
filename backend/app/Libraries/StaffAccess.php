<?php
namespace App\Libraries;

class StaffAccess
{
    public static function staffFields(array $row): array
    {
        return array_intersect_key($row, array_flip(['id','username','email','role_id','role_name','role_description','is_active','two_factor_enabled','created_at','updated_at']));
    }
    public static function ownerRoleId(): ?int
    {
        $row = db_connect()->table('staff_security_state')->where('id', 1)->get()->getRowArray();
        return !empty($row['owner_role_id']) ? (int)$row['owner_role_id'] : null;
    }
    public static function isOwner(array $user): bool
    {
        return self::ownerRoleId() !== null && (int)($user['role_id'] ?? 0) === self::ownerRoleId();
    }
    public static function allowed(int $roleId, string $module, string $action): bool
    {
        $slug = config('StaffSecurity')->moduleSlugs[$module] ?? null;
        return $slug !== null && self::allowedSlug($roleId, $slug, $action);
    }
    public static function allowedSlug(int $roleId, string $slug, string $action): bool
    {
        $db = db_connect();
        if (!$db->table('roles')->where('id', $roleId)->where('is_active', 1)->countAllResults()) return false;
        if ($roleId === self::ownerRoleId()) return true;
        $config = config('StaffSecurity');
        foreach ($config->ownerOnlyModules as $module) {
            if ($slug === ($config->moduleSlugs[$module] ?? null)) return false;
        }
        if ($slug === '') return false;
        if ($db->table('modules')->where('slug', $slug)->countAllResults() !== 1) return false;
        return $db->table('role_module_permissions rmp')->join('modules m','m.id = rmp.module_id')
            ->join('permissions p','p.id = rmp.permission_id')->where('rmp.role_id',$roleId)
            ->where('m.slug',$slug)->where('p.slug',strtolower($action))->countAllResults() > 0;
    }
    public static function authorize(?string $module = null, string $action = 'READ', bool $ownerOnly = false)
    {
        $user = Utils::getAuthenticatedUser();
        if ($user instanceof \CodeIgniter\HTTP\ResponseInterface) return $user;
        if (!is_array($user) || ($user['auth_type'] ?? '') !== 'admin') return Utils::formatApiResponse(null,'Staff sign-in required.',401);
        try {
            if (($ownerOnly && !self::isOwner($user)) || ($module !== null && !self::allowed((int)$user['role_id'],$module,$action))) return Utils::formatApiResponse(null,'You do not have permission.',403);
        } catch (\Throwable $e) { return Utils::formatApiResponse(null,'Staff security baseline is unavailable.',503); }
        return $user;
    }
    public static function deny(?string $module = null, string $action = 'READ', bool $ownerOnly = false)
    {
        $auth = self::authorize($module,$action,$ownerOnly);
        return $auth instanceof \CodeIgniter\HTTP\ResponseInterface ? $auth : null;
    }
}
