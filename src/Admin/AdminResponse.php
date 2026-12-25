<?php

declare(strict_types=1);

namespace RainbowDrive\Admin;

use RainbowDrive\Support\View;

final class AdminResponse
{
    public static function alertAndBack(string $message): never
    {
        self::alert($message, '', true);
    }

    public static function alertAndRedirect(string $message, string $redirect): never
    {
        self::alert($message, $redirect, false);
    }

    private static function alert(string $message, string $redirect, bool $back): never
    {
        if (!headers_sent()) {
            header('Content-Type: text/html; charset=UTF-8');
        }
        View::render('admin/layout/alert', [
            'message' => $message,
            'redirect' => $redirect,
            'back' => $back,
        ]);
        exit;
    }
}
