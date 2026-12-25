<?php

declare(strict_types=1);

namespace RainbowDrive\Admin;

use RainbowDrive\Http\Response;
use RainbowDrive\Support\View;

final class AdminResponse
{
    public static function back(string $message): Response
    {
        return self::alert($message, '', true);
    }

    public static function redirect(string $message, string $redirect): Response
    {
        return self::alert($message, $redirect, false);
    }

    private static function alert(string $message, string $redirect, bool $back): Response
    {
        return Response::html(View::capture('admin/layout/alert', [
            'message' => $message,
            'redirect' => $redirect,
            'back' => $back,
        ]));
    }
}
