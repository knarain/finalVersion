<?php
namespace App\Controllers\Api;
use App\Controllers\BaseController;
use App\Libraries\{Utils,StaffAccess,StaffSessions,StaffChallenges,StaffChanges,StaffMenus};
use App\Models\AdminModel;
use CodeIgniter\HTTP\ResponseInterface;

class Admin extends BaseController
{
    public function captcha() { return Utils::generateCaptcha(); }
    public function login()
    {
        try {
            $body=$this->request->getJSON(true);
            if (!is_array($body)) return Utils::formatApiResponse(null,'Invalid sign-in request.',400);
            $rate=Utils::checkRateLimit();
            if ($rate !== true) return Utils::formatApiResponse(null,$rate,429);
            $sessions=new StaffSessions();
            if (!empty($body['login_challenge'])) {
                $admin=(new StaffChallenges())->consume((string)$body['login_challenge'],(string)($body['2fa_code'] ?? ''),$this->request->getIPAddress());
            } else {
                foreach (['username','password','captcha_id','captcha_text'] as $field) if (!isset($body[$field]) || !is_string($body[$field]) || $body[$field] === '') return Utils::formatApiResponse(null,'Username, password and CAPTCHA are required.',400);
                $captcha=Utils::verifyCaptcha($body['captcha_id'],$body['captcha_text']);
                if ($captcha !== true) { Utils::recordFailedLogin(); return Utils::formatApiResponse(null,$captcha,400); }
                $admin=(new AdminModel())->where('username',$body['username'])->first();
                if (!$admin || !password_verify($body['password'],$admin['password_hash']) || !$sessions->activeAdmin((int)$admin['id'])) {
                    Utils::recordFailedLogin(); return Utils::formatApiResponse(null,'Invalid credentials or inactive account.',401);
                }
                if (!empty($admin['two_factor_enabled'])) {
                    $challenge=(new StaffChallenges())->begin($admin,$this->request->getIPAddress());
                    return Utils::formatApiResponse(['requires_2fa'=>true,'admin_id'=>$admin['id'],'login_challenge'=>$challenge],'2FA code sent.');
                }
            }
            $session=$sessions->issue($admin);
            Utils::resetLoginAttempts();
            // A token is returned only here, as required by the existing bearer API.
            return Utils::formatApiResponse($session+['admin'=>StaffAccess::staffFields($admin),'menu'=>StaffMenus::forRole((int)$admin['role_id'])],'Login successful');
        } catch (\Throwable $e) {
            if (in_array($e->getCode(),[400,401],true)) Utils::recordFailedLogin();
            return StaffChanges::error($e);
        }
    }
    public function logout()
    {
        if ($denied=StaffAccess::deny()) return $denied;
        try {
            (new StaffSessions())->revoke(StaffSessions::token($this->request));
            return Utils::formatApiResponse(null,'Signed out.');
        } catch (\Throwable $e) { return StaffChanges::error($e); }
    }
    public function profileSettings()
    {
        $auth=StaffAccess::authorize();
        if ($auth instanceof ResponseInterface) return $auth;
        return Utils::formatApiResponse(StaffAccess::staffFields($auth),'Profile settings fetched successfully');
    }
    public function profile() { return $this->profileSettings(); }
    public function profileUpdate()
    {
        if ($denied=StaffAccess::deny()) return $denied;
        try {
            $payload=$this->request->getJSON(true);
            $email=is_array($payload) ? trim($payload['email'] ?? '') : '';
            if (!$email || !filter_var($email,FILTER_VALIDATE_EMAIL)) return Utils::formatApiResponse(null,'A valid email address is required.',422);
            $result=StaffChanges::run(function($db,$actor) use ($email){
                if (!$db->table('admins')->where('id',$actor['id'])->update(['email'=>$email])) throw new \RuntimeException('Update failed.',503);
                (new StaffSessions($db))->revokeAdmin((int)$actor['id']);
                StaffChanges::audit($db,$actor,'profile.updated','staff',(int)$actor['id']);
                return StaffAccess::staffFields($db->table('admins')->where('id',$actor['id'])->get()->getRowArray());
            },false);
            return Utils::formatApiResponse($result,'Profile updated. Sign in again.');
        } catch (\Throwable $e) { return StaffChanges::error($e); }
    }
    public function changePassword()
    {
        $auth=StaffAccess::authorize(); if ($auth instanceof ResponseInterface) return $auth;
        $body=$this->request->getJSON(true);
        return (new UserController())->changeOwnPassword((int)$auth['id'],is_array($body)?['old_password'=>$body['currentPassword'] ?? '', 'new_password'=>$body['newPassword'] ?? '']:[]);
    }
    public function enable2FA() { return $this->set2FA(true); }
    public function disable2FA() { return $this->set2FA(false); }
    private function set2FA(bool $enabled)
    {
        if ($denied=StaffAccess::deny()) return $denied;
        try {
            StaffChanges::run(function($db,$actor) use ($enabled){
                if ($enabled && !filter_var($actor['email'] ?? '',FILTER_VALIDATE_EMAIL)) throw new \RuntimeException('A valid profile email is required.',422);
                if (!$db->table('admins')->where('id',$actor['id'])->update(['two_factor_enabled'=>$enabled?1:0])) throw new \RuntimeException('Update failed.',503);
                // Security-setting changes invalidate every existing session, including this one.
                (new StaffSessions($db))->revokeAdmin((int)$actor['id']);
                StaffChanges::audit($db,$actor,$enabled?'2fa.enabled':'2fa.disabled','staff',(int)$actor['id']);
            },false);
            return Utils::formatApiResponse(['two_factor_enabled'=>$enabled],'Security setting updated. Sign in again.');
        } catch (\Throwable $e) { return StaffChanges::error($e); }
    }
}
