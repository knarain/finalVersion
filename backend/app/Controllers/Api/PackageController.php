<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\Utils;
use App\Models\PackageModel;
use App\Helpers\ActionLogHelper;

class PackageController extends BaseController
{
    protected $packageModel;

    public function __construct()
    {
        $this->packageModel = new PackageModel();
    }

    public function index()
    {
        try {
            $packages = $this->packageModel->where('is_active', 1)->findAll();
            return Utils::formatApiResponse(['data' => $packages], 'Packages fetched successfully');
        } catch (\Exception $e) {
            return Utils::formatApiResponse(null, 'Error: ' . $e->getMessage(), 500);
        }
    }

    public function adminIndex()
    {
        if ($denied=\App\Libraries\StaffAccess::deny('Packages','READ')) return $denied;
        try {
            $packages = $this->packageModel->findAll();
            return Utils::formatApiResponse(['data' => $packages], 'Packages fetched successfully');
        } catch (\Exception $e) {
            return Utils::formatApiResponse(null, 'Error: ' . $e->getMessage(), 500);
        }
    }

    public function create()
    {
        if ($denied=\App\Libraries\StaffAccess::deny('Packages','CREATE')) return $denied;
        try {
            $payload = $this->request->getJSON(true);
            if (!is_array($payload)) return Utils::formatApiResponse(null,'Invalid JSON request.',400);
            if (array_key_exists('price',$payload) && (!is_scalar($payload['price']) || is_bool($payload['price']) || !preg_match('/^[0-9]{1,8}(?:\\.[0-9]{1,2})?$/D',(string)$payload['price']))) return Utils::formatApiResponse(null,'Price must be a non-negative amount with at most two decimal places.',422);

            if (empty($payload['category']) || empty($payload['name']) || !isset($payload['price'])) {
                return Utils::formatApiResponse(null, 'category, name, and price are required', 400);
            }

            $data = [
                'category' => $payload['category'],
                'name' => $payload['name'],
                'price' => $payload['price'],
                'features' => json_encode($payload['features'] ?? []),
                'is_active' => $payload['is_active'] ?? 1,
            ];

            $this->packageModel->insert($data);
            $packageId = $this->packageModel->insertID();

            ActionLogHelper::logAction(
                'Package Created',
                'Package "' . $payload['name'] . '" created with price ' . $payload['price'],
                'Package',
                $packageId
            );

            return Utils::formatApiResponse(null, 'Package created successfully');
        } catch (\Exception $e) {
            return Utils::formatApiResponse(null, 'Error: ' . $e->getMessage(), 500);
        }
    }

    public function update($id)
    {
        if ($denied=\App\Libraries\StaffAccess::deny('Packages','UPDATE')) return $denied;
        try {
            $payload = $this->request->getJSON(true);
            if (!is_array($payload)) return Utils::formatApiResponse(null,'Invalid JSON request.',400);
            if (array_key_exists('price',$payload) && (!is_scalar($payload['price']) || is_bool($payload['price']) || !preg_match('/^[0-9]{1,8}(?:\\.[0-9]{1,2})?$/D',(string)$payload['price']))) return Utils::formatApiResponse(null,'Price must be a non-negative amount with at most two decimal places.',422);

            $package = $this->packageModel->find($id);
            if (!$package) {
                return Utils::formatApiResponse(null, 'Package not found', 404);
            }

            $data = [];
            if (isset($payload['category'])) $data['category'] = $payload['category'];
            if (isset($payload['name'])) $data['name'] = $payload['name'];
            if (isset($payload['price'])) $data['price'] = $payload['price'];
            if (isset($payload['features'])) $data['features'] = json_encode($payload['features']);
            if (isset($payload['is_active'])) $data['is_active'] = $payload['is_active'];

            ActionLogHelper::logAction(
                'Package Updated',
                'Package "' . ($payload['name'] ?? $package['name']) . '" updated',
                'Package',
                $id
            );

            $this->packageModel->update($id, $data);
            return Utils::formatApiResponse(null, 'Package updated successfully');
        } catch (\Exception $e) {
            return Utils::formatApiResponse(null, 'Error: ' . $e->getMessage(), 500);
        }
    }

    public function delete($id)
    {
        if ($denied=\App\Libraries\StaffAccess::deny('Packages','DELETE')) return $denied;
        try {
            $package = $this->packageModel->find($id);
            if (!$package) {
                return Utils::formatApiResponse(null, 'Package not found', 404);
            }

            ActionLogHelper::logAction(
                'Package Deleted',
                'Package "' . $package['name'] . '" deleted',
                'Package',
                $id
            );

            $this->packageModel->delete($id);
            return Utils::formatApiResponse(null, 'Package deleted successfully');
        } catch (\Exception $e) {
            return Utils::formatApiResponse(null, 'Error: ' . $e->getMessage(), 500);
        }
    }

    public function toggleStatus($id)
    {
        if ($denied=\App\Libraries\StaffAccess::deny('Packages','UPDATE')) return $denied;
        try {
            $package = $this->packageModel->find($id);
            if (!$package) {
                return Utils::formatApiResponse(null, 'Package not found', 404);
            }

            $newStatus = $package['is_active'] ? 0 : 1;

            ActionLogHelper::logAction(
                'Package Status Toggled',
                'Package "' . $package['name'] . '" status changed to ' . ($newStatus ? 'Active' : 'Inactive'),
                'Package',
                $id
            );

            $this->packageModel->update($id, ['is_active' => $newStatus]);
            return Utils::formatApiResponse(null, 'Package status updated successfully');
        } catch (\Exception $e) {
            return Utils::formatApiResponse(null, 'Error: ' . $e->getMessage(), 500);
        }
    }
}
