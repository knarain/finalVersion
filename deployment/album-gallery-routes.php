<?php
// Merge only these new preference routes into the active server Routes.php.
// Keep the existing album image route pointing to Albums::imagesByCode.
$routes->group('api', ['namespace' => 'App\\Controllers\\Api'], function ($routes) {
    $routes->get('gallery-preferences', 'AlbumGallerySettings::index');
    $routes->get('admin/gallery-preferences', 'AlbumGallerySettings::adminIndex');
    $routes->put('admin/gallery-preferences', 'AlbumGallerySettings::update');
});
