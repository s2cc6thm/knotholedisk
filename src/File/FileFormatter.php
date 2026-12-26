<?php

declare(strict_types=1);

namespace KnotholeDisk\File;

final class FileFormatter
{
    private const MIME_MAP = [
        'ai' => 'application/postscript',
        'eps' => 'application/postscript',
        'exe' => 'application/octet-stream',
        'doc' => 'application/vnd.ms-word',
        'xls' => 'application/vnd.ms-excel',
        'ppt' => 'application/vnd.ms-powerpoint',
        'pps' => 'application/vnd.ms-powerpoint',
        'pdf' => 'application/pdf',
        'xml' => 'application/xml',
        'odt' => 'application/vnd.oasis.opendocument.text',
        'swf' => 'application/x-shockwave-flash',
        'gz' => 'application/x-gzip',
        'tgz' => 'application/x-gzip',
        'bz' => 'application/x-bzip2',
        'bz2' => 'application/x-bzip2',
        'tbz' => 'application/x-bzip2',
        'zip' => 'application/zip',
        'rar' => 'application/x-rar',
        'tar' => 'application/x-tar',
        '7z' => 'application/x-7z-compressed',
        'txt' => 'text/plain',
        'text' => 'text/plain',
        'log' => 'text/plain',
        'md' => 'text/markdown',
        'markdown' => 'text/markdown',
        'json' => 'application/json',
        'csv' => 'text/csv',
        'tsv' => 'text/tab-separated-values',
        'yaml' => 'text/plain',
        'yml' => 'text/plain',
        'conf' => 'text/plain',
        'config' => 'text/plain',
        'ini' => 'text/plain',
        'php' => 'text/x-php',
        'html' => 'text/html',
        'htm' => 'text/html',
        'js' => 'text/javascript',
        'css' => 'text/css',
        'rtf' => 'text/rtf',
        'rtfd' => 'text/rtfd',
        'py' => 'text/x-python',
        'java' => 'text/x-java-source',
        'rb' => 'text/x-ruby',
        'sh' => 'text/x-shellscript',
        'pl' => 'text/x-perl',
        'sql' => 'text/x-sql',
        'bmp' => 'image/x-ms-bmp',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'png' => 'image/png',
        'tif' => 'image/tiff',
        'tiff' => 'image/tiff',
        'tga' => 'image/x-targa',
        'ico' => 'image/x-icon',
        'svg' => 'image/svg+xml',
        'svgz' => 'image/x-svgz',
        'webp' => 'image/webp',
        'psd' => 'image/vnd.adobe.photoshop',
        'heic' => 'image/x-heic',
        'exif' => 'image/jpeg',
        'mp3' => 'audio/mpeg',
        'mid' => 'audio/midi',
        'ogg' => 'audio/ogg',
        'mp4a' => 'audio/mp4',
        'm4a' => 'audio/m4a',
        'wav' => 'audio/wav',
        'wma' => 'audio/x-ms-wma',
        'avi' => 'video/x-msvideo',
        'dv' => 'video/x-dv',
        'mp4' => 'video/mp4',
        'f4v' => 'video/x-flv',
        'mpeg' => 'video/mpeg',
        'mpg' => 'video/mpeg',
        'mov' => 'video/quicktime',
        'wmv' => 'video/x-ms-wmv',
        'flv' => 'video/x-flv',
        'mkv' => 'video/x-matroska',
        'ts' => 'video/mp2t',
        '3gp' => 'video/3gpp',
        '3gpp' => 'video/3gpp',
        'webm' => 'video/webm',
        'm3u8' => 'application/vnd.apple.mpegurl',
    ];

    public const MAX_TEXT_PREVIEW_BYTES = 1048576;

    private const TEXT_PREVIEW_EXTENSIONS = [
        'txt', 'text', 'log', 'md', 'markdown', 'json', 'csv', 'tsv',
        'yaml', 'yml', 'conf', 'config', 'ini', 'xml',
    ];

    private const TONE_GROUPS = [
        'image' => ['png', 'jpg', 'jpeg', 'gif', 'bmp', 'webp', 'ico', 'svg', 'svgz', 'tif', 'tiff', 'heic', 'psd', 'exif', 'pcx', 'tga', 'fpx', 'cdr', 'pcd', 'eps', 'ai', 'wmf', 'raw', 'ufo', 'jpc', 'jp2', 'jpx', 'xbm', 'wbmp', 'avif'],
        'audio' => ['mp3', 'wav', 'wma', 'ogg', 'm4a', 'flac', 'ape', 'aac', 'ra', 'cda', 'midi', 'mid', 'aif', 'au', 'voc'],
        'video' => ['mp4', 'webm', 'flv', 'f4v', 'mov', '3gp', '3gpp', 'avi', 'mpg', 'mpeg', 'wmv', 'mkv', 'ts', 'dat', 'asf', 'rm', 'rmvb', 'ram', 'divx', 'vob', 'qt', 'fli', 'flc', 'mod', 'm2t', 'swf', 'mts', 'm2ts', 'mpe', 'div', 'lavf', 'm3u8', 'm4v', 'ogm', 'ogv'],
        'text' => ['txt', 'text', 'log', 'md', 'yaml', 'yml', 'conf', 'config', 'ini'],
        'code' => ['c', 'cpp', 'cxx', 'rc', 'php', 'py', 'cs', 'h', 'htm', 'html', 'css', 'less', 'js', 'hdml', 'dtd', 'wml', 'xml', 'vbs', 'vb', 'rtx', 'xsd', 'dpr', 'sql', 'java', 'go', 'jsp', 'asp', 'aspx', 'asa', 'asax', 'pl', 'bat', 'cmd', 'rb', 'reg', 'sh', 'json', 'lua', 'r', 'mm', 'mak', 'swift', 'tpl'],
        'archive' => ['zip', '7z', 'rar', 'tgz', 'gz', 'xz', 'tar', 'jar', 'iso', 'z', 'zipx', 'cab', 'bz2', 'arj', 'lz', 'lzh'],
        'word' => ['doc', 'docx', 'xps', 'rtf', 'wps', 'odt'],
        'excel' => ['xls', 'xlsx', 'ods'],
        'pdf' => ['pdf'],
        'ppt' => ['ppt', 'pptx', 'pptm'],
        'android' => ['apk'],
        'apple' => ['ipa', 'dmg'],
        'windows' => ['exe', 'appx', 'msi'],
        'linux' => ['deb', 'rpm'],
    ];

    private const TONE_ICONS = [
        'image' => 'fa-file-image-o',
        'audio' => 'fa-file-audio-o',
        'video' => 'fa-file-video-o',
        'text' => 'fa-file-text-o',
        'code' => 'fa-file-code-o',
        'archive' => 'fa-file-archive-o',
        'word' => 'fa-file-word-o',
        'excel' => 'fa-file-excel-o',
        'pdf' => 'fa-file-pdf-o',
        'ppt' => 'fa-file-powerpoint-o',
        'android' => 'fa-android',
        'apple' => 'fa-apple',
        'windows' => 'fa-windows',
        'linux' => 'fa-linux',
        'file' => 'fa-file-o',
    ];

    public static function sizeFormat(int|float|string $size): string
    {
        $bytes = (float) $size;
        if ($bytes < 1024) {
            return (is_int($size) ? (string) $size : (string) round($bytes, 2)) . ' B';
        }
        $bytes /= 1024;
        if ($bytes < 1024) {
            return round($bytes, 2) . ' KB';
        }
        $bytes /= 1024;
        if ($bytes < 1024) {
            return round($bytes, 2) . ' MB';
        }
        $bytes /= 1024;
        if ($bytes < 1024) {
            return round($bytes, 2) . ' GB';
        }
        return round($bytes / 1024, 2) . ' TB';
    }

    public static function minetype(string $type): string
    {
        return self::MIME_MAP[strtolower(trim($type))] ?? 'application/octet-stream';
    }

    public static function fileTypeTone(string $type): string
    {
        $ext = strtolower(trim($type));
        foreach (self::TONE_GROUPS as $tone => $exts) {
            if (in_array($ext, $exts, true)) {
                return $tone;
            }
        }
        return 'file';
    }

    public static function fileTypeMeta(string $type): array
    {
        $tone = self::fileTypeTone($type);
        return [
            'tone' => $tone,
            'icon' => self::TONE_ICONS[$tone] ?? 'fa-file-o',
        ];
    }

    public static function fileToneIconHtml(string $type, string $class = 'ol-row-icon'): string
    {
        $meta = self::fileTypeMeta($type);
        return '<span class="' . $class . ' is-' . $meta['tone'] . '"><i class="fa ' . $meta['icon'] . '"></i></span>';
    }

    public static function typeToIcon(string $type, array $conf): string
    {
        $ext = strtolower(trim($type));
        if (in_array($ext, self::splitTypes((string) ($conf['type_image'] ?? '')), true)) {
            return 'fa-file-image-o';
        }
        if (in_array($ext, self::splitTypes((string) ($conf['type_audio'] ?? '')), true)) {
            return 'fa-file-audio-o';
        }
        if (in_array($ext, self::splitTypes((string) ($conf['type_video'] ?? '')), true)) {
            return 'fa-file-video-o';
        }
        return self::fileTypeMeta($ext)['icon'];
    }

    public static function isTextPreviewable(string $type): bool
    {
        return in_array(strtolower(trim($type)), self::TEXT_PREVIEW_EXTENSIONS, true);
    }

    public static function previewMime(string $type): string
    {
        return self::isTextPreviewable($type) ? 'text/plain; charset=utf-8' : self::minetype($type);
    }

    public static function isView(string $type, array $conf): bool
    {
        $ext = strtolower(trim($type));
        if ($ext === '') {
            return false;
        }
        $config = $conf;
        return in_array($ext, self::splitTypes((string) ($config['type_image'] ?? '')), true)
            || in_array($ext, self::splitTypes((string) ($config['type_audio'] ?? '')), true)
            || in_array($ext, self::splitTypes((string) ($config['type_video'] ?? '')), true)
            || self::isTextPreviewable($ext);
    }

    public static function getViewType(string $type, array $conf): string|false
    {
        $ext = strtolower(trim($type));
        if ($ext === '') {
            return false;
        }
        $config = $conf;
        if (in_array($ext, self::splitTypes((string) ($config['type_image'] ?? '')), true)) {
            return FileViewType::IMAGE->value;
        }
        if (in_array($ext, self::splitTypes((string) ($config['type_audio'] ?? '')), true)) {
            return FileViewType::AUDIO->value;
        }
        if (in_array($ext, self::splitTypes((string) ($config['type_video'] ?? '')), true)) {
            return FileViewType::VIDEO->value;
        }
        if (self::isTextPreviewable($ext)) {
            return FileViewType::TEXT->value;
        }
        if (in_array($ext, ['doc', 'docx', 'xps', 'rtf', 'wps', 'xls', 'xlsx', 'ppt', 'pptx'], true)) {
            return FileViewType::OFFICE->value;
        }
        return false;
    }

    private static function splitTypes(string $raw): array
    {
        return array_values(array_filter(explode('|', strtolower($raw)), static fn (string $v): bool => $v !== ''));
    }
}
