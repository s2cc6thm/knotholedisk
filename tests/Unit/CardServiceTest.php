<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use PDOStatement;
use PHPUnit\Framework\TestCase;
use KnotholeDisk\Billing\CardCode;
use KnotholeDisk\Billing\CardService;
use KnotholeDisk\Core\ApiCode;
use KnotholeDisk\Database\ConnectionInterface;

final class CardServiceTest extends TestCase
{
    private function fakeDb(?array $card, ?array $user = null, int|false $affected = 1)
    {
        return new class($card, $user, $affected) implements ConnectionInterface {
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

            public function insert(string $table, array $data): string|int|false
            {
                return false;
            }

            public function update(string $table, array|string $data, array|string $where): int|bool
            {
                return false;
            }

            public function delete(string $table, array|string $where): int|bool
            {
                return false;
            }

            public function rowCount(): int
            {
                return 0;
            }

            public function query(string $sql, ?array $params = null): \PDOStatement|false
            {
                return false;
            }

            public function getAll(string $sql, ?array $params = null): array
            {
                return [];
            }

            public function getColumn(string $sql, ?array $params = null): mixed
            {
                return false;
            }

            public function lastInsertId(): int
            {
                return 0;
            }

            public function error(): ?string
            {
                return null;
            }

            public function table(string $name): string
            {
                return $name;
            }

            public function inTransaction(): bool
            {
                return false;
            }

            public function transaction(callable $callback): mixed
            {
                return $callback($this);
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

            public function getRow(string $sql, ?array $params = null): array|false
            {
                $this->calls[] = ['getRow', $sql, $params];
                if (str_contains($sql, 'COUNT(*) AS total')) {
                    return ['total' => 8, 'unused' => 3, 'used' => 4, 'disabled' => 1];
                }
                if (str_contains($sql, 'kd_card')) {
                    return $this->card ?? false;
                }
                if (str_contains($sql, 'kd_user')) {
                    return $this->user ?? false;
                }
                return false;
            }

            public function exec(string $sql, ?array $params = null): int|bool
            {
                $this->calls[] = ['exec', $sql, $params];
                return true;
            }

            public function execAffected(string $sql, ?array $params = null): int|false
            {
                $this->calls[] = ['execAffected', $sql, $params];
                return $this->affected;
            }
        };
    }

    public function testGenerateCardCodeAndStatisticsUseSecureRandomAndSingleAggregateQuery(): void
    {
        $db = $this->fakeDb(null);
        $service = new CardService($db);
        $service->createCard('storage', 1, 0);
        $insert = array_values(array_filter($db->calls, static fn (array $call): bool => $call[0] === 'exec'))[0];
        $this->assertMatchesRegularExpression('/^[A-F0-9]{32}$/', (string) $insert[2][':card_code']);
        $this->assertSame(['total' => 8, 'unused' => 3, 'used' => 4, 'disabled' => 1], $service->statistics());
        $queries = array_values(array_filter($db->calls, static fn (array $call): bool => $call[0] === 'getRow' && str_contains((string) $call[1], 'COUNT(*) AS total')));
        $this->assertCount(1, $queries);
        $this->assertSame([':unused' => 0, ':used' => 1, ':disabled' => 2], $queries[0][2]);
    }
    public function testValidateCardDistinguishesAllStatuses(): void
    {
        $missing = (new CardService($this->fakeDb(null)))->validateCardResult('NONE', 1);
        $this->assertSame(CardCode::NOT_FOUND, $missing->code);

        $used = (new CardService($this->fakeDb(['card_code' => 'USED', 'status' => '1', 'expire_days' => '0'])))->validateCardResult('USED', 1);
        $this->assertSame(CardCode::USED, $used->code);

        $disabled = (new CardService($this->fakeDb(['card_code' => 'DIS', 'status' => '2', 'expire_days' => '0'])))->validateCardResult('DIS', 1);
        $this->assertSame(CardCode::DISABLED, $disabled->code);

        $valid = (new CardService($this->fakeDb(['card_code' => 'OK', 'status' => '0', 'expire_days' => '0'])))->validateCardResult('OK', 1);
        $this->assertSame(CardCode::OK, $valid->code);
        $this->assertNotNull($valid->card);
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

        $res = (new CardService($db))->redeemCardResult('CARD123', 5);

        $this->assertSame(ApiCode::OK->value, $res->code);
        $this->assertTrue($db->committed);
        $this->assertFalse($db->rolledBack);
        $this->assertStringContainsString('FOR UPDATE', $db->calls[1][1]);
        $this->assertStringContainsString('u_storage_expire = NULL', $db->calls[3][1]);
        $this->assertSame(3145728, $db->calls[3][2][':storage_quota']);
        $this->assertStringContainsString('AND `status`=:unused', $db->calls[4][1]);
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

        $res = (new CardService($db))->redeemCardResult('RACE1', 5);

        $this->assertSame(ApiCode::ERROR->value, $res->code);
        $this->assertTrue($db->rolledBack);
        $this->assertFalse($db->committed);
    }
}
