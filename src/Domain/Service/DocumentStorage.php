<?php
declare(strict_types=1);

namespace App\Domain\Service;

/**
 * Stores the usage guides of the equipment (ADR 0037). The paths come from Equipment: they start with the id of the
 * association and of the equipment, so that deleting an equipment deletes one directory.
 */
interface DocumentStorage
{
    public function store(string $path, string $contents): void;

    /**
     * @return resource
     *
     * @throws \RuntimeException when the document cannot be read
     */
    public function read(string $path): mixed;

    public function delete(string $path): void;

    public function deleteDirectory(string $path): void;
}
