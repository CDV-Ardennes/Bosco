<?php
declare(strict_types=1);

namespace App\Domain\Service;

/**
 * Stores the photos of the inventory sheets (ADR 0014) and of the defect reports (ADR 0017). The paths come from
 * InventorySheet and DefectReport: they start with the id of the association and of the equipment, so that deleting an
 * equipment or a unit deletes one directory.
 */
interface PhotoStorage
{
    /**
     * @param resource $contents
     */
    public function store(string $path, mixed $contents): void;

    /**
     * @return resource
     *
     * @throws \RuntimeException when the photo cannot be read
     */
    public function read(string $path): mixed;

    /**
     * @throws \RuntimeException when the photo cannot be read
     */
    public function mimeType(string $path): string;

    public function delete(string $path): void;

    public function deleteDirectory(string $path): void;
}
