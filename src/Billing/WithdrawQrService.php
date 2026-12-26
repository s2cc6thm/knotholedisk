<?php

declare(strict_types=1);

namespace KnotholeDisk\Billing;

use KnotholeDisk\Core\BusinessException;
use KnotholeDisk\User\Upload\UploadedFile;

final class WithdrawQrService
{
    public static function storeUpload(UploadedFile $file): string
    {
        if ($file->error !== UPLOAD_ERR_OK) {
            throw new BusinessException('请上传收款二维码');
        }
        if ($file->tmpName === '' || !is_uploaded_file($file->tmpName)) {
            throw new BusinessException('请上传收款二维码');
        }
        $size = $file->size;
        if ($size <= 0 || $size > 2 * 1024 * 1024) {
            throw new BusinessException('二维码仅支持 2MB 内的 PNG、JPG、WEBP');
        }
        $info = @getimagesize($file->tmpName);
        if ($info === false || empty($info[0]) || empty($info[1]) || empty($info[2]) || empty($info['mime'])) {
            throw new BusinessException('请上传有效的图片文件');
        }
        $width = intval($info[0]);
        $height = intval($info[1]);
        $allowedMimes = [
            IMAGETYPE_PNG => 'image/png',
            IMAGETYPE_JPEG => 'image/jpeg',
            IMAGETYPE_WEBP => 'image/webp',
        ];
        if (!isset($allowedMimes[$info[2]])) {
            throw new BusinessException('二维码仅支持 PNG、JPG、WEBP 格式');
        }
        if ($width < 32 || $height < 32) {
            throw new BusinessException('二维码图片尺寸过小，请重新上传');
        }
        if ($width > 4096 || $height > 4096 || $width * $height > 12000000) {
            throw new BusinessException('二维码图片尺寸过大，请压缩后重试');
        }
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo ? finfo_file($finfo, $file->tmpName) : '';
        if ($finfo) {
            finfo_close($finfo);
        }
        if ($detectedMime !== $allowedMimes[$info[2]]) {
            throw new BusinessException('图片内容与格式不符，请重新上传');
        }
        if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
            throw new BusinessException('服务器暂不支持图片安全处理，请联系管理员');
        }
        $bytes = @file_get_contents($file->tmpName);
        if ($bytes === false || $bytes === '') {
            throw new BusinessException('二维码读取失败');
        }
        $source = @imagecreatefromstring($bytes);
        if ($source === false) {
            throw new BusinessException('图片解析失败，请更换图片');
        }
        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $maxSide = 1600;
        $scale = min(1, $maxSide / max($sourceWidth, $sourceHeight));
        $targetWidth = max(1, intval(round($sourceWidth * $scale)));
        $targetHeight = max(1, intval(round($sourceHeight * $scale)));
        $canvas = imagecreatetruecolor($targetWidth, $targetHeight);
        if ($canvas === false) {
            imagedestroy($source);
            throw new BusinessException('二维码处理失败，请稍后重试');
        }
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $white);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $sourceWidth, $sourceHeight);
        imagedestroy($source);
        $encoded = '';
        foreach ([92, 85, 75, 65, 55] as $quality) {
            ob_start();
            $ok = imagejpeg($canvas, null, $quality);
            $chunk = ob_get_clean();
            if ($ok && is_string($chunk) && $chunk !== '') {
                $encoded = $chunk;
            }
            if ($encoded !== '' && strlen($encoded) <= 2 * 1024 * 1024) {
                break;
            }
        }
        imagedestroy($canvas);
        if ($encoded === '') {
            throw new BusinessException('二维码处理失败，请稍后重试');
        }
        $dir = ROOT . 'private_uploads/withdraw_qr/';
        if (!is_dir($dir) && !mkdir($dir, 0750, true)) {
            throw new BusinessException('二维码目录创建失败');
        }
        $fileName = bin2hex(random_bytes(32)) . '.jpg';
        if (file_put_contents($dir . $fileName, $encoded, LOCK_EX) === false) {
            throw new BusinessException('二维码保存失败');
        }
        return 'private_uploads/withdraw_qr/' . $fileName;
    }

    public static function resolvePath(string $storedPath): ?string
    {
        $normalized = ltrim(str_replace('\\', '/', trim($storedPath)), '/');
        foreach (['private_uploads/withdraw_qr/', 'file/withdraw_qr/'] as $rootRel) {
            if (strpos($normalized, $rootRel) !== 0) {
                continue;
            }
            $name = substr($normalized, strlen($rootRel));
            if ($name === '' || strpos($name, '/') !== false || strpos($name, '..') !== false) {
                continue;
            }
            $fullPath = ROOT . $rootRel . $name;
            if (is_file($fullPath)) {
                return $fullPath;
            }
        }
        return null;
    }
}
