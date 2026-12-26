<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class DragSortUiTest extends TestCase
{
    public function testDiskPageLoadsSortModuleAndRendersSixDotHandle(): void
    {
        $root = dirname(__DIR__, 2);
        $controller = (string) file_get_contents($root . '/src/Http/User/DiskController.php');
        $this->assertStringContainsString("'disk/list.js',", $controller);
        $this->assertStringContainsString("'disk/sort.js',", $controller);
        $this->assertLessThan(strpos($controller, "'disk/sort.js',"), strpos($controller, "'disk/list.js',"));

        $listJs = (string) file_get_contents($root . '/assets/js/disk/list.js');
        $this->assertStringContainsString('drive-drag-handle', $listJs);
        $this->assertStringContainsString('data-drag-handle', $listJs);
        $this->assertStringContainsString(
            '<span class="drive-drag-dots" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i></span>',
            $listJs
        );
        $this->assertStringContainsString('renderSelectCell(\'folder\'', $listJs);
        $this->assertStringContainsString('renderSelectCell(\'file\'', $listJs);
        $this->assertStringContainsString("sortable: false", $listJs);
        $this->assertStringContainsString('drive-select-inner', $listJs);
        $this->assertStringContainsString('class="empty-state is-empty"', $listJs);

        $sortJs = (string) file_get_contents($root . '/assets/js/disk/sort.js');
        $this->assertStringContainsString("ajax.php?act=sort_items", $sortJs);
        $this->assertStringContainsString('LONG_PRESS_MS', $sortJs);
        $this->assertStringContainsString('pointerdown', $sortJs);
        $this->assertStringContainsString('pointermove', $sortJs);
        $this->assertStringContainsString('pointerup', $sortJs);
        $this->assertStringContainsString('setPointerCapture', $sortJs);
        $this->assertStringNotContainsString("addEventListener('lostpointercapture'", $sortJs);
        $this->assertStringContainsString('ids: ids', $sortJs);
        $this->assertStringContainsString('csrf_token: KD.disk.getCsrfToken()', $sortJs);
        $this->assertStringContainsString('insertBefore', $sortJs);

        $css = (string) file_get_contents($root . '/assets/css/disk/list.css');
        $this->assertStringContainsString('grid-template-columns: repeat(2, 3px)', $css);
        $this->assertStringContainsString('grid-template-rows: repeat(3, 3px)', $css);
        $this->assertStringContainsString('.disk-table .drive-select-cell', $css);

        $responsiveCss = (string) file_get_contents($root . '/assets/css/disk/responsive.css');
        $this->assertStringContainsString('display: table-header-group', $responsiveCss);
        $this->assertStringContainsString('drive-select-inner', $responsiveCss);
        $this->assertStringContainsString('width: 50px;', $responsiveCss);
        $this->assertStringContainsString('padding-left: 6px;', $responsiveCss);

        $template = (string) file_get_contents($root . '/templates/user/disk.php');
        $this->assertStringContainsString('长按列表左侧拖动点可上下排序', $template);
        $this->assertStringContainsString('class="loading-row"', $template);
        $this->assertStringContainsString('class="empty-state is-loading"', $template);
    }
}
