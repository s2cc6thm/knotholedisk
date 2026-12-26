<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Actions;

use KnotholeDisk\Core\ApiCode;
use KnotholeDisk\File\FileAccessPolicy;
use KnotholeDisk\File\FileLimits;
use KnotholeDisk\File\FilePaymentPolicy;
use KnotholeDisk\File\GuestSession;
use KnotholeDisk\Http\Controller;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Support\Security;

final class FilesActionController extends Controller
{
    public function handle(): Response
    {
        return $this->dispatch($this->ctx->request->queryString('act'));
    }

    public function dispatch(string $action): Response
    {
        return match ($action) {
            'toggle_hide' => $this->toggleHide(),
            'sync_guest_ids' => $this->syncGuestIds(),
            'set_file_price' => $this->setFilePrice(),
            'delete_file' => $this->deleteFile(),
            'sort_items' => $this->sortItems(),
            default => Response::jsonError('未知操作', ApiCode::NO_ACTION->value),
        };
    }

    private function sortItems(): Response
    {
        if (!$this->ctx->isLoggedIn()) {
            return Response::jsonError('请先登录');
        }
        $request = $this->ctx->request;
        if (!$request->isPost() || !$this->ctx->csrf()->verifyRequest()) {
            return Response::jsonError('请求已过期');
        }
        $type = $request->postString('type');
        $folderId = $request->postInt('folder_id', -1);
        $rawIds = $request->post('ids');
        if (($type !== 'folder' && $type !== 'file') || $folderId < 0 || !is_array($rawIds)) {
            return Response::jsonError('排序参数不合法');
        }
        $ids = [];
        foreach ($rawIds as $rawId) {
            if ((!is_int($rawId) && !is_string($rawId)) || !preg_match('/^[1-9][0-9]*$/', (string) $rawId)) {
                return Response::jsonError('排序参数不合法');
            }
            $id = filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!is_int($id)) {
                return Response::jsonError('排序参数不合法');
            }
            $ids[] = $id;
        }
        $sort = $this->ctx->services()->file()->fileSort();
        $saved = $type === 'folder'
            ? $sort->reorderFolders($this->ctx->uid(), $folderId, $ids)
            : $sort->reorderFiles($this->ctx->uid(), $folderId, $ids);
        return $saved
            ? Response::jsonSuccess([], '排序已保存')
            : Response::jsonError('排序保存失败，请稍后重试');
    }

    private function toggleHide(): Response
    {
        if (!$this->ctx->csrf()->verifyRequest()) {
            return Response::jsonError('请求已过期');
        }
        $files = $this->ctx->services()->file()->fileActions();
        $id = $this->ctx->request->postInt('id');
        $row = $files->findById($id);
        if ($row === null) {
            return Response::jsonError('文件不存在');
        }
        if (!FileAccessPolicy::owns($row, $this->ctx->isLoggedIn(), $this->ctx->uid(), $this->ctx->session, (string) ($this->ctx->conf['syskey'] ?? ''))) {
            return Response::jsonError('无权限');
        }
        if (FilePaymentPolicy::isRequired($row)) {
            return Response::jsonError('付费文件默认为隐藏状态，取消付费后才能显示');
        }
        return Response::jsonSuccess(['hide' => $files->toggleHide($row)], '操作成功');
    }

    private function syncGuestIds(): Response
    {
        $request = $this->ctx->request;
        if (!$request->isPost() || !$this->ctx->csrf()->verifyRequest()) {
            return Response::jsonError('请求已过期');
        }
        $ids = $request->post('ids', []);
        if (!is_array($ids)) {
            return Response::jsonError('参数不合法');
        }
        $session = $this->ctx->session;
        $existing = $session->get('fileids');
        $existing = is_array($existing) ? $existing : [];
        $newIds = [];
        foreach ($ids as $id) {
            $id = intval($id);
            if ($id > 0) {
                if (!in_array($id, $existing, true)) {
                    $existing[] = $id;
                }
                $newIds[] = $id;
            }
        }
        $session->set('fileids', $existing);
        if ($newIds !== []) {
            GuestSession::addGuestFileId($newIds, $session, (string) ($this->ctx->conf['syskey'] ?? ''));
        }
        return Response::jsonSuccess(['count' => count($newIds)], '同步成功');
    }

    private function setFilePrice(): Response
    {
        if (!$this->ctx->isLoggedIn()) {
            return Response::jsonError('请先登录');
        }
        if (!$this->ctx->csrf()->verifyRequest()) {
            return Response::jsonError('请求已过期');
        }
        $request = $this->ctx->request;
        $hash = $request->postString('hash');
        $price = round(floatval($request->post('price', 0)), 2);
        if (!preg_match('/^[0-9a-z]{32}$/i', $hash)) {
            return Response::jsonError('文件参数错误');
        }
        if ($price < 0 || $price > FileLimits::MAX_PRICE) {
            return Response::jsonError('金额范围不合法');
        }
        $files = $this->ctx->services()->file()->fileActions();
        $file = $files->findOwnedByHash($hash, $this->ctx->uid());
        if ($file === null) {
            return Response::jsonError('文件不存在或无权限');
        }
        if (!$files->setPrice(intval($file->id), $price)) {
            return Response::jsonError('保存失败');
        }
        $enabled = $price > 0 ? 1 : 0;
        $msg = $enabled
            ? '已设置付费查看 ¥' . number_format($price, 2) . '，文件已自动隐藏'
            : '已取消付费查看，文件已恢复显示';
        return Response::jsonSuccess(['hide' => $enabled], $msg);
    }

    private function deleteFile(): Response
    {
        $request = $this->ctx->request;
        $hash = $request->postString('hash');
        if ($hash === '') {
            return Response::jsonError('缺少文件参数');
        }
        if (!$this->ctx->csrf()->verifyRequest()) {
            return Response::jsonError('请求已过期');
        }
        if (!preg_match('/^[0-9a-z]{32}$/i', $hash)) {
            return Response::jsonError('文件参数错误');
        }
        $files = $this->ctx->services()->file()->fileActions();
        $row = $files->findByHash($hash);
        if ($row === null) {
            return Response::jsonError('文件不存在');
        }
        if (!FileAccessPolicy::owns($row, $this->ctx->isLoggedIn(), $this->ctx->uid(), $this->ctx->session, (string) ($this->ctx->conf['syskey'] ?? ''))) {
            return Response::jsonError('无权限');
        }
        if ($row->isBanned()) {
            return Response::jsonError('文件已被冻结，无法删除');
        }
        if (!$this->ctx->isLoggedIn() && !FileAccessPolicy::guestOwnsRecent($row, $this->ctx->session, (string) ($this->ctx->conf['syskey'] ?? ''))) {
            return Response::jsonError('无法删除7天前的文件');
        }
        $lifecycle = $this->ctx->services()->file()->fileLifecycle();
        $deleted = ($this->ctx->isLoggedIn() && $row->uid > 0)
            ? $lifecycle->softDelete($row, $this->ctx->uid(), 'user')
            : $lifecycle->hardDelete($row, $this->ctx->isLoggedIn() ? 'user' : 'guest', $this->ctx->isLoggedIn() ? $this->ctx->uid() : 0);
        if ($deleted) {
            return Response::jsonSuccess([], '删除文件成功！');
        }
        return Response::jsonError('删除文件失败，请稍后重试');
    }
}
