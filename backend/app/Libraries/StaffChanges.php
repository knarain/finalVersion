<?php
namespace App\Libraries;

class StaffChanges
{
    // All staff/role/grant mutations serialize on this singleton row (InnoDB).
    public static function run(callable $work, bool $ownerOnly = true)
    {
        $db = db_connect(); $db->transBegin();
        try {
            if ($db->DBDriver === 'MySQLi') $state = $db->query('SELECT * FROM staff_security_state WHERE id = 1 FOR UPDATE')->getRowArray();
            else {
                $db->table('staff_security_state')->where('id',1)->set('lock_version','lock_version + 1',false)->update();
                $state = $db->table('staff_security_state')->where('id',1)->get()->getRowArray();
            }
            if (empty($state['owner_role_id'])) throw new \RuntimeException('Staff security baseline is not configured.',503);
            // Reauthenticate after taking the lock: a concurrent demotion/revocation must win.
            $actor = (new StaffSessions($db))->authenticate(service('request'));
            if (!$actor) throw new \RuntimeException('Staff session is no longer valid.',401);
            if ($ownerOnly && !StaffAccess::isOwner($actor)) throw new \RuntimeException('Owner authority is required.',403);
            $result = $work($db,$actor,(int)$state['owner_role_id']);
            if (!$db->transStatus() || !$db->transCommit()) throw new \RuntimeException('Security change could not be committed.',503);
            return $result;
        } catch (\Throwable $e) { $db->transRollback(); throw $e; }
    }
    public static function protectOwner($db, array $target, array $next, int $ownerRole, bool $delete = false): void
    {
        $wasOwner = (int)$target['role_id'] === $ownerRole && (int)$target['is_active'] === 1;
        $willBeOwner = !$delete && (int)($next['role_id'] ?? $target['role_id']) === $ownerRole && (int)($next['is_active'] ?? $target['is_active']) === 1;
        if ($wasOwner && !$willBeOwner && $db->table('admins')->where('role_id',$ownerRole)->where('is_active',1)->countAllResults() <= 1) throw new \RuntimeException('The last active Owner cannot be removed, disabled or demoted.',409);
    }
    public static function audit($db, array $actor, string $action, string $target, int $id, array $details = []): void
    {
        // Callers supply only approved non-secret metadata, never raw request bodies.
        if (!$db->table('staff_security_events')->insert(['actor_id'=>$actor['id'],'action'=>$action,'target_type'=>$target,'target_id'=>$id,'details_json'=>json_encode($details,JSON_THROW_ON_ERROR),'created_at'=>gmdate('Y-m-d H:i:s')])) throw new \RuntimeException('Security audit could not be recorded.',503);
    }
    public static function error(\Throwable $e)
    {
        $code = in_array($e->getCode(),[400,401,403,404,409,422,503],true) ? $e->getCode() : 503;
        return Utils::formatApiResponse(null,$code === 503 ? 'Security operation is unavailable. Check the reviewed baseline and server configuration.' : $e->getMessage(),$code);
    }
}
