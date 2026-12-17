<?php
namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\Utils;
use App\Libraries\HomepageImageAssignments as Policy;

class HomepageImages extends BaseController
{
    private function authorize(string $permission)
    {
        $user = Utils::getAuthenticatedUser();
        if (!is_array($user) || !isset($user['role_id'])) return Utils::formatApiResponse(null,'Unauthorized',401);
        if (!Utils::checkPermission((int)$user['role_id'],'Hero Images',$permission)) return Utils::formatApiResponse(null,'You do not have permission to manage homepage images.',403);
        return null;
    }
    private function snapshot(): array
    {
        $db = \Config\Database::connect();
        $images = $db->table('hero_images')->orderBy('display_order','ASC')->orderBy('id','ASC')->get()->getResultArray();
        $row = $db->table('homepage_image_config')->where('id',1)->get()->getRowArray();
        if (!$row) throw new \RuntimeException('Missing configuration migration');
        $sections = $row['sections_json'] === null ? Policy::defaults($images) : json_decode($row['sections_json'],true,512,JSON_THROW_ON_ERROR);
        $known = array_column($images,null,'id');
        // Deleted library photos cannot leave dangling public images or block the next save.
        foreach (Policy::LIMITS as $key=>$max) $sections[$key] = array_values(array_filter($sections[$key] ?? [],fn($id)=>isset($known[$id])));
        return [$db,$images,$row,$sections];
    }
    public function index()
    {
        try {
            [$db,$images,$row,$sections] = $this->snapshot();
            $byId = array_column($images,null,'id');
            $urls = [];
            foreach ($sections as $key=>$ids) {
                $urls[$key] = [];
                foreach ($ids as $id) if ((bool)$byId[$id]['is_active']) $urls[$key][] = $byId[$id]['image_url'];
            }
            $this->response->setHeader('Cache-Control','no-store, max-age=0');
            return Utils::formatApiResponse(['revision'=>(int)$row['revision'],'sections'=>$urls],'Homepage photographs fetched.');
        } catch (\Throwable $error) {
            return Utils::formatApiResponse(null,'Homepage image configuration is unavailable. Install its migration before enabling the routes.',503);
        }
    }
    public function adminIndex()
    {
        if ($denied = $this->authorize('READ')) return $denied;
        try {
            [$db,$images,$row,$sections] = $this->snapshot();
            $this->response->setHeader('Cache-Control','no-store, max-age=0');
            return Utils::formatApiResponse(['revision'=>(int)$row['revision'],'configured'=>$row['sections_json'] !== null,'sections'=>$sections],'Homepage assignments fetched.');
        } catch (\Throwable $error) {
            return Utils::formatApiResponse(null,'Homepage image configuration is unavailable. Install its migration before enabling the routes.',503);
        }
    }
    public function update()
    {
        if ($denied = $this->authorize('UPDATE')) return $denied;
        try {
            $body = $this->request->getJSON(true);
            if (!is_array($body) || !isset($body['revision']) || !is_int($body['revision']) || $body['revision']<0) return Utils::formatApiResponse(null,'A valid configuration revision is required.',400);
            [$db,$images,$row,$current] = $this->snapshot();
            $sections = Policy::validate($body['sections'] ?? null,$images);
            $db->table('homepage_image_config')->where('id',1)->where('revision',$body['revision'])->update([
                'sections_json'=>json_encode($sections,JSON_THROW_ON_ERROR),
                'revision'=>$body['revision']+1,'updated_at'=>date('Y-m-d H:i:s')
            ]);
            if ($db->affectedRows() !== 1) return Utils::formatApiResponse(null,'Another admin saved changes. Reload the assignments before saving again.',409);
            return Utils::formatApiResponse(['revision'=>$body['revision']+1,'sections'=>$sections],'Section photographs saved.');
        } catch (\InvalidArgumentException $error) {
            return Utils::formatApiResponse(null,$error->getMessage(),422);
        } catch (\Throwable $error) {
            return Utils::formatApiResponse(null,'Unable to save homepage image assignments.',503);
        }
    }
}
