<?php

declare(strict_types=1);

namespace KnotholeDisk\Tests\Unit;

use KnotholeDisk\Core\ArraySessionStore;
use KnotholeDisk\Core\AuthContext;
use KnotholeDisk\File\FileFormatter;
use KnotholeDisk\File\FilePagePresenter;
use KnotholeDisk\File\FileRecord;
use KnotholeDisk\File\FileViewType;
use KnotholeDisk\Http\ApplicationContext;
use KnotholeDisk\Http\Request;
use KnotholeDisk\Http\Response;
use KnotholeDisk\Http\Web\DownloadController;
use KnotholeDisk\Http\Web\ViewController;
use KnotholeDisk\Support\View;
use KnotholeDisk\Tests\Support\FakeConnection;
use KnotholeDisk\Tests\Support\FakeStorage;
use KnotholeDisk\User\QuotaCheckResult;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class FilePreviewTest extends TestCase
{
    private const HASH = '0123456789abcdef0123456789abcdef';

    public function testTextTypesArePreviewableAsPlainText(): void
    {
        $conf = ['type_image' => 'png|jpg', 'type_audio' => 'mp3', 'type_video' => 'mp4'];
        foreach (['txt', 'md', 'log', 'json', 'csv', 'text', 'yaml', 'ini', 'xml'] as $ext) {
            $this->assertTrue(FileFormatter::isTextPreviewable($ext));
            $this->assertTrue(FileFormatter::isView($ext, $conf));
            $this->assertSame(FileViewType::TEXT->value, FileFormatter::getViewType($ext, $conf));
            $this->assertSame('text/plain; charset=utf-8', FileFormatter::previewMime($ext));
        }
        foreach (['html', 'htm', 'js', 'css', 'php'] as $ext) {
            $this->assertFalse(FileFormatter::isTextPreviewable($ext));
            $this->assertFalse(FileFormatter::isView($ext, $conf));
        }
        $this->assertSame(FileViewType::IMAGE->value, FileFormatter::getViewType('png', $conf));
        $this->assertSame('image/png', FileFormatter::previewMime('png'));
    }

    public function testPresenterExposesTextPreviewAndGuestState(): void
    {
        $row = $this->makeRow(['type' => 'txt', 'size' => 128]);
        $data = (new FilePagePresenter(['type_image' => 'png']))->build(
            $row,
            QuotaCheckResult::allowed(),
            false,
            false,
            true,
            'https://example.com/',
            'csrf-token'
        );
        $this->assertFalse($data['isLoggedIn']);
        $this->assertSame(FileViewType::TEXT->value, $data['viewer']['viewType']);
        $this->assertSame(4, $data['viewer']['fileType']);
        $this->assertIsArray($data['textPreview']);
        $this->assertTrue($data['textPreview']['available']);
        $this->assertStringContainsString('view.php?hash=', $data['textPreview']['url']);
    }

    public function testPresenterMarksOversizedTextPreviewUnavailable(): void
    {
        $row = $this->makeRow(['type' => 'log', 'size' => FileFormatter::MAX_TEXT_PREVIEW_BYTES + 1]);
        $data = (new FilePagePresenter([]))->build(
            $row,
            QuotaCheckResult::allowed(),
            true,
            true,
            true,
            'https://example.com/',
            'csrf-token'
        );
        $this->assertTrue($data['isLoggedIn']);
        $this->assertIsArray($data['textPreview']);
        $this->assertFalse($data['textPreview']['available']);
    }

    public function testFileTemplateRendersTextPreviewAndGuestManagerState(): void
    {
        $row = $this->makeRow(['type' => 'txt', 'size' => 128]);
        $guest = (new FilePagePresenter([]))->build(
            $row,
            QuotaCheckResult::allowed(),
            false,
            false,
            true,
            'https://example.com/',
            'csrf-token'
        );
        $html = View::capture('pages/file', $guest);
        $this->assertStringContainsString('id="file-text-preview"', $html);
        $this->assertStringContainsString('data-text-preview-url="view.php?hash=' . self::HASH . '.txt', $html);
        $manager = View::capture('pages/file/manager_tab', $guest);
        $this->assertStringContainsString('../user/login.php', $manager);
        $this->assertMatchesRegularExpression('/data-file-move="31"[^>]*disabled/', $manager);
        $this->assertMatchesRegularExpression('/data-file-copy="31"[^>]*disabled/', $manager);
        $this->assertMatchesRegularExpression('/data-file-price="1"[^>]*disabled/', $manager);

        $member = (new FilePagePresenter([]))->build(
            $row,
            QuotaCheckResult::allowed(),
            true,
            true,
            true,
            'https://example.com/',
            'csrf-token'
        );
        $memberManager = View::capture('pages/file/manager_tab', $member);
        $this->assertStringNotContainsString('../user/login.php', $memberManager);
        $this->assertMatchesRegularExpression('/data-file-move="31">/', $memberManager);
        $this->assertMatchesRegularExpression('/data-file-copy="31">/', $memberManager);
        $this->assertMatchesRegularExpression('/data-file-price="1">/', $memberManager);
    }

    public function testPasswordGateIncludesAssetPrefixForBothControllers(): void
    {
        $previous = $_SERVER['SCRIPT_NAME'] ?? null;
        $_SERVER['SCRIPT_NAME'] = '/user/file.php';
        try {
            $db = new FakeConnection();
            $db->rows['hash=:hash'] = $this->makeRow(['pwd' => 'hashed-password', 'direct_share_enabled' => 1])->toRow();
            $request = $this->makeRequest(['hash' => self::HASH], '/user/file.php');
            $context = new ApplicationContext(
                $request,
                $db,
                [],
                new FakeStorage(),
                new AuthContext(false, false, 0, null, ''),
                $request->session,
                'test-salt'
            );
            $download = (new DownloadController($context))->handle();
            $this->assertSame(200, $download->status());
            $this->assertStringContainsString('../assets/css/password-gate.css', $download->body());
            $this->assertStringContainsString('../assets/js/password-gate.js', $download->body());
            $view = (new ViewController($context))->handle();
            $this->assertSame(403, $view->status());
            $this->assertStringContainsString('../assets/css/password-gate.css', $view->body());
            $this->assertStringContainsString('../assets/js/password-gate.js', $view->body());
        } finally {
            if ($previous === null) {
                unset($_SERVER['SCRIPT_NAME']);
            } else {
                $_SERVER['SCRIPT_NAME'] = $previous;
            }
        }
    }

    public function testViewControllerServesTextAsSafePlainText(): void
    {
        $db = new FakeConnection();
        $db->rows['hash=:hash'] = $this->makeRow(['type' => 'html', 'direct_share_enabled' => 1])->toRow();
        $request = $this->makeRequest(['hash' => self::HASH], '/view.php');
        $storage = new FakeStorage();
        $storage->existing[] = self::HASH;
        $context = new ApplicationContext(
            $request,
            $db,
            [],
            $storage,
            new AuthContext(false, true, 9, ['uid' => 9, 'username' => 'demo'], ''),
            $request->session,
            'test-salt'
        );
        $response = (new ViewController($context))->handle();
        $this->assertSame(415, $response->status());

        $db->rows['hash=:hash'] = $this->makeRow(['type' => 'txt', 'direct_share_enabled' => 1])->toRow();
        $response = (new ViewController($context))->handle();
        $this->assertSame(200, $response->status());
        $headers = (new ReflectionProperty(Response::class, 'headers'))->getValue($response);
        $this->assertSame('text/plain; charset=utf-8', $headers['Content-Type']);
        $this->assertSame('nosniff', $headers['X-Content-Type-Options']);

        $db->rows['hash=:hash'] = $this->makeRow([
            'type' => 'txt',
            'size' => FileFormatter::MAX_TEXT_PREVIEW_BYTES + 1,
            'direct_share_enabled' => 1,
        ])->toRow();
        $oversized = (new ViewController($context))->handle();
        $this->assertSame(413, $oversized->status());
    }

    private function makeRow(array $overrides = []): FileRecord
    {
        return FileRecord::fromRow(array_merge([
            'id' => 31,
            'uid' => 9,
            'folder_id' => 0,
            'name' => 'note.txt',
            'type' => 'txt',
            'size' => 16,
            'hash' => self::HASH,
            'hide' => 0,
            'block' => 0,
            'count' => 0,
            'addtime' => '2026-01-01 00:00:00',
            'lasttime' => '2026-01-01 00:00:00',
            'ip' => '127.0.0.1',
            'pwd' => null,
            'description' => '',
            'pay_enabled' => 0,
            'pay_price' => 0,
            'share_type' => 0,
            'share_key' => null,
            'share_notice' => '',
            'direct_share_enabled' => 0,
            'normal_share_enabled' => 0,
            'share_expires_at' => null,
            'share_count' => 0,
            'lifecycle_status' => 'active',
        ], $overrides));
    }

    private function makeRequest(array $query, string $scriptName): Request
    {
        return new Request(
            'GET',
            $scriptName,
            $scriptName . '?' . http_build_query($query),
            '',
            $query,
            [],
            [],
            [],
            ['HTTP_HOST' => 'example.com', 'SCRIPT_NAME' => $scriptName],
            new ArraySessionStore(),
            '127.0.0.1',
            'https://example.com/'
        );
    }
}
