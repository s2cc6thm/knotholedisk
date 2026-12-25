<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Admin;

use RainbowDrive\Admin\Input\AdminShopInput;
use RainbowDrive\Billing\ShopProductRecord;
use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Support\Http;
use RainbowDrive\Support\Security;
use RainbowDrive\Support\View;

final class ShopController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireAdmin('login.php');
        $request = $this->ctx->request;
        $service = $this->ctx->services()->admin()->shopAdmin();
        $flash = '';
        if ($request->isPost()) {
            if (!Http::checkRefererHost() || !Security::csrfVerify()) {
                $flash = '请求已失效，请刷新页面后重试';
            } else {
                $result = $service->handlePost(AdminShopInput::fromRequest($request));
                $flash = (string) $result['msg'];
            }
        }
        return Response::html(View::htmlAdmin('admin/pages/shop', [
            'title' => '套餐管理',
            'pageCss' => ['admin-pages/common.css'],
            'flash' => $flash,
            'csrf' => Security::csrfToken(),
            'edit' => $service->findProduct($request->queryInt('edit'))?->toArray(),
            'products' => array_map(static fn (ShopProductRecord $product): array => $product->toArray(), $service->products()),
        ]));
    }
}
