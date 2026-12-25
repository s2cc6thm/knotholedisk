<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use PHPUnit\Framework\TestCase;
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
}
