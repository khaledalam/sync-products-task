<?php

return [
    'enabled' => (bool) env('PRODUCTSYNC_ENABLED', true),
    'source' => env('PRODUCTSYNC_SOURCE', 'fakestore'),
    'url'    => env('PRODUCTSYNC_URL', 'https://fakestoreapi.com/products'),
    'chunk'  => (int) env('PRODUCTSYNC_CHUNK', 10),
    'queues' => [
        'products' => env('PRODUCTSYNC_QUEUE_PRODUCTS', 'product-sync'),
        'images'   => env('PRODUCTSYNC_QUEUE_IMAGES', 'media-downloads'),
        'mail'     => env('PRODUCTSYNC_QUEUE_MAIL', 'notifications'),
    ],
    'admin_email' => env('PRODUCTSYNC_ADMIN_EMAIL', env('MAIL_FROM_ADDRESS', 'khaledalam.net@gmail.com')),
    'enable_schedule' => (bool) env('PRODUCTSYNC_ENABLE_SCHEDULE', true),
    'rate_limit' => env('PRODUCTSYNC_RATE_LIMIT_ATTEMPTS_PER_MINUTE', -1),

];
