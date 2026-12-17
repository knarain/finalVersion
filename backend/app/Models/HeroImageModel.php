<?php

namespace App\Models;

use CodeIgniter\Model;

class HeroImageModel extends Model
{
    protected $table = 'hero_images';
    protected $primaryKey = 'id';
    protected $allowedFields = ['image_url', 'display_order', 'is_active'];
    protected $useTimestamps = true;
    protected $createdField = 'created_at';
    protected $updatedField = 'updated_at';

    protected $validationRules = [
        'image_url' => 'required|max_length[500]',
        'display_order' => 'permit_empty|integer',
        'is_active' => 'permit_empty|in_list[0,1]'
    ];

    protected $validationMessages = [
        'image_url' => [
            'required' => 'Image URL is required',
            'max_length' => 'Image URL cannot exceed 500 characters'
        ]
    ];

    /**
     * Get all active hero images ordered by display_order
     */
    public function getActiveImages()
    {
        return $this->where('is_active', 1)
                    ->orderBy('display_order', 'ASC')
                    ->orderBy('id', 'ASC')
                    ->findAll();
    }

    /**
     * Get next available display order
     */
    public function getNextDisplayOrder()
    {
        $result = $this->selectMax('display_order')->first();
        return ($result['display_order'] ?? 0) + 1;
    }
}
