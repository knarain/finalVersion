<?php namespace App\Models;

use CodeIgniter\Model;

class AlbumFavoriteModel extends Model {
    protected $table = 'album_favorites';
    protected $primaryKey = 'id';
    protected $allowedFields = ['album_id', 'image_id', 'email'];
    protected $returnType = 'array';
    protected $useTimestamps = false;
    protected $useAutoIncrement = true;
}
