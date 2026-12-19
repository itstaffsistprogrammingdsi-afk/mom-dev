<?php

$maxKb = (int) env('ATTACHMENT_MAX_KB', 20480);
$audioMaxKb = (int) env('ATTACHMENT_AUDIO_MAX_KB', $maxKb);

return [
    'max_kb' => $maxKb,
    'max_files' => (int) env('ATTACHMENT_MAX_FILES', 10),

    'categories' => [
        'audio' => [
            'max_kb' => $audioMaxKb,
            'extensions' => ['mp3', 'm4a', 'wav', 'ogg', 'oga', 'aac', 'flac', 'opus', 'webm'],
            'mimes' => [
                'audio/mpeg', 'audio/mp3', 'audio/mp4', 'audio/x-m4a', 'audio/m4a',
                'audio/wav', 'audio/x-wav', 'audio/wave', 'audio/vnd.wave',
                'audio/ogg', 'application/ogg', 'video/ogg',
                'audio/aac', 'audio/x-aac', 'audio/flac', 'audio/x-flac',
                'audio/opus', 'audio/webm', 'video/webm',
            ],
        ],
        'image' => [
            'max_kb' => $maxKb,
            'extensions' => ['jpg', 'jpeg', 'png', 'webp', 'gif'],
            'mimes' => ['image/jpeg', 'image/png', 'image/webp', 'image/gif'],
        ],
        'pdf' => [
            'max_kb' => $maxKb,
            'extensions' => ['pdf'],
            'mimes' => ['application/pdf'],
        ],
        'office' => [
            'max_kb' => $maxKb,
            'extensions' => ['doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp'],
            'mimes' => [
                'application/msword',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/vnd.ms-excel',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/vnd.ms-powerpoint',
                'application/vnd.openxmlformats-officedocument.presentationml.presentation',
                'application/vnd.oasis.opendocument.text',
                'application/vnd.oasis.opendocument.spreadsheet',
                'application/vnd.oasis.opendocument.presentation',
                'application/zip',
            ],
        ],
        'document' => [
            'max_kb' => $maxKb,
            'extensions' => ['txt', 'csv', 'rtf', 'md'],
            'mimes' => ['text/plain', 'text/csv', 'text/markdown', 'application/rtf', 'text/rtf', 'application/csv'],
        ],
        'other' => [
            'max_kb' => $maxKb,
            'extensions' => ['zip'],
            'mimes' => ['application/zip', 'application/x-zip-compressed'],
        ],
    ],
];
