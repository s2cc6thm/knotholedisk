<?php

declare(strict_types=1);

namespace RainbowDrive\File;

final class FileShareUpdate
{
    public function __construct(
        public readonly ?bool $shareType = null,
        public readonly ?string $shareNotice = null,
        public readonly ?bool $directShareEnabled = null,
        public readonly ?bool $normalShareEnabled = null,
        public readonly string $expiry = 'keep',
        public readonly ?bool $shareNeedPwd = null,
        public readonly ?string $sharePwd = null
    ) {
    }

    /**
     * @param array<string, mixed> $input
     */
    public static function fromArray(array $input): self
    {
        $shareType = null;
        if (array_key_exists('share_type', $input) && is_scalar($input['share_type'])) {
            $shareType = (int) $input['share_type'] === 1;
        }
        $notice = null;
        if (array_key_exists('share_notice', $input) && is_scalar($input['share_notice'])) {
            $notice = trim((string) $input['share_notice']);
        }
        $direct = null;
        if (array_key_exists('direct_share_enabled', $input) && is_scalar($input['direct_share_enabled'])) {
            $direct = (int) $input['direct_share_enabled'] === 1;
        }
        $normal = null;
        if (array_key_exists('normal_share_enabled', $input) && is_scalar($input['normal_share_enabled'])) {
            $normal = (int) $input['normal_share_enabled'] === 1;
        }
        $expiryRaw = array_key_exists('expiry', $input) ? $input['expiry'] : ($input['share_expiry'] ?? 'keep');
        $expiry = is_scalar($expiryRaw) ? trim((string) $expiryRaw) : 'keep';
        if ($expiry === '') {
            $expiry = 'keep';
        }
        $needPwd = null;
        if (array_key_exists('share_need_pwd', $input) && is_scalar($input['share_need_pwd'])) {
            $needPwd = (int) $input['share_need_pwd'] === 1;
        }
        $sharePwd = null;
        if (array_key_exists('share_pwd', $input) && is_scalar($input['share_pwd'])) {
            $sharePwd = trim((string) $input['share_pwd']);
        }
        return new self($shareType, $notice, $direct, $normal, $expiry, $needPwd, $sharePwd);
    }
}
