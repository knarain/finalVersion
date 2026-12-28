<?php
namespace Config;
use CodeIgniter\Config\BaseConfig;

class StaffSecurity extends BaseConfig
{
    // Configure staffsecurity.sessionKey in the server environment; never commit it.
    public string $sessionKey = '';
    public int $sessionTtl = 28800;
    public int $challengeTtl = 600;
    // Public website origin used by the existing QR flow, not an API origin.
    public string $siteURL = '';
    // Capability -> existing module slug. Display names and numeric IDs are not authority.
    public array $moduleSlugs = [
        'Dashboard' => 'dashboard',
        'Users' => 'user-list',
        'Roles' => 'user-roles',
        'Albums' => 'albums',
        'Categories' => 'categories',
        'Enquiries' => 'enquiries',
        'Tasks' => 'tasks',
        'Packages' => 'packages',
        'Action Logs' => 'logs',
        'Hero Images' => 'hero-images',
    ];
    // Staging has no dedicated Hero Images grant. Do not borrow another module's grants.
    public array $ownerOnlyModules = ['Hero Images'];
}
