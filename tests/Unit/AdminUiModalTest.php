<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class AdminUiModalTest extends TestCase
{
    public function testCardAndIpBanUseSharedResponsiveModalClassesAndPreserveFields(): void
    {
        $root = dirname(__DIR__, 2);
        $card = (string) file_get_contents($root . '/templates/admin/pages/card.php');
        $ipBan = (string) file_get_contents($root . '/templates/admin/pages/ipban.php');
        $modalCss = (string) file_get_contents($root . '/assets/css/admin/tables-modals.css');
        $responsiveCss = (string) file_get_contents($root . '/assets/css/admin/responsive-grid.css');

        foreach ([$card, $ipBan] as $template) {
            $this->assertStringContainsString('custom-modal-overlay', $template);
            $this->assertStringContainsString('custom-modal-header', $template);
            $this->assertStringContainsString('custom-modal-heading', $template);
            $this->assertStringContainsString('custom-modal-icon', $template);
            $this->assertStringContainsString('custom-modal-body', $template);
            $this->assertStringContainsString('custom-modal-footer', $template);
            $this->assertStringContainsString('role="dialog"', $template);
        }

        foreach (['name="count"', 'name="type"', 'name="value"', 'name="days"'] as $field) {
            $this->assertStringContainsString($field, $card);
        }
        foreach (['name="ip"', 'name="expire"', 'name="remark"'] as $field) {
            $this->assertStringContainsString($field, $ipBan);
        }

        $this->assertStringContainsString('overscroll-behavior: contain', $modalCss);
        $this->assertStringContainsString('.custom-modal-overlay .custom-modal-header', $modalCss);
        $this->assertStringContainsString('background: var(--bg-card);', $modalCss);
        $this->assertStringContainsString('.custom-modal-overlay .custom-modal .cb-select-trigger', $modalCss);
        $this->assertStringContainsString('font-size: 16px;', $modalCss);
        $this->assertStringContainsString('.custom-modal-overlay .custom-modal-icon', $responsiveCss);
        $this->assertStringContainsString('max-height: calc(100dvh - 24px)', $responsiveCss);
        $this->assertStringContainsString('white-space: nowrap', $responsiveCss);
    }

    public function testIpSourceSelectedStateDoesNotDrawInsetGreenStripe(): void
    {
        $root = dirname(__DIR__, 2);
        $css = (string) file_get_contents($root . '/assets/css/admin-set.css');
        $this->assertStringContainsString('.ip-source-option.is-selected', $css);
        $this->assertStringContainsString('box-shadow: none', $css);
    }
}
