<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Pay\Input;

use KnotholeDisk\Http\Request;

final class PaymentNotifyInput
{
    public function __construct(
        public readonly array $params,
        public readonly string $outTradeNo,
        public readonly string $sign,
        public readonly string $pid,
        public readonly string $tradeStatus,
        public readonly string $money,
        public readonly string $tradeNo
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        $raw = array_merge($request->post, $request->query);
        $params = [];
        foreach ($raw as $key => $value) {
            if (is_scalar($value)) {
                $params[$key] = (string) $value;
            }
        }
        return new self(
            params: $params,
            outTradeNo: trim($params['out_trade_no'] ?? ''),
            sign: trim($params['sign'] ?? ''),
            pid: trim($params['pid'] ?? ''),
            tradeStatus: trim($params['trade_status'] ?? ''),
            money: trim($params['money'] ?? '0'),
            tradeNo: trim($params['trade_no'] ?? '')
        );
    }
}
