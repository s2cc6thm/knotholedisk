<?php

declare(strict_types=1);

namespace RainbowDrive\Http;

final class FileRequestParser
{
    /**
     * @return array{0: string, 1: string|null}
     */
    public static function resolve(Request $request, bool $stripExtension): array
    {
        $pwd = $request->hasQuery('pwd') && is_scalar($request->query('pwd'))
            ? (string) $request->query('pwd')
            : null;
        $hash = $request->queryString('hash');
        if ($stripExtension && $hash !== '' && str_contains($hash, '.')) {
            $hash = substr($hash, 0, (int) strpos($hash, '.'));
        }
        if ($hash !== '') {
            return [$hash, $pwd];
        }
        $path = $request->pathInfo !== '' ? $request->pathInfo : $request->uriPathAfterScript();
        $path = trim($path, '/');
        if ($path === '') {
            return ['', $pwd];
        }
        if (($slash = strpos($path, '/')) !== false) {
            $path = substr($path, 0, $slash);
        }
        if (($amp = strpos($path, '&')) !== false) {
            $pwdPart = substr($path, $amp + 1);
            $path = substr($path, 0, $amp);
            if ($pwd === null) {
                $pwd = str_starts_with($pwdPart, 'pwd=') ? substr($pwdPart, 4) : $pwdPart;
            }
        }
        $hash = str_contains($path, '.') ? substr($path, 0, (int) strpos($path, '.')) : $path;
        return [$hash, $pwd];
    }
}
