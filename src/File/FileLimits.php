<?php

declare(strict_types=1);

namespace RainbowDrive\File;

final class FileLimits
{
    public const NAME_MAX_LENGTH = 200;
    public const SEARCH_KEYWORD_MAX_LENGTH = 50;
    public const TYPE_FILTER_MAX_LENGTH = 20;
    public const DESCRIPTION_MAX_LENGTH = 50000;
    public const SHARE_NOTICE_MAX_LENGTH = 20000;
    public const PASSWORD_MIN_LENGTH = 4;
    public const PASSWORD_MAX_LENGTH = 64;
    public const GUEST_RECENT_DAYS = 7;
    public const RECYCLE_RETENTION_DAYS = 30;
    public const PAGE_DEFAULT_LIMIT = 20;
    public const PAGE_MAX_LIMIT = 100;
    public const SHARE_LIST_LIMIT = 200;
    public const RECYCLE_LIST_LIMIT = 100;
    public const SHARE_GRANT_TTL_SECONDS = 3600;
    public const UNIQUE_NAME_MAX_ATTEMPTS = 100;
    public const UPLOAD_CHUNK_BYTES = 8388608;
    public const MEGABYTE_BYTES = 1048576;
    public const WEBDAV_MAX_UPLOAD_BYTES = 1073741824;
    public const WEBDAV_NAME_MAX_LENGTH = 80;
    public const WEBDAV_PASSWORD_BYTES = 24;
    public const WEBDAV_USERNAME_BYTES = 6;
    public const WEBDAV_RATE_LIMIT_ATTEMPTS = 30;
    public const WEBDAV_RATE_LIMIT_WINDOW_SECONDS = 900;
    public const FOLDER_PATH_MAX_DEPTH = 100;
    public const FOLDER_MOVE_MAX_DEPTH = 200;
    public const FOLDER_SORT_MIN = 1;
    public const FOLDER_SORT_MAX = 999;
    public const SHARE_EXPIRY_7D_SECONDS = 604800;
    public const SHARE_EXPIRY_30D_SECONDS = 2592000;
    public const SHARE_KEY_BYTES = 8;
    public const HASH_LENGTH = 32;
    public const GUEST_TOKEN_LENGTH = 32;
    public const MAX_PRICE = 999999.99;
    public const BLOCK_NONE = 0;
    public const BLOCK_BANNED = 1;
    public const BLOCK_REVIEW = 2;
    public const STORAGE_FULL_CODE = -8;
}
