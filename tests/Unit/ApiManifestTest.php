<?php

declare(strict_types=1);

/* 校验 API 清单结构完整性、ApiRouter 双向同步性以及 Web AJAX 参数别名归一化。 */

namespace RainbowDrive\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RainbowDrive\Api\ApiInput;
use RainbowDrive\Api\ApiRouter;
use RainbowDrive\Api\DriveActionDispatcher;
use RainbowDrive\Api\Manifest\ApiManifest;

final class ApiManifestTest extends TestCase
{
    public function testManifestContainsValidModulesObjectsAndAllActions(): void
    {
        $manifest = ApiManifest::all();

        $this->assertArrayHasKey('version', $manifest);
        $this->assertArrayHasKey('modules', $manifest);
        $this->assertArrayHasKey('objects', $manifest);
        $this->assertArrayHasKey('actions', $manifest);
        $this->assertGreaterThanOrEqual(70, count($manifest['actions']));

        $moduleCodes = array_keys($manifest['modules']);
        foreach ($manifest['actions'] as $actionName => $definition) {
            $this->assertIsString($actionName);
            $this->assertIsArray($definition);
            $this->assertArrayHasKey('module', $definition, 'Missing module on ' . $actionName);
            $this->assertContains($definition['module'], $moduleCodes, 'Unknown module on ' . $actionName);
            $this->assertArrayHasKey('title', $definition, 'Missing title on ' . $actionName);
        }
    }

    public function testApiRouterAndManifestActionsStayStrictlySynchronized(): void
    {
        $manifestActions = array_keys(ApiManifest::all()['actions']);
        $routerActions = ApiRouter::registeredActions();
        sort($manifestActions);
        sort($routerActions);

        $this->assertSame(
            $manifestActions,
            $routerActions,
            'ApiManifest actions and ApiRouter registered actions must match 1:1.'
        );
    }

    public function testDriveActionDispatcherNormalizesLegacyFieldAliases(): void
    {
        $mapped = DriveActionDispatcher::normalizeAliases(ApiInput::fromArray([
            'target_id' => 12,
            'share_expiry' => '7d',
        ]));
        $this->assertSame(12, $mapped->int('target_folder_id'));
        $this->assertSame('7d', $mapped->text('expiry'));

        $prefersCanonical = DriveActionDispatcher::normalizeAliases(ApiInput::fromArray([
            'target_folder_id' => 99,
            'target_folder' => 12,
        ]));
        $this->assertSame(99, $prefersCanonical->int('target_folder_id'));
    }
}
