<?php
namespace App\Helpers;

class QRCodeHelper
{
    public static function generateQRCode($text,$size=300)
    {
        $url='https://api.qrserver.com/v1/create-qr-code/?size='.$size.'x'.$size.'&margin=20&data='.urlencode($text);
        $response=service('curlrequest')->get($url,['timeout'=>10,'http_errors'=>false]);
        $image=$response->getBody();
        if ($response->getStatusCode()!==200 || !str_starts_with($image,"\x89PNG\r\n\x1a\n")) throw new \RuntimeException('QR image generation is unavailable.');
        return $image;
    }
}
