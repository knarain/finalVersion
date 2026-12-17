<?php
// Merge only this group into the active production app/Config/Routes.php.
// Do not replace the rest of the live routes file.
$routes->group('api', ['namespace' => 'App\\Controllers\\Api'], function ($routes) {
    $routes->get('homepage-images', 'HomepageImages::index');
    $routes->get('admin/homepage-images', 'HomepageImages::adminIndex');
    $routes->put('admin/homepage-images', 'HomepageImages::update');
});
