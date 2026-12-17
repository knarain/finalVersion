<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Models\HeroImageModel;
use App\Libraries\Utils;
use CodeIgniter\HTTP\ResponseInterface;

class HeroImages extends BaseController
{
    protected HeroImageModel $heroImageModel;

    public function __construct()
    {
        $this->heroImageModel = new HeroImageModel();
    }

    /**
     * Get all hero images (Public - no auth required)
     * GET /api/hero-images
     */
    public function index()
    {
        try {
            $images = $this->heroImageModel->getActiveImages();
            
            $data = array_map(fn ($img) => [
                'id' => (int) $img['id'],
                'imageUrl' => $img['image_url'],
                'displayOrder' => (int) $img['display_order'],
                'isActive' => (bool) $img['is_active'],
                'createdAt' => $img['created_at'],
                'updatedAt' => $img['updated_at']
            ], $images);

            return Utils::formatApiResponse(
                $data,
                'Hero images fetched successfully'
            );
        } catch (\Throwable $e) {
            log_message('error', 'Error fetching hero images: ' . $e->getMessage());
            return Utils::formatApiResponse(
                null,
                'Failed to fetch hero images',
                ResponseInterface::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * Get all hero images for admin (with pagination)
     * GET /api/admin/hero-images
     */
    public function adminIndex()
    {
        $user = Utils::getAuthenticatedUser();
        if (!is_array($user) || !isset($user['role_id'])) {
            return Utils::formatApiResponse(
                null,
                'Unauthorized',
                ResponseInterface::HTTP_UNAUTHORIZED
            );
        }

        // Check permission
        if (!Utils::checkPermission($user['role_id'], 'Hero Images', 'READ')) {
            return Utils::formatApiResponse(
                null,
                'You do not have permission to view hero images',
                ResponseInterface::HTTP_FORBIDDEN
            );
        }

        try {
            $page = (int) ($this->request->getGet('page') ?? 1);
            $pageSize = (int) ($this->request->getGet('page_size') ?? 10);

            $result = Utils::getPaginationData(
                $this->heroImageModel,
                [],
                $page,
                $pageSize,
                ['display_order' => 'ASC', 'id' => 'ASC']
            );

            $data = array_map(fn ($img) => [
                'id' => (int) $img['id'],
                'imageUrl' => $img['image_url'],
                'displayOrder' => (int) $img['display_order'],
                'isActive' => (bool) $img['is_active'],
                'createdAt' => $img['created_at'],
                'updatedAt' => $img['updated_at']
            ], $result['data']);

            return Utils::formatApiResponse(
                [
                    'heroImages' => $data,
                    'pagination' => $result['pagination']
                ],
                'Hero images fetched successfully'
            );
        } catch (\Throwable $e) {
            log_message('error', 'Error fetching hero images: ' . $e->getMessage());
            return Utils::formatApiResponse(
                null,
                'Failed to fetch hero images',
                ResponseInterface::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * Get single hero image
     * GET /api/admin/hero-images/:id
     */
    public function show($id = null)
    {
        $user = Utils::getAuthenticatedUser();
        if (!is_array($user) || !isset($user['role_id'])) {
            return Utils::formatApiResponse(
                null,
                'Unauthorized',
                ResponseInterface::HTTP_UNAUTHORIZED
            );
        }

        if (!Utils::checkPermission($user['role_id'], 'Hero Images', 'READ')) {
            return Utils::formatApiResponse(
                null,
                'You do not have permission to view hero images',
                ResponseInterface::HTTP_FORBIDDEN
            );
        }

        if (!$id) {
            return Utils::formatApiResponse(
                null,
                'Hero image ID required',
                ResponseInterface::HTTP_BAD_REQUEST
            );
        }

        try {
            $image = $this->heroImageModel->find($id);
            
            if (!$image) {
                return Utils::formatApiResponse(
                    null,
                    'Hero image not found',
                    ResponseInterface::HTTP_NOT_FOUND
                );
            }

            $data = [
                'id' => (int) $image['id'],
                'imageUrl' => $image['image_url'],
                'displayOrder' => (int) $image['display_order'],
                'isActive' => (bool) $image['is_active'],
                'createdAt' => $image['created_at'],
                'updatedAt' => $image['updated_at']
            ];

            return Utils::formatApiResponse(
                $data,
                'Hero image fetched successfully'
            );
        } catch (\Throwable $e) {
            log_message('error', 'Error fetching hero image: ' . $e->getMessage());
            return Utils::formatApiResponse(
                null,
                'Failed to fetch hero image',
                ResponseInterface::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * Create new hero image
     * POST /api/admin/hero-images
     */
    public function create()
    {
        $user = Utils::getAuthenticatedUser();
        if (!is_array($user) || !isset($user['role_id'])) {
            return Utils::formatApiResponse(
                null,
                'Unauthorized',
                ResponseInterface::HTTP_UNAUTHORIZED
            );
        }

        if (!Utils::checkPermission($user['role_id'], 'Hero Images', 'CREATE')) {
            return Utils::formatApiResponse(
                null,
                'You do not have permission to create hero images',
                ResponseInterface::HTTP_FORBIDDEN
            );
        }

        try {
            $json = $this->request->getJSON(true);
            
            if (!isset($json['image'])) {
                return Utils::formatApiResponse(
                    null,
                    'Image data is required',
                    ResponseInterface::HTTP_BAD_REQUEST
                );
            }

            // Process base64 image
            $uploadPath = FCPATH . 'uploads/hero/';
            $savedFiles = Utils::processBase64Images(
                [$json['image']],
                $uploadPath,
                1
            );

            if (empty($savedFiles)) {
                return Utils::formatApiResponse(
                    null,
                    'Failed to process image',
                    ResponseInterface::HTTP_BAD_REQUEST
                );
            }

            $imageUrl = 'uploads/hero/' . $savedFiles[0];
            $displayOrder = $json['display_order'] ?? $this->heroImageModel->getNextDisplayOrder();
            $isActive = $json['is_active'] ?? 1;

            $data = [
                'image_url' => $imageUrl,
                'display_order' => $displayOrder,
                'is_active' => $isActive
            ];

            $id = $this->heroImageModel->insert($data);

            if (!$id) {
                return Utils::formatApiResponse(
                    null,
                    'Failed to create hero image',
                    ResponseInterface::HTTP_INTERNAL_SERVER_ERROR
                );
            }

            $created = $this->heroImageModel->find($id);

            return Utils::formatApiResponse(
                [
                    'id' => (int) $created['id'],
                    'imageUrl' => $created['image_url'],
                    'displayOrder' => (int) $created['display_order'],
                    'isActive' => (bool) $created['is_active']
                ],
                'Hero image created successfully',
                ResponseInterface::HTTP_CREATED
            );
        } catch (\Throwable $e) {
            log_message('error', 'Error creating hero image: ' . $e->getMessage());
            return Utils::formatApiResponse(
                null,
                'Failed to create hero image: ' . $e->getMessage(),
                ResponseInterface::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * Update hero image
     * PUT /api/admin/hero-images/:id
     */
    public function update($id = null)
    {
        $user = Utils::getAuthenticatedUser();
        if (!is_array($user) || !isset($user['role_id'])) {
            return Utils::formatApiResponse(
                null,
                'Unauthorized',
                ResponseInterface::HTTP_UNAUTHORIZED
            );
        }

        if (!Utils::checkPermission($user['role_id'], 'Hero Images', 'UPDATE')) {
            return Utils::formatApiResponse(
                null,
                'You do not have permission to update hero images',
                ResponseInterface::HTTP_FORBIDDEN
            );
        }

        if (!$id) {
            return Utils::formatApiResponse(
                null,
                'Hero image ID required',
                ResponseInterface::HTTP_BAD_REQUEST
            );
        }

        try {
            $existing = $this->heroImageModel->find($id);
            if (!$existing) {
                return Utils::formatApiResponse(
                    null,
                    'Hero image not found',
                    ResponseInterface::HTTP_NOT_FOUND
                );
            }

            $json = $this->request->getJSON(true);
            $data = [];

            // Update image if provided
            if (isset($json['image']) && !empty($json['image'])) {
                $uploadPath = FCPATH . 'uploads/hero/';
                $savedFiles = Utils::processBase64Images(
                    [$json['image']],
                    $uploadPath,
                    1
                );

                if (!empty($savedFiles)) {
                    // Delete old image
                    $oldImagePath = FCPATH . $existing['image_url'];
                    if (file_exists($oldImagePath)) {
                        unlink($oldImagePath);
                    }
                    
                    $data['image_url'] = 'uploads/hero/' . $savedFiles[0];
                }
            }

            if (isset($json['display_order'])) {
                $data['display_order'] = (int) $json['display_order'];
            }

            if (isset($json['is_active'])) {
                $data['is_active'] = (int) $json['is_active'];
            }

            if (empty($data)) {
                return Utils::formatApiResponse(
                    null,
                    'No data to update',
                    ResponseInterface::HTTP_BAD_REQUEST
                );
            }

            $this->heroImageModel->update($id, $data);
            $updated = $this->heroImageModel->find($id);

            return Utils::formatApiResponse(
                [
                    'id' => (int) $updated['id'],
                    'imageUrl' => $updated['image_url'],
                    'displayOrder' => (int) $updated['display_order'],
                    'isActive' => (bool) $updated['is_active']
                ],
                'Hero image updated successfully'
            );
        } catch (\Throwable $e) {
            log_message('error', 'Error updating hero image: ' . $e->getMessage());
            return Utils::formatApiResponse(
                null,
                'Failed to update hero image: ' . $e->getMessage(),
                ResponseInterface::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * Delete hero image
     * DELETE /api/admin/hero-images/:id
     */
    public function delete($id = null)
    {
        $user = Utils::getAuthenticatedUser();
        if (!is_array($user) || !isset($user['role_id'])) {
            return Utils::formatApiResponse(
                null,
                'Unauthorized',
                ResponseInterface::HTTP_UNAUTHORIZED
            );
        }

        if (!Utils::checkPermission($user['role_id'], 'Hero Images', 'DELETE')) {
            return Utils::formatApiResponse(
                null,
                'You do not have permission to delete hero images',
                ResponseInterface::HTTP_FORBIDDEN
            );
        }

        if (!$id) {
            return Utils::formatApiResponse(
                null,
                'Hero image ID required',
                ResponseInterface::HTTP_BAD_REQUEST
            );
        }

        try {
            $image = $this->heroImageModel->find($id);
            if (!$image) {
                return Utils::formatApiResponse(
                    null,
                    'Hero image not found',
                    ResponseInterface::HTTP_NOT_FOUND
                );
            }

            // Delete image file
            $imagePath = FCPATH . $image['image_url'];
            if (file_exists($imagePath)) {
                unlink($imagePath);
            }

            $this->heroImageModel->delete($id);

            return Utils::formatApiResponse(
                null,
                'Hero image deleted successfully'
            );
        } catch (\Throwable $e) {
            log_message('error', 'Error deleting hero image: ' . $e->getMessage());
            return Utils::formatApiResponse(
                null,
                'Failed to delete hero image',
                ResponseInterface::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * Toggle hero image status
     * PATCH /api/admin/hero-images/:id/status
     */
    public function toggleStatus($id = null)
    {
        $user = Utils::getAuthenticatedUser();
        if (!is_array($user) || !isset($user['role_id'])) {
            return Utils::formatApiResponse(
                null,
                'Unauthorized',
                ResponseInterface::HTTP_UNAUTHORIZED
            );
        }

        if (!Utils::checkPermission($user['role_id'], 'Hero Images', 'UPDATE')) {
            return Utils::formatApiResponse(
                null,
                'You do not have permission to update hero images',
                ResponseInterface::HTTP_FORBIDDEN
            );
        }

        if (!$id) {
            return Utils::formatApiResponse(
                null,
                'Hero image ID required',
                ResponseInterface::HTTP_BAD_REQUEST
            );
        }

        try {
            $image = $this->heroImageModel->find($id);
            if (!$image) {
                return Utils::formatApiResponse(
                    null,
                    'Hero image not found',
                    ResponseInterface::HTTP_NOT_FOUND
                );
            }

            $newStatus = $image['is_active'] ? 0 : 1;
            $this->heroImageModel->update($id, ['is_active' => $newStatus]);

            return Utils::formatApiResponse(
                ['isActive' => (bool) $newStatus],
                'Hero image status updated successfully'
            );
        } catch (\Throwable $e) {
            log_message('error', 'Error toggling hero image status: ' . $e->getMessage());
            return Utils::formatApiResponse(
                null,
                'Failed to update hero image status',
                ResponseInterface::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }
}
