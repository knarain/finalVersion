<?php
namespace App\Libraries;

class StaffPolicy
{
    // A public allowlist and a closed private map. New APIs are never public by default.
    public static function rule(string $method, string $path)
    {
        $method = strtoupper($method); if ($method === 'HEAD') $method = 'GET';
        $path = trim($path,'/');
        $public = [
            'GET' => ['#^api/(admin/captcha|categories|packages|hero-images|homepage-images|gallery-preferences)$#', '#^api/albums/category/\d+$#', '#^api/albums/code/[a-z0-9]+/images$#i', '#^api/albums/\d+/(images|verify-token)$#'],
            'POST' => ['#^api/admin/login$#', '#^api/enquiries$#', '#^api/albums/code/[a-z0-9]+/authenticate$#i', '#^api/albums/\d+/authenticate$#'],
        ];
        foreach ($public[$method] ?? [] as $pattern) if (preg_match($pattern,$path)) return null;
        // These routes enforce album authorization inside their controllers.
        if (($method === 'GET' && preg_match('#^api/(albums/all|albums/\d+/(comments|favorites)|images/download/\d+/[a-z0-9]+)$#', $path))
            || ($method === 'POST' && $path === 'api/albums/comments')
            || (in_array($method, ['POST', 'DELETE'], true) && preg_match('#^api/albums/\d+/favorites$#', $path))) return null;
        if ($method === 'DELETE' && preg_match('#^api/albums/comments/\d+$#', $path)) return ['Albums', 'DELETE', false];
        if ($path === 'api/admin/business' || str_starts_with($path,'api/admin/business/')) return [null,'READ',false];
        if (preg_match('#^api/admin/(profile-settings|profile-update|change-password|2fa/(enable|disable)|logout)$#',$path)) return [null,'READ',false];
        if (preg_match('#^api/permissions/(menu/\d+|check)$#',$path)) return [null,'READ',false];
        if (str_starts_with($path,'api/permissions')) return [null,'READ',true];
        if (str_starts_with($path,'api/roles')) return ['Roles','READ',$method !== 'GET'];
        if (preg_match('#^api/users/\d+/change-password$#',$path)) return [null,'READ',false];
        if (str_starts_with($path,'api/users')) return ['Users','READ',$method !== 'GET'];
        if ($path === 'api/dashboard/analytics') return ['Dashboard','READ',false];
        if (str_starts_with($path,'api/action-logs')) return ['Action Logs','READ',false];
        $map = ['api/admin/enquiries'=>'Enquiries','api/enquiries'=>'Enquiries','api/admin/categories'=>'Categories',
            'api/admin/albums'=>'Albums','api/admin/images'=>'Albums','api/admin/album-credentials'=>'Albums','api/admin/gallery-preferences'=>'Albums',
            'api/admin/homepage-images'=>'Hero Images','api/admin/hero-images'=>'Hero Images','api/admin/packages'=>'Packages','api/tasks'=>'Tasks'];
        foreach ($map as $prefix => $module) if ($path === $prefix || str_starts_with($path,$prefix.'/')) {
            $action = ['GET'=>'READ','POST'=>'CREATE','PUT'=>'UPDATE','PATCH'=>'UPDATE','DELETE'=>'DELETE'][$method] ?? 'DENY';
            return [$module,$action,false];
        }
        return false;
    }
}
