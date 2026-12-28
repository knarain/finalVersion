<?php
namespace App\Controllers\Api;
use App\Controllers\BaseController;
use App\Libraries\{Utils,StaffAccess,StaffChanges,StaffSessions};

class RoleController extends BaseController
{
    public function index()
    {
        if ($denied=StaffAccess::deny('Roles')) return $denied;
        return Utils::formatApiResponse(db_connect()->table('roles')->get()->getResultArray(),'Roles fetched successfully');
    }
    public function show($id)
    {
        if ($denied=StaffAccess::deny('Roles')) return $denied;
        $row=db_connect()->table('roles')->where('id',(int)$id)->get()->getRowArray();
        return $row ? Utils::formatApiResponse($row,'Role fetched successfully') : Utils::formatApiResponse(null,'Role not found.',404);
    }
    public function getActiveRoles()
    {
        if ($denied=StaffAccess::deny('Roles')) return $denied;
        return Utils::formatApiResponse(db_connect()->table('roles')->where('is_active',1)->get()->getResultArray(),'Active roles fetched successfully');
    }
    public function create() { return $this->mutate('create'); }
    public function update($id) { return $this->mutate('update',(int)$id); }
    public function toggleStatus($id) { return $this->mutate('status',(int)$id); }
    public function delete($id) { return $this->mutate('delete',(int)$id); }
    private function mutate(string $operation,int $id=0)
    {
        if ($denied=StaffAccess::deny(null,'READ',true)) return $denied;
        try {
            $body=$this->request->getJSON(true) ?? [];
            $result=StaffChanges::run(function($db,$actor,$ownerRole) use ($operation,$id,$body){
                $old=$id ? $db->table('roles')->where('id',$id)->get()->getRowArray() : null;
                if ($id && !$old) throw new \RuntimeException('Role not found.',404);
                $data=[];
                if ($operation === 'create' || isset($body['name'])) {
                    $name=$body['name'] ?? '';
                    if (!is_string($name) || strlen(trim($name))<1 || strlen($name)>100) throw new \RuntimeException('Role name must contain 1?100 characters.',422);
                    $data['name']=trim($name);
                }
                if (isset($body['description'])) {
                    if (!is_string($body['description']) || strlen($body['description'])>2000) throw new \RuntimeException('Role description is invalid.',422);
                    $data['description']=$body['description'];
                }
                if ($operation === 'create') $data['is_active']=1;
                if (array_key_exists('is_active',$body)) {
                    if (!in_array($body['is_active'],[true,false,0,1],true)) throw new \RuntimeException('is_active must be boolean.',422);
                    $data['is_active']=$body['is_active']?1:0;
                }
                if ($operation === 'status') $data['is_active']=empty($old['is_active'])?1:0;
                // The baseline's Owner role itself cannot be disabled, deleted or renamed.
                if ($id === $ownerRole && ($operation==='delete' || isset($data['name']) && $data['name']!==$old['name'] || isset($data['is_active']) && !$data['is_active'])) throw new \RuntimeException('The configured Owner role is protected.',409);
                if (isset($data['name']) && $db->table('roles')->where('name',$data['name'])->where('id !=',$id)->countAllResults()) throw new \RuntimeException('Role name already exists.',409);
                if ($operation==='create') {
                    if (!$db->table('roles')->insert($data)) throw new \RuntimeException('Role creation failed.',503);
                    $target=(int)$db->insertID();
                } else {
                    $target=$id;
                    if ($operation==='delete') {
                        if ($db->table('admins')->where('role_id',$id)->countAllResults()) throw new \RuntimeException('Role is assigned to staff.',409);
                        $db->table('role_module_permissions')->where('role_id',$id)->delete();
                        if (!$db->table('roles')->where('id',$id)->delete()) throw new \RuntimeException('Role deletion failed.',503);
                    } elseif ($data && !$db->table('roles')->where('id',$id)->update($data)) throw new \RuntimeException('Role update failed.',503);
                    if (isset($data['is_active']) && !$data['is_active']) foreach ($db->table('admins')->where('role_id',$id)->get()->getResultArray() as $u) (new StaffSessions($db))->revokeAdmin((int)$u['id']);
                }
                StaffChanges::audit($db,$actor,'role.'.$operation,'role',$target,['before'=>$old,'after'=>$operation==='delete'?null:$data]);
                return $operation==='delete'?null:$db->table('roles')->where('id',$target)->get()->getRowArray();
            });
            return Utils::formatApiResponse($result,'Role change saved.',$operation==='create'?201:200);
        } catch (\Throwable $e) { return StaffChanges::error($e); }
    }
}
