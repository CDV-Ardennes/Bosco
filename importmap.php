<?php
declare(strict_types=1);

/**
 * Returns the importmap for this application.
 *
 * - "path" is a path inside the asset mapper system. Use the
 *     "debug:asset-map" command to see the full list of paths.
 *
 * - "entrypoint" (JavaScript only) set to true for any module that will
 *     be used as an "entrypoint" (and passed to the importmap() Twig function).
 *
 * The "importmap:require" command can be used to add new entries to this file.
 */
return [
    'app' => [
        'path' => './assets/app.js',
        'entrypoint' => true,
    ],
    '@hotwired/stimulus' => [
        'version' => '3.2.2',
    ],
    '@symfony/stimulus-bundle' => [
        'path' => './vendor/symfony/stimulus-bundle/assets/dist/loader.js',
    ],
    'idiomorph' => [
        'version' => '0.8.0',
    ],
    'marked' => [
        'version' => '18.4.1',
    ],
    'dompurify' => [
        'version' => '3.5.1',
    ],
    'driver.js' => [
        'version' => '1.14.0',
    ],
    'driver.js/dist/driver.css' => [
        'version' => '1.14.0',
        'type' => 'css',
    ],
    // The legacy build: PDF.js supports Safari with this build only (ADR 0037). assets/pdfjs/ has the same version.
    'pdfjs-dist/legacy/build/pdf.mjs' => [
        'version' => '6.5.438',
    ],
    'pdfjs-dist/legacy/build/pdf.worker.mjs' => [
        'version' => '6.5.438',
    ],
];
