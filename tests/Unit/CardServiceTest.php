<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RainbowDrive\Billing\CardService;

final class CardServiceTest extends TestCase
{
    private function fakeDb(?array $card, ?array $user = null, int|false $affected = 1): object
    {
        return new class($card, $user, $affected) {
            public array $calls = [];
            public bool $committed = false;
            public bool $rolledBack = false;
            private ?array $card;
            private ?array $user;
            private int|false $affected;

            public function __construct(?array $card, ?array $user, int|false $affected)
            {
                $this->card = $card;
                $this->user = $user;
                $this->affected = $affected;
            }

            public function beginTransaction(): bool
            {
                $this->calls[] = ['beginTransaction'];
                return true;
            }

            public function commit(): bool
            {
                $this->committed = true;
                $this->calls[] = ['commit'];
                return true;
            }

            public function rollBack(): bool
            {
                $this->rolledBack = true;
                $this->calls[] = ['rollBack'];
                return true;
            }

            public function getRow($sql, $params = null)
            {
                $this->calls[] = ['getRow', $sql, $params];
                if (str_contains($sql, 'pre_card')) {
                    return $this->card;
                }
                if (str_contains($sql, 'pre_user')) {
                    return $this->user;
                }
                return false;
            }

            public function exec($sql, $params = null)
            {
                $this->calls[] = ['exec', $sql, $params];
                return true;
            }

            public function execAffected($sql, $params = null)
            {
                $this->calls[] = ['execAffected', $sql, $params];
                return $this->affected;
            }
        };
    }

    public function testValidateCardDistinguishesAllStatuses(): void
    {
        $missing = CardService::validateCard('NONE', 1, $this->fakeDb(null));
        $this->assertSame(1, $missing['code']);

        $used = CardService::validateCard('USED', 1, $this->fakeDb(['card_code' => 'USED', 'status' => '1', 'expire_days' => '0']));
        $this->assertSame(3, $used['code']);

        $disabled = CardService::validateCard('DIS', 1, $this->fakeDb(['card_code' => 'DIS', 'status' => '2', 'expire_days' => '0']));
        $this->assertSame(4, $disabled['code']);

        $valid = CardService::validateCard('OK', 1, $this->fakeDb(['card_code' => 'OK', 'status' => '0', 'expire_days' => '0']));
        $this->assertSame(0, $valid['code']);
    }

    public function testRedeemCardLocksRowClearsExpireForPermanentCardAndCommits(): void
    {
        $card = [
            'card_code' => 'CARD123',
            'card_type' => 'storage',
            'status' => '0',
            'storage_quota' => '1048576',
            'traffic_quota' => '0',
            'expire_days' => '0',
        ];
        $user = [
            'uid' => 5,
            'u_storage_quota' => '2097152',
            'u_storage_expire' => date('Y-m-d H:i:s', time() + 86400),
            'u_traffic_quota' => '0',
            'u_traffic_expire' => null,
        ];
        $db = $this->fakeDb($card, $user, 1);

        $res = CardService::redeemCard('CARD123', 5, $db);

        $this->assertSame(0, $res['code']);
        $this->assertTrue($db->committed);
        $this->assertFalse($db->rolledBack);
        $this->assertStringContainsString('FOR UPDATE', $db->calls[1][1]);
        $this->assertStringContainsString('u_storage_expire = NULL', $db->calls[3][1]);
        $this->assertSame(3145728, $db->calls[3][2][':storage_quota']);
        $this->assertStringContainsString('AND `status`=0', $db->calls[4][1]);
    }

    public function testRedeemCardRollsBackWhenConcurrentClaimAffectsZeroRows(): void
    {
        $card = [
            'card_code' => 'RACE1',
            'card_type' => 'storage',
            'status' => '0',
            'storage_quota' => '1048576',
            'traffic_quota' => '0',
            'expire_days' => '30',
        ];
        $user = [
            'uid' => 5,
            'u_storage_quota' => '0',
            'u_storage_expire' => null,
            'u_traffic_quota' => '0',
            'u_traffic_expire' => null,
        ];
        $db = $this->fakeDb($card, $user, 0);

        $res = CardService::redeemCard('RACE1', 5, $db);

        $this->assertSame(-1, $res['code']);
        $this->assertTrue($db->rolledBack);
        $this->assertFalse($db->committed);
    }
}
