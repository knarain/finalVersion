<?php
namespace App\Controllers\Api;
use App\Controllers\BaseController;
use App\Libraries\{Utils,StaffAccess,StaffChanges,StaffMenus};
use CodeIgniter\HTTP\ResponseInterface;

class PermissionController extends BaseController
{
    public function getMenuStructure($roleId)
    {
        $auth=StaffAccess::authorize(); if ($auth instanceof ResponseInterface) return $auth;
        if ((int)$roleId !== (int)$auth['role_id'] && !StaffAccess::isOwner($auth)) return Utils::formatApiResponse(null,'Only your own menu is available.',403);
        return Utils::formatApiResponse(StaffMenus::forRole((int)$roleId),'Menu structure fetched successfully');
    }
    public function index()
    {
        if ($denied=StaffAccess::deny(null,'READ',true)) return $denied;
        $db=db_connect();$map=[];
        foreach ($db->table('role_module_permissions')->get()->getResultArray() as $r) $map[$r['role_id']][$r['module_id']][]=(int)$r['permission_id'];
        $modules=$db->table('modules')->get()->getResultArray();$tree=[];
        foreach ($modules as $m) if (empty($m['parent_id'])) { $m['sub_modules']=array_values(array_filter($modules,fn($c)=>(int)($c['parent_id']??0)===(int)$m['id']));$tree[]=$m; }
        return Utils::formatApiResponse(['roles'=>$db->table('roles')->get()->getResultArray(),'modules'=>$tree,'permissions'=>$db->table('permissions')->get()->getResultArray(),'assigned'=>$map],'Permissions fetched successfully');
    }
    public function getRolePermissions($roleId)
    {
        if ($denied=StaffAccess::deny(null,'READ',true)) return $denied;
        $db=db_connect();$role=$db->table('roles')->where('id',(int)$roleId)->get()->getRowArray();
        if (!$role) return Utils::formatApiResponse(null,'Role not found.',404);
        $modules=$db->table('modules')->get()->getResultArray();$grants=$db->table('role_module_permissions')->where('role_id',(int)$roleId)->get()->getResultArray();
        foreach ($modules as &$module) $module['permissions']=array_map('intval',array_column(array_filter($grants,fn($g)=>(int)$g['module_id']===(int)$module['id']),'permission_id'));
        unset($module);
        return Utils::formatApiResponse(['role'=>$role,'modules'=>$modules],'Role permissions fetched');
    }
    public function checkPermission()
    {
        $auth=StaffAccess::authorize(); if ($auth instanceof ResponseInterface) return $auth;
        $body=$this->request->getJSON(true) ?? [];
        if ((int)($body['role_id']??0)!==(int)$auth['role_id'] && !StaffAccess::isOwner($auth)) return Utils::formatApiResponse(null,'Only your own permissions may be checked.',403);
        $db=db_connect();$module=$db->table('modules')->where('id',(int)($body['module_id']??0))->get()->getRowArray();
        $permission=$db->table('permissions')->where('id',(int)($body['permission_id']??0))->get()->getRowArray();
        $allowed=$module && $permission && StaffAccess::allowedSlug((int)$body['role_id'],$module['slug'],strtoupper($permission['slug']));
        return Utils::formatApiResponse(['has_permission'=>(bool)$allowed],'Permission check completed');
    }
    public function assign() { return $this->write(false); }
    public function assignBulk() { return $this->write(true); }
    private function write(bool $bulk)
    {
        if ($denied=StaffAccess::deny(null,'READ',true)) return $denied;
        try {
            $body=$this->request->getJSON(true) ?? [];
            StaffChanges::run(function($db,$actor,$ownerRole) use ($body,$bulk){
                $roleId=(int)($body['role_id']??0);
                if (!$db->table('roles')->where('id',$roleId)->countAllResults()) throw new \RuntimeException('Role not found.',404);
                if ($roleId===$ownerRole) throw new \RuntimeException('Owner authority is defined by the reviewed baseline, not editable grants.',409);
                $assignments=$bulk?($body['assignments']??null):[$body];
                if (!is_array($assignments) || count($assignments)>100) throw new \RuntimeException('Invalid assignments.',422);
                $seen=[];$validated=[];
                // Validate the whole request before deleting any grants.
                foreach ($assignments as $assignment) {
                    if (!is_array($assignment)) throw new \RuntimeException('Invalid assignment.',422);
                    $moduleId=filter_var($assignment['module_id']??null,FILTER_VALIDATE_INT);
                    $ids=$assignment['permission_ids']??[];
                    if (!$moduleId || isset($seen[$moduleId]) || !$db->table('modules')->where('id',$moduleId)->countAllResults() || !is_array($ids) || count($ids)>50) throw new \RuntimeException('Invalid or duplicate module assignment.',422);
                    foreach ($ids as $permissionId) if (!is_int($permissionId) || !$db->table('permissions')->where('id',$permissionId)->countAllResults()) throw new \RuntimeException('Unknown permission.',422);
                    $seen[$moduleId]=true;$validated[$moduleId]=array_values(array_unique($ids));
                }
                foreach ($validated as $moduleId=>$ids) {
                    $before=$db->table('role_module_permissions')->where('role_id',$roleId)->where('module_id',$moduleId)->get()->getResultArray();
                    $db->table('role_module_permissions')->where('role_id',$roleId)->where('module_id',$moduleId)->delete();
                    foreach ($ids as $permissionId) if (!$db->table('role_module_permissions')->insert(['role_id'=>$roleId,'module_id'=>$moduleId,'permission_id'=>$permissionId])) throw new \RuntimeException('Grant update failed.',503);
                    StaffChanges::audit($db,$actor,'permissions.assigned','role',$roleId,['module_id'=>$moduleId,'before'=>array_column($before,'permission_id'),'after'=>$ids]);
                }
            });
            return Utils::formatApiResponse(null,'Permissions assigned successfully');
        } catch (\Throwable $e) { return StaffChanges::error($e); }
    }
    public function removePermission($roleId,$moduleId,$permissionId)
    {
        if ($denied=StaffAccess::deny(null,'READ',true)) return $denied;
        try {
            StaffChanges::run(function($db,$actor,$ownerRole) use ($roleId,$moduleId,$permissionId){
                if ((int)$roleId===$ownerRole) throw new \RuntimeException('Owner authority is protected.',409);
                if (!$db->table('role_module_permissions')->where(['role_id'=>(int)$roleId,'module_id'=>(int)$moduleId,'permission_id'=>(int)$permissionId])->delete()) throw new \RuntimeException('Grant removal failed.',503);
                StaffChanges::audit($db,$actor,'permissions.removed','role',(int)$roleId,['module_id'=>(int)$moduleId,'permission_id'=>(int)$permissionId]);
            });
            return Utils::formatApiResponse(null,'Permission removed successfully');
        } catch (\Throwable $e) { return StaffChanges::error($e); }
    }
}
