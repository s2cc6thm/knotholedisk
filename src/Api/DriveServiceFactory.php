<?php

declare(strict_types=1);

namespace RainbowDrive\Api;

final class DriveServiceFactory
{
    private ?DriveFolderService $folders = null;
    private ?DriveFileService $files = null;
    private ?DriveRecycleService $recycle = null;
    private ?DriveTransferService $transfer = null;

    public function __construct(private DriveContext $ctx)
    {
    }

    public function context(): DriveContext
    {
        return $this->ctx;
    }

    public function folders(): DriveFolderService
    {
        return $this->folders ??= new DriveFolderService($this->ctx);
    }

    public function files(): DriveFileService
    {
        return $this->files ??= new DriveFileService($this->ctx, $this->folders());
    }

    public function recycle(): DriveRecycleService
    {
        return $this->recycle ??= new DriveRecycleService($this->ctx);
    }

    public function transfer(): DriveTransferService
    {
        return $this->transfer ??= new DriveTransferService($this->ctx);
    }
}
