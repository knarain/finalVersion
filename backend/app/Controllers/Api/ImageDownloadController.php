<?php

namespace App\Controllers\Api;

use CodeIgniter\RESTful\ResourceController;

class ImageDownloadController extends ResourceController
{
    private function addWatermark($imageResource, $width, $height)
    {
        // Try multiple logo paths
        $logoPaths = [
            FCPATH . 'logo.png',
            ROOTPATH . 'public/logo.png',
            FCPATH . '../logo.png'
        ];

        $logoPath = null;
        foreach ($logoPaths as $path) {
            if (file_exists($path)) {
                $logoPath = $path;
                break;
            }
        }

        if (!$logoPath) {

            return $imageResource;
        }


        $logo = imagecreatefrompng($logoPath);
        if (!$logo) {

            return $imageResource;
        }

        imagealphablending($logo, true);
        imagesavealpha($logo, true);

        $logoWidth = imagesx($logo);
        $logoHeight = imagesy($logo);

        // Calculate logo size (40% of image width)
        $newLogoWidth = (int)($width * 0.40);
        $newLogoHeight = (int)(($logoHeight / $logoWidth) * $newLogoWidth);

        // Resize logo
        $resizedLogo = imagecreatetruecolor($newLogoWidth, $newLogoHeight);
        imagealphablending($resizedLogo, false);
        imagesavealpha($resizedLogo, true);
        $transparent = imagecolorallocatealpha($resizedLogo, 0, 0, 0, 127);
        imagefill($resizedLogo, 0, 0, $transparent);
        imagealphablending($resizedLogo, true);

        imagecopyresampled($resizedLogo, $logo, 0, 0, 0, 0, $newLogoWidth, $newLogoHeight, $logoWidth, $logoHeight);
        imagedestroy($logo);
        $logo = $resizedLogo;

        // Position at bottom-right with 10px padding for closer to edge
        $padding = 10;
        $x = $width - $newLogoWidth - $padding;
        $y = $height - $newLogoHeight - $padding;

        // Copy with proper alpha blending
        imagecopy($imageResource, $logo, $x, $y, 0, 0, $newLogoWidth, $newLogoHeight);
        imagedestroy($logo);

        return $imageResource;
    }

    public function download($imageId = null, $quality = 'hd')
    {
        if (!$imageId) {
            return $this->failNotFound('Image ID is required');
        }

        $db = \Config\Database::connect();
        $image = $db->table('album_images')->where('id', $imageId)->get()->getRowArray();

        if (!$image) {
            return $this->failNotFound('Image not found');
        }

        if (!in_array($quality, ['normal', 'hd'], true)) return $this->fail('Invalid image quality', 422);
        $album = (new \App\Models\AlbumModel())->find($image['album_id']);
        if ($denied = \App\Libraries\AlbumGuestAccess::deny($album, $this->request, false, true)) return $denied;
        if (!(bool) ($album['is_download'] ?? 1)) return $this->fail('Downloads are disabled for this album', 403);
        $root = realpath(FCPATH . 'uploads/albums');
        $filePath = realpath(FCPATH . ltrim($image['file_url'], '/'));
        if (!$root || !$filePath || !str_starts_with($filePath, $root . DIRECTORY_SEPARATOR)) return $this->failNotFound('Image file not found');

        if (!file_exists($filePath)) {
            return $this->failNotFound('Image file not found');
        }

        $fileName = basename($image['file_url']);
        $fileInfo = pathinfo($fileName);
        $extension = strtolower($fileInfo['extension']);

        $uploadDir = WRITEPATH . 'uploads/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        $outputPath = $uploadDir . $quality . '_' . time() . '_' . uniqid() . '_' . $fileName;

        try {
            $imageResource = null;

            if (in_array($extension, ['jpg', 'jpeg'])) {
                $imageResource = imagecreatefromjpeg($filePath);
            } elseif ($extension === 'png') {
                $imageResource = imagecreatefrompng($filePath);
            } elseif ($extension === 'webp') {
                $imageResource = imagecreatefromwebp($filePath);
            }

            if (!$imageResource) {
                return $this->failServerError('Failed to process image');
            }

            $width = imagesx($imageResource);
            $height = imagesy($imageResource);

            // Enable alpha blending for all image types
            imagealphablending($imageResource, true);
            imagesavealpha($imageResource, true);

            // Add watermark
            $imageResource = $this->addWatermark($imageResource, $width, $height);

            // Save with quality settings
            if ($quality === 'hd') {
                if (in_array($extension, ['jpg', 'jpeg'])) {
                    imagejpeg($imageResource, $outputPath, 95);
                } elseif ($extension === 'png') {
                    imagepng($imageResource, $outputPath, 1);
                } elseif ($extension === 'webp') {
                    imagewebp($imageResource, $outputPath, 95);
                }
            } else {
                if (in_array($extension, ['jpg', 'jpeg'])) {
                    imagejpeg($imageResource, $outputPath, 60);
                } elseif ($extension === 'png') {
                    imagepng($imageResource, $outputPath, 6);
                } elseif ($extension === 'webp') {
                    imagewebp($imageResource, $outputPath, 60);
                }
            }

            imagedestroy($imageResource);

            if (!file_exists($outputPath)) {
                return $this->failServerError('Failed to create output file');
            }

            $downloadName = ($quality === 'hd' ? 'HD_' : 'Normal_') . $fileName;

            $response = $this->response
                ->setHeader('Content-Type', mime_content_type($outputPath))
                ->setHeader('Content-Disposition', 'attachment; filename="' . $downloadName . '"')
                ->setHeader('Content-Length', filesize($outputPath))
                ->setHeader('Cache-Control', 'no-cache, no-store, must-revalidate')
                ->setHeader('Pragma', 'no-cache')
                ->setHeader('Expires', '0')
                ->setBody(file_get_contents($outputPath));

            @unlink($outputPath);

            return $response;

        } catch (\Exception $e) {
            return $this->failServerError('Failed to process image download');
        }
    }
}
