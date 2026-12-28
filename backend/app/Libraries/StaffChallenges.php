<?php
namespace App\Libraries;

class StaffChallenges
{
    public function begin(array $admin, string $ip): string
    {
        if (empty($admin['email']) || !filter_var($admin['email'],FILTER_VALIDATE_EMAIL)) throw new \RuntimeException('A valid email address is required for 2FA.',503);
        $sessions = new StaffSessions(); $db = db_connect();
        $challenge = 'chl_' . bin2hex(random_bytes(32));
        $code = (string)random_int(100000,999999);
        $db->table('staff_login_challenges')->where('admin_id',$admin['id'])->delete();
        if (!$db->table('staff_login_challenges')->insert([
            'challenge_hash'=>$sessions->digest($challenge),'admin_id'=>$admin['id'],
            'code_hash'=>$sessions->digest($code),'password_stamp'=>$sessions->credentialStamp($admin),
            'ip_hash'=>$sessions->digest($ip),'attempts'=>0,'used_at'=>null,
            'expires_at'=>gmdate('Y-m-d H:i:s',time()+max(60,min(600,config('StaffSecurity')->challengeTtl))),
        ])) throw new \RuntimeException('Could not start 2FA.',503);
        try {
            $sent = service('email')->setTo($admin['email'])->setSubject('Your Rashmi Photography verification code')
                ->setMessage('Your verification code is: '.$code)->send();
        } catch (\Throwable $e) { $sent = false; }
        if (!$sent) {
            $db->table('staff_login_challenges')->where('challenge_hash',$sessions->digest($challenge))->delete();
            throw new \RuntimeException('Verification email could not be sent. Try again later.',503);
        }
        return $challenge;
    }
    public function consume(string $challenge,string $code,string $ip): array
    {
        if (!preg_match('/^chl_[a-f0-9]{64}$/D',$challenge) || !preg_match('/^[0-9]{6}$/D',$code)) throw new \RuntimeException('A valid login challenge and verification code are required.',400);
        $db = db_connect(); $sessions = new StaffSessions(); $hash=$sessions->digest($challenge);
        $row=$db->table('staff_login_challenges')->where('challenge_hash',$hash)->where('used_at',null)->where('expires_at >',gmdate('Y-m-d H:i:s'))->get()->getRowArray();
        if (!$row || (int)$row['attempts'] >= 5 || !hash_equals($row['ip_hash'],$sessions->digest($ip))) throw new \RuntimeException('Login challenge expired or unavailable. Start sign-in again.',401);
        if (!hash_equals($row['code_hash'],$sessions->digest($code))) {
            $db->table('staff_login_challenges')->where('challenge_hash',$hash)->where('used_at',null)->set('attempts','attempts + 1',false)->update();
            throw new \RuntimeException('Invalid 2FA code.',401);
        }
        $admin=$sessions->activeAdmin((int)$row['admin_id']);
        if (!$admin || !hash_equals($row['password_stamp'],$sessions->credentialStamp($admin))) throw new \RuntimeException('Sign-in is no longer valid.',401);
        $db->table('staff_login_challenges')->where('challenge_hash',$hash)->where('used_at',null)->where('attempts <',5)
            ->where('expires_at >',gmdate('Y-m-d H:i:s'))->update(['used_at'=>gmdate('Y-m-d H:i:s')]);
        if ($db->affectedRows() !== 1) throw new \RuntimeException('Login challenge was already used.',401);
        return $admin;
    }
}
