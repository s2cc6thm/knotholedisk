<?php

declare(strict_types=1);

namespace KnotholeDisk\Update;

final class UpdateError
{
    public const SODIUM_EXTENSION_MISSING = 'sodium_extension_missing';
    public const MANIFEST_PUBLIC_KEY_NOT_CONFIGURED = 'manifest_public_key_not_configured';
    public const INVALID_MANIFEST_PUBLIC_KEY = 'invalid_manifest_public_key';
    public const INVALID_PRIVATE_KEY = 'invalid_private_key';
    public const MANIFEST_CANONICALIZE_FAILED = 'manifest_canonicalize_failed';
    public const MISSING_MANIFEST_SIGNATURE = 'missing_manifest_signature';
    public const UNSUPPORTED_SIGNATURE_ALGORITHM = 'unsupported_signature_algorithm';
    public const INVALID_SIGNATURE_ENCODING = 'invalid_signature_encoding';
    public const INVALID_MANIFEST_SIGNATURE = 'invalid_manifest_signature';
    public const MANIFEST_REPO_MISMATCH = 'manifest_repo_mismatch';
    public const MANIFEST_VERSION_INVALID = 'manifest_version_invalid';
    public const MANIFEST_ASSET_MISSING = 'manifest_asset_missing';
    public const MANIFEST_SHA256_INVALID = 'manifest_sha256_invalid';
    public const MANIFEST_DOWNLOAD_URL_INVALID = 'manifest_download_url_invalid';
    public const INVALID_MANIFEST = 'invalid_manifest';
    public const INVALID_MANIFEST_JSON = 'invalid_manifest_json';
    public const INVALID_NOTICE_JSON = 'invalid_notice_json';
    public const MANIFEST_FETCH_FAILED = 'manifest_fetch_failed';
    public const NOTICE_FETCH_FAILED = 'notice_fetch_failed';
    public const INVALID_RELEASE_DOWNLOAD_URL = 'invalid_release_download_url';
    public const PACKAGE_SIZE_MISMATCH = 'package_size_mismatch';
    public const PACKAGE_SHA256_MISMATCH = 'package_sha256_mismatch';
    public const PACKAGE_SAVE_FAILED = 'package_save_failed';
    public const CANNOT_WRITE_FILE = 'cannot_write_file';
    public const DOWNLOAD_FAILED = 'download_failed';
    public const EMPTY_RESPONSE = 'empty_response';
    public const EMPTY_FILE = 'empty_file';
    public const CURL_EXTENSION_MISSING = 'curl_extension_missing';
    public const CURL_EXEC_FAILED = 'curl_exec_failed';
    public const HTTP_PREFIX = 'http_';
    public const ZIP_EXTENSION_MISSING = 'zip_extension_missing';
    public const OPEN_ZIP_FAILED = 'open_zip_failed';
    public const ZIP_PATH_TRAVERSAL = 'zip_path_traversal';
    public const ZIP_SYMLINK_NOT_ALLOWED = 'zip_symlink_not_allowed';
    public const CREATE_DIR_FAILED = 'create_dir_failed';
    public const READ_ZIP_ENTRY_FAILED = 'read_zip_entry_failed';
    public const WRITE_FILE_FAILED = 'write_file_failed';
    public const REPLACE_FILE_FAILED = 'replace_file_failed';
    public const STAGING_DIR_MISSING = 'staging_dir_missing';
    public const CREATE_BACKUP_DIR_FAILED = 'create_backup_dir_failed';
    public const BACKUP_FILE_FAILED = 'backup_file_failed';
    public const CREATE_MIGRATIONS_TABLE_FAILED = 'create_migrations_table_failed';
    public const MIGRATION_MUST_RETURN_CALLABLE = 'migration_must_return_callable';
    public const RECORD_MIGRATION_FAILED = 'record_migration_failed';
    public const UPDATE_VERSION_FAILED = 'update_version_failed';
}
