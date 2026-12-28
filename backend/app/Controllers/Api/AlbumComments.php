<?php
namespace App\Controllers\Api;

use App\Libraries\{AlbumGuestAccess, StaffAccess, Utils};
use App\Models\{AlbumModel, AlbumCommentModel};
use CodeIgniter\RESTful\ResourceController;

class AlbumComments extends ResourceController
{
    protected $modelName = AlbumCommentModel::class;
    protected $format = 'json';

    public function index($albumId = null)
    {
        $album = (new AlbumModel())->find((int) $albumId);
        if ($denied = AlbumGuestAccess::deny($album, $this->request)) return $denied;
        // Public responses never disclose a guest's contact address.
        $comments = $this->model->select('id, album_id, user_name, comment, created_at')
            ->where('album_id', $albumId)->where('is_approved', 1)->orderBy('created_at', 'DESC')->findAll();
        return $this->respond(['status' => 'success', 'results' => $comments]);
    }

    public function create()
    {
        $data = $this->request->getJSON(true) ?? [];
        $rules = ['album_id'=>'required|is_natural_no_zero', 'user_name'=>'required|min_length[2]|max_length[100]',
            'user_email'=>'required|valid_email|max_length[255]', 'comment'=>'required|min_length[3]|max_length[1000]'];
        $validation = service('validation');
        $validation->setRules($rules);
        if (!$validation->run($data)) return $this->fail($validation->getErrors(), 400);
        $album = (new AlbumModel())->find((int) $data['album_id']);
        if ($denied = AlbumGuestAccess::deny($album, $this->request)) return $denied;
        $id = $this->model->insert(['album_id'=>(int)$data['album_id'], 'user_name'=>strip_tags($data['user_name']),
            'user_email'=>$data['user_email'], 'comment'=>strip_tags($data['comment']), 'is_approved'=>1]);
        if (!$id) return $this->failServerError('Failed to add comment');
        return $this->respondCreated(['status'=>'success', 'message'=>'Comment added successfully', 'results'=>['id'=>$id]]);
    }

    public function delete($id = null)
    {
        if ($denied = StaffAccess::deny('Albums', 'DELETE')) return $denied;
        if (!$id || !$this->model->find($id)) return $this->failNotFound('Comment not found');
        if (!$this->model->delete($id)) return $this->failServerError('Failed to delete comment');
        return $this->respondDeleted(['status'=>'success', 'message'=>'Comment deleted successfully']);
    }
}
