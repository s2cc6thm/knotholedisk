<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Admin;

use KnotholeDisk\Admin\Input\AdminShopInput;
use KnotholeDisk\Billing\ShopProductRecord;
use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\Http;
use KnotholeDisk\Support\Security;
use KnotholeDisk\Support\View;

final class ShopController extends Controller
{
    public function handle(): Response
    {
        $this->ctx->auth->requireAdmin('login.php');
        $request = $this->ctx->request;
        $service = $this->ctx->services()->admin()->shopAdmin();
        $flash = '';
        if ($request->isPost()) {
            if (!$this->ctx->csrf()->verifyRequest()) {
                $flash = '请求已失效，请刷新页面后重试';
            } else {
                $result = $service->handlePost(AdminShopInput::fromRequest($request));
                $flash = (string) $result['msg'];
            }
        }
        return Response::html(View::htmlAdminForContext($this->ctx, 'admin/pages/shop', [
            'title' => '套餐管理',
            'pageCss' => ['admin-pages/common.css'],
            'flash' => $flash,
            'csrf' => $this->ctx->csrf()->token(),
            'edit' => $service->findProduct($request->queryInt('edit'))?->toArray(),
            'products' => array_map(static fn (ShopProductRecord $product): array => $product->toArray(), $service->products()),
        ]));
    }
}
