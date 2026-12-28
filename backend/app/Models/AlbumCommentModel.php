<?php

namespace App\Models;

use CodeIgniter\Model;

class AlbumCommentModel extends Model
{
    protected $table = 'album_comments';
    protected $primaryKey = 'id';
    protected $allowedFields = ['album_id', 'user_name', 'user_email', 'comment', 'is_approved'];
    protected $useTimestamps = false;
    protected $returnType = 'array';
}
