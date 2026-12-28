<?php
namespace App\Libraries;

use App\Models\AlbumAuthTokenModel;

final class AlbumGuestAccess
{
    public static function deny(?array $album, $request, bool $requireToken = false, bool $allowQueryToken = false)
    {
        if (!$album || !(bool) ($album['is_active'] ?? false)) return Utils::formatApiResponse(null, 'Album not found.', 404);
        if (!$requireToken && !(bool) ($album['is_locked'] ?? false)) return null;
        $header = $request->getHeaderLine('Authorization');
        $token = str_starts_with($header, 'Bearer ') ? substr($header, 7) : '';
        if ($token === '' && $allowQueryToken) $token = $request->getGet('token');
        if (!is_string($token) || $token === '') return Utils::formatApiResponse(null, 'Album authentication required.', 401);
        $row = (new AlbumAuthTokenModel())->where('album_id', $album['id'])->where('token', $token)
            ->where('expires_at >', date('Y-m-d H:i:s'))->first();
        return $row ? null : Utils::formatApiResponse(null, 'Invalid or expired album token.', 401);
    }
}
