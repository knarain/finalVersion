<?php
namespace App\Controllers\Api;
use App\Controllers\BaseController;
use App\Libraries\Utils;
use App\Libraries\AlbumGalleryOptions;

class AlbumGallerySettings extends BaseController
{
    private function authorize(string $permission)
    {
        $user=Utils::getAuthenticatedUser();
        if(!is_array($user)||!isset($user['role_id']))return Utils::formatApiResponse(null,'Unauthorized',401);
        if(!Utils::checkPermission((int)$user['role_id'],'Albums',$permission))return Utils::formatApiResponse(null,'Album management permission is required.',403);
        return null;
    }
    public function index()
    {
        $this->response->setHeader('Cache-Control','no-store, max-age=0');
        return Utils::formatApiResponse(AlbumGalleryOptions::publicPreferences(),'Gallery preferences fetched.');
    }
    public function adminIndex()
    {
        if($denied=$this->authorize('READ'))return $denied;
        try {
            $row=\Config\Database::connect()->table('album_gallery_settings')->where('id',1)->get()->getRowArray();
            if(!$row)throw new \RuntimeException('Missing gallery settings');
            $this->response->setHeader('Cache-Control','no-store, max-age=0');
            return Utils::formatApiResponse(['pageSize'=>(int)$row['page_size'],'revision'=>(int)$row['revision'],'promotion'=>AlbumGalleryOptions::publicPreferences()['promotion'],'promotionEditable'=>\Config\Database::connect()->fieldExists('promotion_json','album_gallery_settings')],'Gallery settings fetched.');
        }catch(\Throwable $error){return Utils::formatApiResponse(null,'Gallery settings require the backend module and its migration.',503);}
    }
    public function update()
    {
        if($denied=$this->authorize('UPDATE'))return $denied;
        try {
            $body=$this->request->getJSON(true);
            if(!is_array($body)||!isset($body['revision'])||!is_int($body['revision'])||$body['revision']<0)return Utils::formatApiResponse(null,'A valid settings revision is required.',400);
            $size=AlbumGalleryOptions::size($body['pageSize'] ?? null);
            $db=\Config\Database::connect();
            $updates=['page_size'=>$size,'revision'=>$body['revision']+1,'updated_at'=>date('Y-m-d H:i:s')];
            if(array_key_exists('promotion',$body)){
                if(!$db->fieldExists('promotion_json','album_gallery_settings'))return Utils::formatApiResponse(null,'Install the album promotion migration before saving banner changes.',503);
                $updates['promotion_json']=json_encode(AlbumGalleryOptions::promotion($body['promotion']),JSON_THROW_ON_ERROR);
            }
            $db->table('album_gallery_settings')->where('id',1)->where('revision',$body['revision'])->update($updates);
            if($db->affectedRows()!==1)return Utils::formatApiResponse(null,'Gallery settings changed in another session. Reload before saving.',409);
            return Utils::formatApiResponse(['pageSize'=>$size,'revision'=>$body['revision']+1,'promotion'=>AlbumGalleryOptions::publicPreferences()['promotion']],'Gallery settings saved.');
        }catch(\InvalidArgumentException $error){return Utils::formatApiResponse(null,$error->getMessage(),422);}
        catch(\Throwable $error){return Utils::formatApiResponse(null,'Unable to save gallery settings.',503);}
    }
}
