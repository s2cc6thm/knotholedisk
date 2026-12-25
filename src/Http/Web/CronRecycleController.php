<?php

declare(strict_types=1);

namespace RainbowDrive\Http\Web;

use RainbowDrive\Http\Controller;
use RainbowDrive\Http\Response;
use RainbowDrive\Core\Logger;
use Throwable;

final class CronRecycleController extends Controller
{
    public function handle(): Response
    {
        $conf = $this->ctx->conf;
        $token = $this->ctx->request->queryString('token');
        $expected = (string) ($conf['recycle_cron_token'] ?? '');
        if ($expected === '' || !hash_equals($expected, $token)) {
            return Response::text("Forbidden\n", 403);
        }
        $db = $this->ctx->db;
        $repository = $this->ctx->services()->file()->files();
        $lifecycle = $this->ctx->services()->file()->fileLifecycle();
        $purged = 0;
        $physical = 0;
        foreach ($repository->listDuePurge(200) as $file) {
            try {
                $hash = $file->hash;
                $references = $repository->countByHash($hash);
                if ($lifecycle->purge($file, 0, 'cron')) {
                    $purged++;
                    if ($references <= 1) {
                        $physical++;
                    }
                }
            } catch (Throwable $e) {
                Logger::error('Recycle cron purge failed for file #' . $file->id . ': ' . $e->getMessage());
            }
        }
        $orders = $this->ctx->services()->admin()->recycleCron()->cleanupOrders();
        return Response::text(
            'ok purged=' . $purged
            . ' physical_deleted=' . $physical
            . ' order_reminded=' . $orders['reminded']
            . ' order_deleted=' . $orders['deleted']
            . ' order_retained=' . $orders['retained']
            . ' order_failed=' . $orders['failed'] . "\n"
        );
    }
}
