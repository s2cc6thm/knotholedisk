<?php

declare(strict_types=1);

if (!class_exists('Alibaba')) {
    class Alibaba
    {
        public static function Storage(string $domain): mixed
        {
            return null;
        }
    }
}

if (!class_exists('SaeStorage')) {
    class SaeStorage
    {
        public function fileExists(string $domain, string $filename): bool
        {
            return false;
        }

        public function read(string $domain, string $filename): string|false
        {
            return false;
        }

        public function upload(string $domain, string $destFileName, string $srcFileName, array $attr = [], bool $compress = false): string|false
        {
            return false;
        }

        public function getAttr(string $domain, string $filename, array $attrKey = []): array|false
        {
            return false;
        }

        public function delete(string $domain, string $filename): bool
        {
            return false;
        }

        public function errmsg(): string
        {
            return '';
        }
    }
}
