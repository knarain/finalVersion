<?php
namespace App\Controllers\Api;
use App\Controllers\BaseController;
use App\Libraries\{Utils,StaffAccess,StaffChanges,StaffSessions};
use CodeIgniter\HTTP\ResponseInterface;

class UserController extends BaseController
{
    public function index()
    {
        if ($denied=StaffAccess::deny('Users')) return $denied;
        $page=max(1,(int)($this->request->getVar('page') ?? 1));
        $size=max(1,min(100,(int)($this->request->getVar('per_page') ?? 10)));
        $db=db_connect();
        $rows=$db->table('admins a')->select('a.*, r.name AS role_name')->join('roles r','r.id=a.role_id','left')->orderBy('a.id','ASC')->limit($size,($page-1)*$size)->get()->getResultArray();
        $total=$db->table('admins')->countAllResults();
        return Utils::formatApiResponse(['users'=>array_map([StaffAccess::class,'staffFields'],$rows),'pagination'=>['page'=>$page,'per_page'=>$size,'total'=>$total,'total_pages'=>(int)ceil($total/$size)]],'Users fetched successfully');
    }
    public function show($id)
    {
        if ($denied=StaffAccess::deny('Users')) return $denied;
        $row=db_connect()->table('admins')->where('id',(int)$id)->get()->getRowArray();
        return $row ? Utils::formatApiResponse(StaffAccess::staffFields($row),'User fetched successfully') : Utils::formatApiResponse(null,'User not found.',404);
    }
    public function getActiveUsers()
    {
        if ($denied=StaffAccess::deny('Users')) return $denied;
        $rows=db_connect()->table('admins')->where('is_active',1)->get()->getResultArray();
        return Utils::formatApiResponse(array_map([StaffAccess::class,'staffFields'],$rows),'Active users fetched successfully');
    }
    public function create() { return $this->mutate('create'); }
    public function update($id) { return $this->mutate('update',(int)$id); }
    public function assignRole($id) { return $this->mutate('role',(int)$id); }
    public function toggleStatus($id) { return $this->mutate('status',(int)$id); }
    public function resetPassword($id) { return $this->mutate('password',(int)$id); }
    public function delete($id) { return $this->mutate('delete',(int)$id); }
    private function mutate(string $operation,int $id=0)
    {
        if ($denied=StaffAccess::deny(null,'READ',true)) return $denied;
        try {
            $body=$this->request->getJSON(true);
            if (!is_array($body)) $body=[];
            $result=StaffChanges::run(function($db,$actor,$ownerRole) use ($operation,$id,$body){
                $old=$id ? $db->table('admins')->where('id',$id)->get()->getRowArray() : null;
                if ($id && !$old) throw new \RuntimeException('User not found.',404);
                $data=[];
                if ($operation === 'create') {
                    $name=$body['username'] ?? '';
                    if (!is_string($name) || !preg_match('/^[a-zA-Z0-9_.@-]{3,100}$/D',$name)) throw new \RuntimeException('Username must contain 3?100 letters, numbers or . _ @ -.',422);
                    $data=['username'=>$name,'is_active'=>1,'two_factor_enabled'=>0];
                    $data['password_hash']=self::password($body['password'] ?? null);
                }
                if (in_array($operation,['create','update'],true) && array_key_exists('email',$body)) {
                    if (!is_string($body['email']) || !filter_var($body['email'],FILTER_VALIDATE_EMAIL) || strlen($body['email'])>255) throw new \RuntimeException('A valid email is required.',422);
                    $data['email']=$body['email'];
                }
                if ($operation === 'role' && !array_key_exists('role_id',$body)) throw new \RuntimeException('role_id is required.',422);
                if (in_array($operation,['create','update','role'],true) && array_key_exists('role_id',$body)) {
                    $roleId=filter_var($body['role_id'],FILTER_VALIDATE_INT);
                    if (!$roleId || !$db->table('roles')->where('id',$roleId)->where('is_active',1)->countAllResults()) throw new \RuntimeException('An active role is required.',422);
                    $data['role_id']=$roleId;
                }
                if ($operation === 'create' && empty($data['role_id'])) throw new \RuntimeException('An active role is required.',422);
                if ($operation === 'status') $data['is_active']=empty($old['is_active'])?1:0;
                if ($operation === 'password') $data['password_hash']=self::password($body['new_password'] ?? null);
                if (isset($data['username']) && $db->table('admins')->where('username',$data['username'])->countAllResults()) throw new \RuntimeException('Username already exists.',409);
                if (isset($data['email']) && $db->table('admins')->where('email',$data['email'])->where('id !=',$id)->countAllResults()) throw new \RuntimeException('Email is already in use.',409);
                if ($old) StaffChanges::protectOwner($db,$old,$data,$ownerRole,$operation==='delete');
                if ($operation === 'create') {
                    if (!$db->table('admins')->insert($data)) throw new \RuntimeException('Could not create user.',503);
                    $target=(int)$db->insertID();
                } else {
                    $target=$id;
                    if ($data && !$db->table('admins')->where('id',$id)->update($data)) throw new \RuntimeException('Could not update user.',503);
                    if (in_array($operation,['password','role','status','delete'],true) || isset($data['role_id'])) (new StaffSessions($db))->revokeAdmin($id);
                    if ($operation === 'delete' && !$db->table('admins')->where('id',$id)->delete()) throw new \RuntimeException('Could not delete user.',503);
                }
                $details=[];
                if (isset($data['role_id'])) $details=['previous_role_id'=>$old['role_id'] ?? null,'role_id'=>$data['role_id']];
                if (isset($data['is_active'])) $details['is_active']=$data['is_active'];
                StaffChanges::audit($db,$actor,'staff.'.$operation,'staff',$target,$details);
                return $operation === 'delete' ? null : StaffAccess::staffFields($db->table('admins')->where('id',$target)->get()->getRowArray());
            });
            return Utils::formatApiResponse($result,'Staff change saved.',$operation==='create'?201:200);
        } catch (\Throwable $e) { return StaffChanges::error($e); }
    }
    public function changePassword($id)
    {
        return $this->changeOwnPassword((int)$id,$this->request->getJSON(true) ?? []);
    }
    // Also used by the existing /admin/change-password route.
    public function changeOwnPassword(int $id,array $body)
    {
        $auth=StaffAccess::authorize(); if ($auth instanceof ResponseInterface) return $auth;
        if ((int)$auth['id'] !== $id) return Utils::formatApiResponse(null,'Use the authorized reset-password operation for another account.',403);
        try {
            $hash=self::password($body['new_password'] ?? null);
            StaffChanges::run(function($db,$actor) use ($id,$body,$hash){
                $old=$db->table('admins')->where('id',$id)->get()->getRowArray();
                if (!is_string($body['old_password'] ?? null) || !password_verify($body['old_password'],$old['password_hash'])) throw new \RuntimeException('Current password is incorrect.',401);
                if (!$db->table('admins')->where('id',$id)->update(['password_hash'=>$hash])) throw new \RuntimeException('Password change failed.',503);
                (new StaffSessions($db))->revokeAdmin($id);
                StaffChanges::audit($db,$actor,'staff.password.changed','staff',$id);
            },false);
            return Utils::formatApiResponse(null,'Password changed. Sign in again.');
        } catch (\Throwable $e) { return StaffChanges::error($e); }
    }
    private static function password($password): string
    {
        if (!is_string($password) || strlen($password)<12 || strlen($password)>72) throw new \RuntimeException('Password must contain 12?72 bytes.',422);
        return password_hash($password,PASSWORD_DEFAULT);
    }
}
