<?php

return [
    // Matches the installed MediaLibrary default; below Livewire's default 12 MiB temporary limit.
    'max_file_kb' => 10240,
    'mime_extensions' => [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
    ],
];
