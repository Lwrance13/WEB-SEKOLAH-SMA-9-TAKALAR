<?php

return [
    'disks' => [
        // Berkas privat tidak dilayani langsung melalui URL /storage.
        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => false,
        ],
    ],
];