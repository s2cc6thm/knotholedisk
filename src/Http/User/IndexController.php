<?php

declare(strict_types=1);

namespace RainbowDrive\Http\User;

use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;

final class IndexController extends Controller
{
    public function handle(): Response
    {
        return Response::redirect($this->ctx->isLoggedIn() ? 'user_center.php' : 'login.php');
    }
}
