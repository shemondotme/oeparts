<?php

/*
|--------------------------------------------------------------------------
| Media library
|--------------------------------------------------------------------------
|
| One library for every module (products, blog, pages, brands, branding,
| SEO images, documents, videos). Files live on the public disk under
| media/YYYY/MM/; the folders an admin sees are virtual (database only), so
| moving a file between folders never changes its URL.
|
| Sizes are in kilobytes. Server limits (nginx client_max_body_size, PHP
| upload_max_filesize / post_max_size) are already 1024M; larger files go
| through the chunked upload endpoint, not through one request.
|
*/

return [

    'disk' => 'public',

    'directory' => 'media',

    // kind => allowed extensions + max size (KB). The kind is derived from the
    // detected MIME type, never from what the browser claims.
    'kinds' => [
        'image' => [
            'extensions' => ['jpg', 'jpeg', 'png', 'gif', 'webp'],
            'mimes' => ['image/jpeg', 'image/png', 'image/gif', 'image/webp'],
            'max_kb' => (int) env('OE_MEDIA_MAX_IMAGE_KB', 5 * 1024),
        ],
        'document' => [
            'extensions' => ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt'],
            'mimes' => [
                'application/pdf',
                'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/vnd.ms-excel',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/octet-stream',
                'application/zip',
                'text/csv',
                'text/plain',
                'application/csv',
            ],
            'max_kb' => (int) env('OE_MEDIA_MAX_DOCUMENT_KB', 50 * 1024),
        ],
        'archive' => [
            'extensions' => ['zip'],
            'mimes' => ['application/zip', 'application/x-zip-compressed', 'application/octet-stream'],
            'max_kb' => (int) env('OE_MEDIA_MAX_DOCUMENT_KB', 50 * 1024),
        ],
        'video' => [
            'extensions' => ['mp4'],
            // Some libmagic builds report an MP4 container as application/mp4; the
            // extension allowlist plus the "ftyp" magic-byte check still gate it.
            'mimes' => ['video/mp4', 'application/mp4'],
            'max_kb' => (int) env('OE_MEDIA_MAX_VIDEO_KB', 500 * 1024),
        ],
    ],

    // Never accepted under any kind, whatever the MIME type says.
    'blocked_extensions' => [
        'php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'php8', 'pht',
        'js', 'mjs', 'html', 'htm', 'svg', 'xml', 'exe', 'dll', 'bat', 'cmd',
        'sh', 'bash', 'ps1', 'msi', 'com', 'scr', 'jar', 'htaccess', 'ini',
    ],

    // Chunked upload (large files): each piece is sent as its own request.
    'chunk' => [
        'size_kb' => 8 * 1024,
        'directory' => 'media-chunks',   // private (local) disk
        'ttl_hours' => 24,               // abandoned uploads are cleaned up after this
    ],

    // Folders created on install/update. `key` is how code finds a folder even
    // after an admin renames it; folders with a key cannot be deleted.
    // `directory` (optional) is where files uploaded into that folder (or any
    // folder below it) are stored on the disk, instead of media/YYYY/MM. Product
    // pictures stay under product-images/ because the catalog export, the
    // product_pictures logical reference and the storefront all expect them there.
    'system_folders' => [
        ['key' => 'products', 'name' => 'Products', 'directory' => 'product-images'],
        ['key' => 'blog', 'name' => 'Blog'],
        ['key' => 'pages', 'name' => 'Pages'],
        ['key' => 'brands', 'name' => 'Brands'],
        ['key' => 'branding', 'name' => 'Branding (logo & favicon)'],
        ['key' => 'seo', 'name' => 'SEO & Social'],
        ['key' => 'documents', 'name' => 'Documents'],
        ['key' => 'videos', 'name' => 'Videos'],
        ['key' => 'unsorted', 'name' => 'Unsorted'],
    ],

    'max_folder_depth' => 6,
];
