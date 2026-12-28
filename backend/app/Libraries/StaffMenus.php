<?php
namespace App\Libraries;

class StaffMenus
{
    public static function forRole(int $roleId): array
    {
        $db = db_connect();
        $modules = $db->table('modules')->orderBy('order','ASC')->get()->getResultArray();
        $grants = $db->table('role_module_permissions')->where('role_id',$roleId)->get()->getResultArray();
        $owner = $roleId === StaffAccess::ownerRoleId();
        $allIds = $owner ? array_column($db->table('permissions')->get()->getResultArray(),'id') : [];
        $byModule = [];
        foreach ($grants as $grant) $byModule[$grant['module_id']][] = (int)$grant['permission_id'];
        $nodes = [];
        foreach ($modules as $m) {
            $permissions = $owner ? array_map('intval',$allIds) : ($byModule[$m['id']] ?? []);
            if (!$permissions) continue;
            $nodes[$m['id']] = ['role_id'=>(string)$roleId,'module_info'=>self::info($m,$permissions),'sub_module_info'=>[]];
        }
        foreach ($modules as $m) {
            if (empty($m['parent_id']) || !isset($nodes[$m['id']])) continue;
            $parentId = $m['parent_id'];
            if (!isset($nodes[$parentId])) foreach ($modules as $parent) if ((int)$parent['id'] === (int)$parentId) $nodes[$parentId]=['role_id'=>(string)$roleId,'module_info'=>self::info($parent,[]),'sub_module_info'=>[]];
            if (isset($nodes[$parentId])) $nodes[$parentId]['sub_module_info'][]=$nodes[$m['id']]['module_info'];
        }
        return array_values(array_filter($nodes,fn($node)=>!$node['module_info']['is_sub_module']));
    }
    private static function info(array $m,array $permissions): array
    {
        return ['id'=>(int)$m['id'],'name'=>$m['name'],'is_sub_module'=>!empty($m['parent_id']),'permissions'=>$permissions,'icon'=>$m['icon'] ?? '','url'=>$m['url'] ?? ''];
    }
}
