<?php
namespace App\Libraries;

class StaffSessions
{
    private $db;
    public function __construct($db = null) { $this->db = $db ?? db_connect(); }
    public function digest(string $value): string
    {
        $key = config('StaffSecurity')->sessionKey;
        if (strlen($key) < 32) throw new \RuntimeException('Staff session configuration is unavailable.', 503);
        return hash_hmac('sha256', $value, $key);
    }
    public function credentialStamp(array $admin): string
    {
        return $this->digest(json_encode([
            (string)$admin['password_hash'],(string)($admin['email'] ?? ''),
            (string)$admin['username'],(int)($admin['two_factor_enabled'] ?? 0),
        ],JSON_THROW_ON_ERROR));
    }
    public static function token($request): string
    {
        // Staff APIs use explicit bearer headers, never ambient cookies or guest tokens.
        $header = $request->getHeaderLine('Authorization');
        return preg_match('/^Bearer (stf_[a-f0-9]{64})$/D', $header, $m) ? $m[1] : '';
    }
    public function activeAdmin(int $id): ?array
    {
        $admin = $this->db->table('admins')->where('id', $id)->where('is_active', 1)->get()->getRowArray();
        if (!$admin || empty($admin['role_id'])) return null;
        $role = $this->db->table('roles')->where('id', $admin['role_id'])->where('is_active', 1)->get()->getRowArray();
        return $role ? $admin : null;
    }
    public function issue(array $admin): array
    {
        if (!StaffAccess::ownerRoleId()) throw new \RuntimeException('Staff security baseline is not configured.', 503);
        $active = $this->activeAdmin((int)$admin['id']);
        if (!$active || !hash_equals($active['password_hash'], $admin['password_hash'])) throw new \RuntimeException('Sign-in is no longer valid.', 401);
        $token = 'stf_' . bin2hex(random_bytes(32));
        $ttl = max(300, min(86400, config('StaffSecurity')->sessionTtl));
        $expires = gmdate('Y-m-d H:i:s', time() + $ttl);
        if (!$this->db->table('staff_sessions')->insert([
            'token_hash' => $this->digest($token), 'admin_id' => $admin['id'],
            'password_stamp' => $this->credentialStamp($admin),
            'created_at' => gmdate('Y-m-d H:i:s'), 'expires_at' => $expires, 'revoked_at' => null,
        ])) throw new \RuntimeException('Could not create staff session.', 503);
        return ['token' => $token, 'expires_at' => $expires, 'expires_in' => $ttl];
    }
    public function authenticate($request): ?array
    {
        $token = self::token($request);
        if ($token === '') return null;
        $session = $this->db->table('staff_sessions')->where('token_hash', $this->digest($token))
            ->where('revoked_at', null)->where('expires_at >', gmdate('Y-m-d H:i:s'))->get()->getRowArray();
        if (!$session) return null;
        $admin = $this->activeAdmin((int)$session['admin_id']);
        if (!$admin || !hash_equals($session['password_stamp'], $this->credentialStamp($admin))) return null;
        $admin = StaffAccess::staffFields($admin);
        $admin['auth_type'] = 'admin';
        return $admin;
    }
    public function revoke(string $token): void
    {
        if (!$this->db->table('staff_sessions')->where('token_hash', $this->digest($token))->update(['revoked_at' => gmdate('Y-m-d H:i:s')])) throw new \RuntimeException('Could not revoke staff session.', 503);
    }
    public function revokeAdmin(int $id): void
    {
        if (!$this->db->table('staff_sessions')->where('admin_id', $id)->where('revoked_at', null)->update(['revoked_at' => gmdate('Y-m-d H:i:s')])) throw new \RuntimeException('Could not revoke staff sessions.', 503);
        if (!$this->db->table('staff_login_challenges')->where('admin_id', $id)->delete()) throw new \RuntimeException('Could not revoke login challenges.', 503);
    }
}
