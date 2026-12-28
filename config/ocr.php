<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Moteur OCR utilisé pour la vérification documentaire des membres
    |--------------------------------------------------------------------------
    | Valeurs supportées : "tesseract" (local) ou "fake" (tests automatisés).
    */
    'driver' => env('OCR_DRIVER', 'tesseract'),

    'tesseract_binary' => env('OCR_TESSERACT_BINARY', 'tesseract'),

    'pdftoppm_binary' => env('OCR_PDFTOPPM_BINARY', 'pdftoppm'),

    'languages' => env('OCR_LANGUAGES', 'fra+eng'),

    'timeout_seconds' => (int) env('OCR_TIMEOUT_SECONDS', 30),

    /*
    |--------------------------------------------------------------------------
    | Stockage privé sécurisé des pièces d'identité
    |--------------------------------------------------------------------------
    */
    'disk' => env('OCR_STORAGE_DISK', 'local'),

    'max_file_size_kb' => (int) env('OCR_MAX_FILE_SIZE_KB', 5120),

    'allowed_extensions' => ['jpg', 'jpeg', 'png', 'pdf'],

    'allowed_mimes' => [
        'image/jpeg',
        'image/png',
        'application/pdf',
    ],

    /*
    |--------------------------------------------------------------------------
    | Exigence OCR lors de la création manuelle d'un membre
    |--------------------------------------------------------------------------
    | Par défaut, activée en production/développement lorsqu'un document est
    | fourni ou requis. Peut être surchargée en environnement de test isolé.
    */
    'required_on_create' => (bool) env('OCR_REQUIRED_ON_CREATE', true),
];
