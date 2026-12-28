<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\Utils;
use App\Models\TaskModel;
use App\Helpers\EmailHelper;
use App\Helpers\ActionLogHelper;

class TaskController extends BaseController
{
    protected $taskModel;

    public function __construct()
    {
        $this->taskModel = new TaskModel();
    }

    public function index()
    {
        if ($denied=\App\Libraries\StaffAccess::deny('Tasks','READ')) return $denied;
        try {
            $tasks = $this->taskModel->orderBy('date', 'DESC')->findAll();
            return Utils::formatApiResponse(['data' => $tasks], 'Tasks fetched successfully');
        } catch (\Exception $e) {
            return Utils::formatApiResponse(null, 'Error: ' . $e->getMessage(), 500);
        }
    }

    public function create()
    {
        if ($denied=\App\Libraries\StaffAccess::deny('Tasks','CREATE')) return $denied;
        try {
            $payload = $this->request->getJSON(true);

            if (empty($payload['date']) || empty($payload['task'])) {
                return Utils::formatApiResponse(null, 'date and task are required', 400);
            }

            $data = [
                'date' => $payload['date'],
                'task' => $payload['task'],
                'status' => $payload['status'] ?? 'Pending',
                'status_updated_by' => Utils::getAuthenticatedUser()['username'],
            ];

            $this->taskModel->insert($data);
            $taskId = $this->taskModel->insertID();

            ActionLogHelper::logAction(
                'Task Created',
                'Task "' . $payload['task'] . '" created',
                'Task',
                $taskId
            );

            return Utils::formatApiResponse(null, 'Task created successfully');
        } catch (\Exception $e) {
            return Utils::formatApiResponse(null, 'Error: ' . $e->getMessage(), 500);
        }
    }

    public function update($id)
    {
        if ($denied=\App\Libraries\StaffAccess::deny('Tasks','UPDATE')) return $denied;
        try {
            $payload = $this->request->getJSON(true);

            $task = $this->taskModel->find($id);
            if (!$task) {
                return Utils::formatApiResponse(null, 'Task not found', 404);
            }

            $data = [];
            if (isset($payload['date'])) $data['date'] = $payload['date'];
            if (isset($payload['task'])) $data['task'] = $payload['task'];
            if (isset($payload['status'])) $data['status'] = $payload['status'];
            $data['status_updated_by'] = Utils::getAuthenticatedUser()['username'];

            if (isset($payload['status']) && $payload['status'] !== $task['status']) {
                EmailHelper::sendTaskStatusNotification(
                    $id,
                    $task['task'],
                    $task['status'],
                    $payload['status'],
                    Utils::getAuthenticatedUser()['username']
                );

                ActionLogHelper::logAction(
                    'Task Status Changed',
                    'Task status changed from "' . $task['status'] . '" to "' . $payload['status'] . '"',
                    'Task',
                    $id
                );
            }

            $this->taskModel->update($id, $data);
            return Utils::formatApiResponse(null, 'Task updated successfully');
        } catch (\Exception $e) {
            return Utils::formatApiResponse(null, 'Error: ' . $e->getMessage(), 500);
        }
    }

    public function delete($id)
    {
        if ($denied=\App\Libraries\StaffAccess::deny('Tasks','DELETE')) return $denied;
        try {
            $task = $this->taskModel->find($id);
            if (!$task) {
                return Utils::formatApiResponse(null, 'Task not found', 404);
            }

            ActionLogHelper::logAction(
                'Task Deleted',
                'Task "' . $task['task'] . '" deleted',
                'Task',
                $id
            );

            $this->taskModel->delete($id);
            return Utils::formatApiResponse(null, 'Task deleted successfully');
        } catch (\Exception $e) {
            return Utils::formatApiResponse(null, 'Error: ' . $e->getMessage(), 500);
        }
    }
}
