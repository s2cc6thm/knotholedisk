<?php

declare(strict_types=1);

namespace KnotholeDisk\Storage;

interface StorageInterface
{
    public function getClient(): mixed;

    public function errmsg(): ?string;

    public function exists(string $name): bool;

    public function get(string $name): string|false;

    public function downfile(string $name, mixed $range = false): bool;

    public function upload(string $name, string $tmpfile, ?string $contentType = null): bool;

    public function savefile(string $name, string $tmpfile, ?string $contentType = null): bool;

    public function getinfo(string $name): array|false;

    public function delete(string $name): bool;

    public function getUploadParam(string $name, string $filename, int $maxFileSize = 0): array|false;

    public function getDownUrl(string $name, string $filename, ?string $contentType = null): string|false;
}
