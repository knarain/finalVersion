<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */

// ========================================
// ADMIN AUTH ROUTES
// ========================================
$routes->group('api', ['namespace' => 'App\\Controllers\\Api'], function($routes) {
    $routes->post('admin/login', 'Admin::login');
    $routes->post('admin/logout', 'Admin::logout');
    $routes->get('admin/captcha', 'Admin::captcha');
    $routes->get('admin/profile-settings', 'Admin::profileSettings');
    $routes->put('admin/profile-update', 'Admin::profileUpdate');
    $routes->post('admin/change-password', 'Admin::changePassword');
    $routes->post('admin/2fa/enable', 'Admin::enable2FA');
    $routes->post('admin/2fa/disable', 'Admin::disable2FA');
    $routes->get('dashboard/analytics', 'DashboardController::analytics');
});

// ========================================
// ACTION LOGS ROUTES
// ========================================
$routes->group('api', ['namespace' => 'App\\Controllers\\Api'], function($routes) {
    $routes->get('action-logs', 'ActionLogController::getLogs');
    $routes->get('action-logs/admin/(:num)', 'ActionLogController::getLogsByAdmin/$1');
    $routes->get('action-logs/action/(:any)', 'ActionLogController::getLogsByAction/$1');
    $routes->get('action-logs/date-range', 'ActionLogController::getLogsByDateRange');
});

// ========================================
// PERMISSION MANAGEMENT ROUTES (STAFF FILTER + CONTROLLER CHECKS)
// ========================================
$routes->group('api', ['namespace' => 'App\\Controllers\\Api'], function($routes) {
    $routes->post('permissions/assign', 'PermissionController::assign');
    $routes->post('permissions/assign-bulk', 'PermissionController::assignBulk');
    $routes->post('permissions/check', 'PermissionController::checkPermission');
    $routes->get('permissions', 'PermissionController::index');
    $routes->get('permissions/role/(:num)', 'PermissionController::getRolePermissions/$1');
    $routes->get('permissions/menu/(:num)', 'PermissionController::getMenuStructure/$1');
    $routes->delete('permissions/(:num)/(:num)/(:num)', 'PermissionController::removePermission/$1/$2/$3');
});

// ========================================
// ROLE MANAGEMENT ROUTES (STAFF FILTER + CONTROLLER CHECKS)
// ========================================
$routes->group('api', ['namespace' => 'App\\Controllers\\Api'], function($routes) {
    $routes->get('roles/status/active', 'RoleController::getActiveRoles');
    $routes->get('roles', 'RoleController::index');
    $routes->post('roles', 'RoleController::create');
    $routes->patch('roles/(:num)/toggle-status', 'RoleController::toggleStatus/$1');
    $routes->put('roles/(:num)', 'RoleController::update/$1');
    $routes->delete('roles/(:num)', 'RoleController::delete/$1');
    $routes->get('roles/(:num)', 'RoleController::show/$1');
});

// ========================================
// USER MANAGEMENT ROUTES (STAFF FILTER + CONTROLLER CHECKS)
// ========================================
$routes->group('api', ['namespace' => 'App\\Controllers\\Api'], function($routes) {
    $routes->get('users/status/active', 'UserController::getActiveUsers');
    $routes->get('users', 'UserController::index');
    $routes->post('users', 'UserController::create');
    $routes->post('users/(:num)/change-password', 'UserController::changePassword/$1');
    $routes->post('users/(:num)/reset-password', 'UserController::resetPassword/$1');
    $routes->patch('users/(:num)/assign-role', 'UserController::assignRole/$1');
    $routes->patch('users/(:num)/toggle-status', 'UserController::toggleStatus/$1');
    $routes->put('users/(:num)', 'UserController::update/$1');
    $routes->delete('users/(:num)', 'UserController::delete/$1');
    $routes->get('users/(:num)', 'UserController::show/$1');
});

// ========================================
// ADMIN CONTENT ROUTES (STAFF FILTER + CONTROLLER CHECKS)
// ========================================
$routes->group('api', ['namespace' => 'App\\Controllers\\Api'], function($routes) {
    $routes->get('admin/enquiries', 'Enquiries::index');
    $routes->post('admin/enquiries', 'Enquiries::store');
    
    $routes->get('admin/albums', 'AlbumsAdmin::index');
    $routes->get('admin/albums/(:num)', 'AlbumsAdmin::show/$1');
    $routes->post('admin/albums', 'AlbumsAdmin::create');
    $routes->put('admin/albums/(:num)', 'AlbumsAdmin::edit/$1');
    $routes->delete('admin/albums/(:num)', 'AlbumsAdmin::delete/$1');
    $routes->patch('admin/albums/(:num)/status', 'AlbumsAdmin::toggleStatus/$1');
    $routes->patch('admin/albums/(:num)/lock', 'AlbumsAdmin::toggleLock/$1');
    $routes->get('admin/albums/(:num)/qr', 'AlbumsAdmin::downloadQR/$1');
    $routes->post('admin/albums/(:num)/images', 'AlbumsAdmin::uploadImages/$1');
    $routes->delete('admin/images/(:num)', 'AlbumsAdmin::deleteImage/$1');
    $routes->get('admin/albums/(:num)/images', 'AlbumsAdmin::images/$1');
    
    $routes->get('admin/categories', 'AlbumsAdmin::categories');
    $routes->post('admin/categories', 'AlbumsAdmin::storeCategory');
    $routes->delete('admin/categories/(:num)', 'AlbumsAdmin::deleteCategory/$1');
    
    $routes->post('admin/album-credentials', 'AlbumAuthController::addCredential');
    $routes->get('admin/album-credentials', 'AlbumAuthController::listCredentials');
    $routes->get('admin/album-credentials/(:num)', 'AlbumAuthController::listCredentials/$1');
    $routes->delete('admin/album-credentials/(:num)', 'AlbumAuthController::deleteCredential/$1');
    $routes->patch('admin/album-credentials/(:num)/status', 'AlbumAuthController::toggleCredentialStatus/$1');
    
    $routes->get('tasks', 'TaskController::index');
    $routes->post('tasks', 'TaskController::create');
    $routes->put('tasks/(:num)', 'TaskController::update/$1');
    $routes->delete('tasks/(:num)', 'TaskController::delete/$1');
    
    $routes->get('admin/packages', 'PackageController::adminIndex');
    $routes->post('admin/packages', 'PackageController::create');
    $routes->put('admin/packages/(:num)', 'PackageController::update/$1');
    $routes->patch('admin/packages/(:num)/status', 'PackageController::toggleStatus/$1');
    $routes->delete('admin/packages/(:num)', 'PackageController::delete/$1');
});

// ========================================
// PUBLIC ROUTES (NO PERMISSION FILTER)
// ========================================
$routes->group('api', ['namespace' => 'App\\Controllers\\Api'], function($routes) {
    $routes->get('enquiries', 'Enquiries::index');
    $routes->post('enquiries', 'Enquiries::store');
    $routes->get('categories', 'AlbumsAdmin::categories');
    $routes->get('albums/category/(:num)', 'Albums::byCategory/$1');
    $routes->get('albums/code/(:alphanum)/images', 'Albums::imagesByCode/$1');
    $routes->post('albums/code/(:alphanum)/authenticate', 'Albums::authenticateByCode/$1');
    $routes->get('albums/(:num)/images', 'Albums::images/$1');
    $routes->post('albums/(:num)/authenticate', 'AlbumAuthController::authenticate/$1');
    $routes->get('albums/(:num)/verify-token', 'AlbumAuthController::verifyToken/$1');
    
    $routes->get('packages', 'PackageController::index');
});

$routes->get('/', 'Home::index');

// Optional homepage placement module. Existing hero image upload routes are unchanged.
$routes->group('api', ['namespace' => 'App\\Controllers\\Api'], function($routes) {
    $routes->get('homepage-images', 'HomepageImages::index');
    $routes->get('admin/homepage-images', 'HomepageImages::adminIndex');
    $routes->put('admin/homepage-images', 'HomepageImages::update');
});

// Restore the original image library routes; merge only this block on staging.
$routes->group('api', ['namespace' => 'App\\Controllers\\Api'], function($routes) {
    $routes->get('hero-images', 'HeroImages::index');
    $routes->get('admin/hero-images', 'HeroImages::adminIndex');
    $routes->get('admin/hero-images/(:num)', 'HeroImages::show/$1');
    $routes->post('admin/hero-images', 'HeroImages::create');
    $routes->put('admin/hero-images/(:num)', 'HeroImages::update/$1');
    $routes->delete('admin/hero-images/(:num)', 'HeroImages::delete/$1');
    $routes->patch('admin/hero-images/(:num)/status', 'HeroImages::toggleStatus/$1');
});

$routes->group('api', ['namespace' => 'App\\Controllers\\Api'], function($routes) {
    $routes->get('gallery-preferences', 'AlbumGallerySettings::index');
    $routes->get('admin/gallery-preferences', 'AlbumGallerySettings::adminIndex');
    $routes->put('admin/gallery-preferences', 'AlbumGallerySettings::update');
});

// Existing staging album features, guarded by the Phase 0 policy and album token checks.
$routes->group('api', ['namespace' => 'App\Controllers\Api'], function ($routes) {
    $routes->get('albums/all', 'Albums::all');
    $routes->patch('admin/albums/(:num)/download', 'AlbumsAdmin::toggleDownload/$1');
    $routes->post('albums/(:num)/favorites', 'Albums::addFavorite/$1');
    $routes->delete('albums/(:num)/favorites', 'Albums::removeFavorite/$1');
    $routes->get('albums/(:num)/favorites', 'Albums::getFavorites/$1');
    $routes->get('albums/(:num)/comments', 'AlbumComments::index/$1');
    $routes->post('albums/comments', 'AlbumComments::create');
    $routes->delete('albums/comments/(:num)', 'AlbumComments::delete/$1');
    $routes->get('images/download/(:num)/(:alpha)', 'ImageDownloadController::download/$1/$2');
});

// Private business records: controller enforces named Phase 0 capabilities on every operation.
$routes->group('api/admin/business', ['namespace'=>'App\Controllers\Api'], function($routes) {
    $routes->get('capabilities','Business::capabilities');
    $routes->get('workspace','Business::workspace');
    $routes->get('settings','Business::settings');
    $routes->put('settings','Business::saveSettings');
    $routes->post('logo','Business::logo');
    $routes->post('clients','Business::saveClient');
    $routes->put('clients/(:num)','Business::saveClient/$1');
    $routes->post('events','Business::saveEvent');
    $routes->put('events/(:num)','Business::saveEvent/$1');
    $routes->put('events/(:num)/sessions','Business::sessions/$1');
    $routes->put('events/(:num)/albums','Business::albums/$1');
    $routes->get('events/(:num)/balance','Business::eventBalance/$1');
    $routes->post('quotes','Business::quote');
    $routes->post('invoices','Business::invoice');
    $routes->get('documents/(:num)','Business::document/$1');
    $routes->get('documents/(:num)/pdf','Business::pdf/$1');
    $routes->put('documents/(:num)','Business::edit/$1');
    $routes->post('documents/(:num)/issue','Business::issue/$1');
    $routes->post('documents/(:num)/accept','Business::accept/$1');
    $routes->post('payments','Business::payment');
    $routes->post('payments/(:num)/allocate','Business::allocate/$1');
    $routes->post('payments/(:num)/receipt','Business::receipt/$1');
});
