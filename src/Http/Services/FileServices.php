<?php

declare(strict_types=1);

namespace KnotholeDisk\Http\Services;

use KnotholeDisk\Admin\FileAdminService;
use KnotholeDisk\Admin\FileAdminViewService;
use KnotholeDisk\Billing\FilePaymentService;
use KnotholeDisk\File\FileLifecycleService;
use KnotholeDisk\File\FilePageRepository;
use KnotholeDisk\File\FileRepository;
use KnotholeDisk\File\FileShareService;
use KnotholeDisk\File\FileSortService;
use KnotholeDisk\File\FileStatsRepository;
use KnotholeDisk\File\FileTrafficGuard;
use KnotholeDisk\File\FileWriteRepository;
use KnotholeDisk\File\FolderRepository;
use KnotholeDisk\File\PublicFileRepository;
use KnotholeDisk\File\UploadService;
use KnotholeDisk\Http\ApplicationContext;
use KnotholeDisk\User\FileActionService;
use KnotholeDisk\User\UserRecord;

final class FileServices
{
    private ?FileRepository $files = null;
    private ?FolderRepository $folders = null;
    private ?FileWriteRepository $fileWrites = null;
    private ?FilePageRepository $filePages = null;
    private ?FileStatsRepository $fileStats = null;
    private ?PublicFileRepository $publicFiles = null;
    private ?FileTrafficGuard $fileTrafficGuard = null;
    private ?FileLifecycleService $fileLifecycle = null;
    private ?FilePaymentService $filePayment = null;
    private ?FileShareService $fileShare = null;
    private ?FileAdminService $fileAdmin = null;
    private ?FileAdminViewService $fileAdminView = null;
    private ?UploadService $upload = null;
    private ?FileActionService $fileAction = null;
    private ?FileSortService $fileSortService = null;

    public function __construct(private ApplicationContext $ctx)
    {
    }

    public function files(): FileRepository
    {
        return $this->files ??= new FileRepository($this->ctx->db);
    }

    public function folders(): FolderRepository
    {
        return $this->folders ??= new FolderRepository($this->ctx->db);
    }

    public function fileWrites(): FileWriteRepository
    {
        return $this->fileWrites ??= new FileWriteRepository($this->ctx->db);
    }

    public function filePages(): FilePageRepository
    {
        return $this->filePages ??= new FilePageRepository($this->ctx->db);
    }

    public function fileStats(): FileStatsRepository
    {
        return $this->fileStats ??= new FileStatsRepository($this->ctx->db);
    }

    public function publicFiles(): PublicFileRepository
    {
        return $this->publicFiles ??= new PublicFileRepository($this->ctx->db);
    }

    public function fileTrafficGuard(): FileTrafficGuard
    {
        return $this->fileTrafficGuard ??= new FileTrafficGuard($this->ctx->db, $this->ctx->conf);
    }

    public function fileLifecycle(): FileLifecycleService
    {
        return $this->fileLifecycle ??= new FileLifecycleService(
            $this->ctx->db,
            $this->ctx->stor,
            $this->ctx->conf,
            $this->ctx->clientIp()
        );
    }

    public function filePayment(): FilePaymentService
    {
        return $this->filePayment ??= new FilePaymentService(
            $this->ctx->db,
            $this->ctx->conf,
            $this->ctx->isLoggedIn(),
            $this->ctx->siteUrl(),
            $this->ctx->session
        );
    }

    public function fileShare(): FileShareService
    {
        return $this->fileShare ??= new FileShareService($this->folders(), $this->fileWrites());
    }

    public function fileAdmin(): FileAdminService
    {
        return $this->fileAdmin ??= new FileAdminService(
            $this->ctx->db,
            $this->ctx->stor,
            $this->ctx->conf,
            $this->ctx->clientIp()
        );
    }

    public function fileAdminView(): FileAdminViewService
    {
        return $this->fileAdminView ??= new FileAdminViewService($this->ctx->db, $this->ctx->conf);
    }

    public function upload(): UploadService
    {
        if ($this->upload === null) {
            $userRow = $this->ctx->auth->userRow();
            $this->upload = new UploadService(
                $this->ctx->db,
                $this->ctx->stor,
                $this->ctx->conf,
                $this->ctx->uid(),
                $this->ctx->clientIp(),
                $this->ctx->isLoggedIn(),
                $userRow !== null ? UserRecord::fromRow($userRow) : null,
                $this->ctx->session,
                $this->ctx->siteUrl()
            );
        }
        return $this->upload;
    }

    public function fileActions(): FileActionService
    {
        return $this->fileAction ??= new FileActionService($this->ctx->db);
    }

    public function fileSort(): FileSortService
    {
        return $this->fileSortService ??= new FileSortService($this->ctx->db, $this->folders(), $this->files(), $this->fileWrites());
    }
}
