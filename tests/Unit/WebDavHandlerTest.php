<?php

declare(strict_types=1);

namespace RainbowDrive\Tests\Unit;

use ReflectionProperty;
use PHPUnit\Framework\TestCase;
use RainbowDrive\File\FileLimits;
use RainbowDrive\File\FileRecord;
use RainbowDrive\File\FolderRecord;
use RainbowDrive\Http\Response;
use RainbowDrive\Security\LoginRateLimiter;
use RainbowDrive\Tests\Support\FakeConnection;
use RainbowDrive\Tests\Support\FakeStorage;
use RainbowDrive\WebDav\Handler\WebDavTargetRow;
use RainbowDrive\WebDav\WebDavException;
use RainbowDrive\WebDav\WebDavServer;

final class WebDavHandlerTest extends TestCase
{
    private function makeServer(FakeConnection $db, string $ip, ?FakeStorage $stor = null): WebDavServer
    {
        LoginRateLimiter::reset('webdav', $ip, FileLimits::WEBDAV_RATE_LIMIT_ATTEMPTS, FileLimits::WEBDAV_RATE_LIMIT_WINDOW_SECONDS);
        $db->rows['FROM pre_webdav_account WHERE username=:username'] = [
            'id' => 1,
            'uid' => 7,
            'username' => 'tester',
            'password_hash' => password_hash('secret', PASSWORD_DEFAULT),
            'root_folder_id' => 0,
            'enabled' => 1,
        ];
        return new WebDavServer($db, $stor ?? new FakeStorage(), [], $ip);
    }

    /**
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private function authServer(string $method, string $uri, array $extra = []): array
    {
        return array_merge([
            'REQUEST_METHOD' => $method,
            'REQUEST_URI' => $uri,
            'SCRIPT_NAME' => '/webdav.php',
            'HTTP_HOST' => 'example.com',
            'PHP_AUTH_USER' => 'tester',
            'PHP_AUTH_PW' => 'secret',
        ], $extra);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function fileRow(array $overrides = []): array
    {
        return array_merge([
            'id' => 55,
            'uid' => 7,
            'folder_id' => 0,
            'name' => 'demo.txt',
            'type' => 'txt',
            'size' => 10,
            'hash' => str_repeat('a', 32),
            'addtime' => '2026-01-01 00:00:00',
            'lasttime' => null,
            'block' => 0,
            'lifecycle_status' => 'active',
        ], $overrides);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function folderRow(array $overrides = []): array
    {
        return array_merge([
            'folder_id' => 10,
            'uid' => 7,
            'parent_id' => 0,
            'name' => 'sub',
            'sort' => 0,
            'created_at' => '2026-01-01 00:00:00',
            'updated_at' => '2026-01-01 00:00:00',
        ], $overrides);
    }

    /**
     * @return array<string, string>
     */
    private function responseHeaders(Response $response): array
    {
        $property = new ReflectionProperty(Response::class, 'headers');
        $property->setAccessible(true);
        $headers = $property->getValue($response);
        return is_array($headers) ? $headers : [];
    }

    public function testOptionsAndAuthFailuresKeepProtocolHeaders(): void
    {
        $db = new FakeConnection();
        $server = $this->makeServer($db, '198.51.100.10');

        $options = $server->handle(['REQUEST_METHOD' => 'OPTIONS']);
        $this->assertSame(200, $options->status());
        $headers = $this->responseHeaders($options);
        $this->assertSame('1', $headers['DAV'] ?? null);
        $this->assertSame('OPTIONS, PROPFIND, GET, HEAD, PUT, MKCOL, DELETE, MOVE, COPY', $headers['Allow'] ?? null);

        $unauthorized = $server->handle($this->authServer('PROPFIND', '/webdav/', ['PHP_AUTH_PW' => 'wrong']));
        $this->assertSame(401, $unauthorized->status());
        $this->assertSame('Basic realm="WebDAV", charset="UTF-8"', $this->responseHeaders($unauthorized)['WWW-Authenticate'] ?? null);
    }

    public function testPropfindListAndFileTargetResponses(): void
    {
        $db = new FakeConnection();
        $server = $this->makeServer($db, '198.51.100.11');

        $root = $server->handle($this->authServer('PROPFIND', '/webdav/'));
        $this->assertSame(207, $root->status());
        $this->assertStringContainsString('<d:multistatus', $root->body());
        $this->assertStringContainsString('<d:href>/webdav/</d:href>', $root->body());

        $fileDb = new FakeConnection();
        $fileDb->rows['FROM pre_file WHERE uid=:uid AND folder_id=:fid AND name=:name'] = $this->fileRow();
        $fileServer = $this->makeServer($fileDb, '198.51.100.12');
        $file = $fileServer->handle($this->authServer('PROPFIND', '/webdav/demo.txt'));
        $this->assertSame(207, $file->status());
        $this->assertStringContainsString('<d:getcontentlength>10</d:getcontentlength>', $file->body());
        $this->assertStringContainsString('text/plain', $file->body());
    }

    public function testGetHeadFolderAndMissingTarget(): void
    {
        $db = new FakeConnection();
        $server = $this->makeServer($db, '198.51.100.13');

        $folder = $server->handle($this->authServer('GET', '/webdav/'));
        $this->assertSame(200, $folder->status());
        $this->assertSame('', $folder->body());
        $this->assertSame('httpd/unix-directory', $this->responseHeaders($folder)['Content-Type'] ?? null);

        $missing = $server->handle($this->authServer('GET', '/webdav/missing'));
        $this->assertSame(404, $missing->status());

        $fileDb = new FakeConnection();
        $fileDb->rows['FROM pre_file WHERE uid=:uid AND folder_id=:fid AND name=:name'] = $this->fileRow();
        $fileServer = $this->makeServer($fileDb, '198.51.100.14');
        $head = $fileServer->handle($this->authServer('HEAD', '/webdav/demo.txt'));
        $this->assertSame(200, $head->status());
        $headers = $this->responseHeaders($head);
        $this->assertSame('10', $headers['Content-Length'] ?? null);
        $this->assertSame('"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa"', $headers['ETag'] ?? null);
    }

    public function testMkcolCreatesAndRejectsDuplicate(): void
    {
        $db = new FakeConnection();
        $server = $this->makeServer($db, '198.51.100.15');
        $created = $server->handle($this->authServer('MKCOL', '/webdav/newfolder'));
        $this->assertSame(201, $created->status());
        $execCalls = array_values(array_filter($db->calls, static fn (array $call): bool => $call[0] === 'exec'));
        $this->assertStringContainsString('INSERT INTO pre_folder', (string) $execCalls[0][1]);

        $dupDb = new FakeConnection();
        $dupDb->rows['FROM pre_folder WHERE uid=:uid AND parent_id=:pid AND name=:name'] = $this->folderRow(['name' => 'newfolder']);
        $dupServer = $this->makeServer($dupDb, '198.51.100.16');
        $duplicate = $dupServer->handle($this->authServer('MKCOL', '/webdav/newfolder'));
        $this->assertSame(405, $duplicate->status());
    }

    public function testPutRejectsUnsupportedPathsAndOversizedUploads(): void
    {
        $db = new FakeConnection();
        $server = $this->makeServer($db, '198.51.100.17');

        $root = $server->handle($this->authServer('PUT', '/webdav/'));
        $this->assertSame(405, $root->status());

        $invalidName = $server->handle($this->authServer('PUT', '/webdav/bad:name'));
        $this->assertSame(400, $invalidName->status());
        $this->assertSame('Invalid file name', $invalidName->body());

        $missingParent = $server->handle($this->authServer('PUT', '/webdav/missing/child.txt'));
        $this->assertSame(409, $missingParent->status());

        $oversized = $server->handle($this->authServer('PUT', '/webdav/big.txt', [
            'CONTENT_LENGTH' => FileLimits::WEBDAV_MAX_UPLOAD_BYTES + 1,
        ]));
        $this->assertSame(413, $oversized->status());
    }

    public function testDeleteFileAndMissingTarget(): void
    {
        $db = new FakeConnection();
        $db->rows['FROM pre_file WHERE uid=:uid AND folder_id=:fid AND name=:name'] = function (string $sql, ?array $params): array|false {
            return ($params[':name'] ?? '') === 'demo.txt' ? $this->fileRow() : false;
        };
        $server = $this->makeServer($db, '198.51.100.18');

        $deleted = $server->handle($this->authServer('DELETE', '/webdav/demo.txt'));
        $this->assertSame(204, $deleted->status());
        $execCalls = array_values(array_filter($db->calls, static fn (array $call): bool => $call[0] === 'exec'));
        $this->assertStringContainsString('DELETE FROM pre_file', (string) $execCalls[0][1]);

        $missing = $server->handle($this->authServer('DELETE', '/webdav/missing.txt'));
        $this->assertSame(404, $missing->status());
    }

    public function testCopyHandlesSameTargetFolderAndOverwriteProtection(): void
    {
        $db = new FakeConnection();
        $db->rows['FROM pre_file WHERE uid=:uid AND folder_id=:fid AND name=:name'] = function (string $sql, ?array $params): array|false {
            $name = (string) ($params[':name'] ?? '');
            if ($name === 'demo.txt') {
                return $this->fileRow();
            }
            if ($name === 'existing.txt') {
                return $this->fileRow(['id' => 66, 'name' => 'existing.txt']);
            }
            return false;
        };
        $server = $this->makeServer($db, '198.51.100.19');

        $same = $server->handle($this->authServer('COPY', '/webdav/demo.txt', [
            'HTTP_DESTINATION' => 'http://example.com/webdav/demo.txt',
        ]));
        $this->assertSame(204, $same->status());

        $overwrite = $server->handle($this->authServer('COPY', '/webdav/demo.txt', [
            'HTTP_DESTINATION' => 'http://example.com/webdav/existing.txt',
            'HTTP_OVERWRITE' => 'F',
        ]));
        $this->assertSame(412, $overwrite->status());

        $folderDb = new FakeConnection();
        $folderDb->rows['FROM pre_folder WHERE uid=:uid AND parent_id=:pid AND name=:name'] = $this->folderRow();
        $folderServer = $this->makeServer($folderDb, '198.51.100.20');
        $folderCopy = $folderServer->handle($this->authServer('COPY', '/webdav/sub', [
            'HTTP_DESTINATION' => 'http://example.com/webdav/copy',
        ]));
        $this->assertSame(501, $folderCopy->status());
    }

    public function testMoveSuccessAndFolderCycleProtection(): void
    {
        $db = new FakeConnection();
        $db->rows['FROM pre_file WHERE uid=:uid AND folder_id=:fid AND name=:name'] = function (string $sql, ?array $params): array|false {
            return ($params[':name'] ?? '') === 'demo.txt' ? $this->fileRow() : false;
        };
        $server = $this->makeServer($db, '198.51.100.21');
        $moved = $server->handle($this->authServer('MOVE', '/webdav/demo.txt', [
            'HTTP_DESTINATION' => 'http://example.com/webdav/moved.txt',
        ]));
        $this->assertSame(201, $moved->status());
        $execCalls = array_values(array_filter($db->calls, static fn (array $call): bool => $call[0] === 'exec'));
        $this->assertStringContainsString('UPDATE pre_file SET folder_id=:fid, name=:name', (string) $execCalls[0][1]);

        $cycleDb = new FakeConnection();
        $cycleDb->rows['FROM pre_folder WHERE uid=:uid AND parent_id=:pid AND name=:name'] = function (string $sql, ?array $params): array {
            return $this->folderRow(['name' => (string) ($params[':name'] ?? '')]);
        };
        $cycleServer = $this->makeServer($cycleDb, '198.51.100.22');
        $cycle = $cycleServer->handle($this->authServer('MOVE', '/webdav/sub', [
            'HTTP_DESTINATION' => 'http://example.com/webdav/sub/child',
        ]));
        $this->assertSame(409, $cycle->status());

        $noDestination = $server->handle($this->authServer('MOVE', '/webdav/demo.txt'));
        $this->assertSame(400, $noDestination->status());
    }

    public function testTargetRowHelperRejectsMismatchedRecordTypes(): void
    {
        try {
            WebDavTargetRow::file([
                'kind' => 'folder',
                'row' => FolderRecord::fromRow(['folder_id' => 1]),
            ]);
            $this->fail('Expected WebDavException');
        } catch (WebDavException $e) {
            $this->assertSame(404, $e->status);
        }

        try {
            WebDavTargetRow::folder([
                'kind' => 'file',
                'row' => FileRecord::fromRow(['id' => 1]),
            ]);
            $this->fail('Expected WebDavException');
        } catch (WebDavException $e) {
            $this->assertSame(404, $e->status);
        }
    }
}
