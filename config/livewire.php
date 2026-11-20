<?php

return [
    'temporary_file_upload' => [
        'disk' => 'document_uploads',
        'rules' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,docx,zip', 'max:10240'],
        'directory' => 'livewire-tmp',
        'middleware' => 'throttle:60,1',
        'preview_mimes' => [],
        'max_upload_time' => 5,
        'cleanup' => true,
    ],
];
