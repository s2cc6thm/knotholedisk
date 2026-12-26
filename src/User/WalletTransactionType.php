<?php

declare(strict_types=1);

namespace KnotholeDisk\User;

enum WalletTransactionType: string
{
    case SHOP_PURCHASE = 'shop_purchase';
    case FILE_PURCHASE = 'file_purchase';
    case FILE_SALE = 'file_sale';
    case WITHDRAWAL_HOLD = 'withdrawal_hold';
    case WITHDRAWAL_REFUND = 'withdrawal_refund';
}
