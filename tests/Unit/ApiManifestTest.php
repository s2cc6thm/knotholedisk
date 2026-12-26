<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use PHPUnit\Framework\TestCase;
use KnotholeDisk\Api\ApiRouter;
use KnotholeDisk\Api\Manifest\ApiManifest;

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

    public function testFileGetPasswordManifestExposesEncryptedStateOnly(): void
    {
        $definition = ApiManifest::all()['actions']['file_get_password'];
        $returns = array_map(static fn (array $item): string => (string) $item[0], $definition['returns']);
        $this->assertContains('file_id', $returns);
        $this->assertContains('has_password', $returns);
        $this->assertNotContains('password', $returns);
    }
}
