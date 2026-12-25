<?php

declare(strict_types=1);

namespace RainbowDrive\Support;

use RainbowDrive\Core\App;
use RainbowDrive\Core\Auth;
use RainbowDrive\Message\MessageService;

final class Navigation
{
    public static function build(array $conf): array
    {
        $siteTitleRaw = (string) ($conf['title'] ?? '树洞网盘');
        $titleLen = function_exists('mb_strlen') ? mb_strlen($siteTitleRaw, 'UTF-8') : strlen($siteTitleRaw);
        if ($titleLen > 2 && function_exists('mb_substr')) {
            $brandMain = mb_substr($siteTitleRaw, 0, $titleLen - 2, 'UTF-8');
            $brandAccent = mb_substr($siteTitleRaw, -2, null, 'UTF-8');
        } else {
            $brandMain = $siteTitleRaw;
            $brandAccent = '';
        }

        $isUserRoute = SitePath::isUserRoute();
        $isTourRoute = SitePath::isTourRoute();
        $isSubRoute = SitePath::isSubRoute();
        $sourcePage = isset($_GET['from']) ? (string) $_GET['from'] : '';
        $checkActive = static fn (string $names): bool => Http::checkIfActive($names) === 'active';

        $unreadMessages = 0;
        if (Auth::isUser() && App::hasDb()) {
            $messages = new MessageService(App::db(), $conf);
            $unreadMessages = $messages->unreadMessages(Auth::id());
        }

        return [
            'brandMain' => $brandMain,
            'brandAccent' => $brandAccent,
            'brandIcon' => trim((string) ($conf['site_icon'] ?? '')),
            'siteTitleRaw' => $siteTitleRaw,
            'isSubRoute' => $isSubRoute,
            'assetPrefix' => SitePath::assetPrefix(),
            'sitePrefix' => SitePath::sitePrefix(),
            'siteHome' => SitePath::siteHome(),
            'isHomePage' => SitePath::isHomePage(),
            'isHomeActive' => (!$isSubRoute && $checkActive('index')) ? 'active' : '',
            'isSquareActive' => ((!$isSubRoute && $checkActive('square')) || (!$isSubRoute && $sourcePage === 'square')) ? 'active' : '',
            'isTourActive' => ($isTourRoute || $checkActive('tour,mine')) ? 'active' : '',
            'isDiskActive' => (($isUserRoute && $checkActive('disk')) || $sourcePage === 'disk') ? 'active' : '',
            'isSharesActive' => ($isUserRoute && $checkActive('shares')) ? 'active' : '',
            'isRecycleActive' => ($isUserRoute && $checkActive('recycle')) ? 'active' : '',
            'isCenterActive' => ($isUserRoute && $checkActive('user_center,quota,profile,redeem,security,wallet,webdav,shop,delay_payment')) ? 'active' : '',
            'isInboxActive' => ($isUserRoute && $checkActive('inbox')) ? 'active' : '',
            'isAuthEntryActive' => ($isUserRoute && $checkActive('login,register')) ? 'active' : '',
            'unreadMessages' => $unreadMessages,
        ];
    }
}
