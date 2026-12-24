<?php
include("./includes/common.php");

if(!$islogin2){
    header("Location: login.php");
    exit;
}

$csrf_token = csrf_token();

$title = '我的网盘 - ' . $conf['title'];
include SYSTEM_ROOT.'header.php';
?>
<style>
.disk-page-wrapper {
    padding: 20px 0;
}
.disk-header-card {
    background: linear-gradient(135deg, #0f766e 0%, #14b8a6 100%);
    border-radius: 20px;
    padding: 30px;
    margin-bottom: 25px;
    color: #fff;
    position: relative;
    overflow: hidden;
}
.disk-header-card::before {
    content: '';
    position: absolute;
    right: -30px;
    top: -30px;
    width: 150px;
    height: 150px;
    background: rgba(255,255,255,0.1);
    border-radius: 50%;
}
.disk-header-card h1 {
    font-size: 26px;
    font-weight: 700;
    margin: 0 0 8px;
    position: relative;
    z-index: 1;
}
.disk-header-card p {
    font-size: 14px;
    opacity: 0.9;
    margin: 0;
    position: relative;
    z-index: 1;
}
.disk-card {
    background: #fff;
    border-radius: 20px;
    box-shadow: 0 10px 40px rgba(15, 118, 110, 0.1);
    overflow: hidden;
    margin-bottom: 25px;
}
.disk-toolbar {
    padding: 20px 25px;
    border-bottom: 1px solid #f0f0f0;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
}
.disk-toolbar-left {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}
.disk-toolbar-right {
    display: flex;
    gap: 10px;
}
.btn-disk {
    padding: 10px 20px;
    border-radius: 10px;
    font-size: 14px;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.3s;
    display: flex;
    align-items: center;
    gap: 8px;
    border: none;
}
.btn-disk-primary {
    background: linear-gradient(135deg, #0f766e 0%, #14b8a6 100%);
    color: #fff;
}
.btn-disk-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(15, 118, 110, 0.3);
}
.btn-disk-default {
    background: #f5f5f5;
    color: #555;
}
.btn-disk-default:hover {
    background: #eee;
}
.btn-disk-danger {
    background: #fee2e2;
    color: #dc2626;
}
.btn-disk-danger:hover {
    background: #dc2626;
    color: #fff;
}
.disk-breadcrumb {
    padding: 15px 25px;
    background: #fafafa;
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}
.disk-breadcrumb a {
    color: #0f766e;
    text-decoration: none;
    font-size: 14px;
    transition: color 0.2s;
}
.disk-breadcrumb a:hover {
    color: #14b8a6;
}
.disk-breadcrumb .separator {
    color: #ccc;
    font-size: 12px;
}
.disk-breadcrumb .current {
    color: #333;
    font-weight: 500;
    font-size: 14px;
}
.disk-table {
    width: 100%;
    border-collapse: collapse;
}
.disk-table thead th {
    padding: 15px 20px;
    text-align: left;
    font-weight: 600;
    color: #666;
    font-size: 13px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    background: #fafafa;
    border-bottom: 2px solid #f0f0f0;
}
.disk-table thead th:first-child {
    width: 50px;
    text-align: center;
}
.disk-table tbody tr {
    transition: all 0.2s;
    cursor: pointer;
}
.disk-table tbody tr:hover {
    background: var(--cb-light-bg, #f0fdfa);
}
.disk-table tbody td {
    padding: 15px 20px;
    border-bottom: 1px solid #f5f5f5;
    vertical-align: middle;
}
.disk-table tbody td:first-child {
    text-align: center;
}
.disk-table .item-checkbox {
    width: 18px;
    height: 18px;
    accent-color: #14b8a6;
    cursor: pointer;
}
.disk-table .file-name {
    display: flex;
    align-items: center;
    gap: 12px;
    flex: 1;
    min-width: 0;
}
.disk-table .folder-icon {
    width: 44px;
    height: 44px;
    background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #fff;
    font-size: 18px;
    flex-shrink: 0;
}
.disk-table .file-icon {
    width: 44px;
    height: 44px;
    background: linear-gradient(135deg, #0f766e 0%, #14b8a6 100%);
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #fff;
    font-size: 16px;
    flex-shrink: 0;
}
.disk-table .name-text {
    font-weight: 500;
    color: #333;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 200px;
}
.disk-table .file-size {
    color: #666;
    font-size: 14px;
    white-space: nowrap;
}
.disk-table .file-time {
    color: #888;
    font-size: 14px;
    white-space: nowrap;
}
.btn-manage-modern {
    padding: 8px 16px;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s;
    background: #e6f9f7;
    color: #0f766e;
    border: 1px solid #14b8a6;
    white-space: nowrap;
}
.btn-manage-modern:hover {
    background: #14b8a6;
    color: #fff;
}
.disk-table .item-checkbox {
    width: 18px;
    height: 18px;
    accent-color: #14b8a6;
    cursor: pointer;
}
    .disk-table .file-name {
        display: flex;
        align-items: center;
        gap: 12px;
        flex: 1;
        min-width: 0;
    }
    .disk-table .folder-icon {
        width: 44px;
        height: 44px;
        background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #fff;
        font-size: 18px;
        flex-shrink: 0;
    }
    .disk-table .file-icon {
        width: 44px;
        height: 44px;
        background: linear-gradient(135deg, #0f766e 0%, #14b8a6 100%);
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #fff;
        font-size: 16px;
        flex-shrink: 0;
    }
    .disk-table .name-text {
        font-weight: 500;
        color: #333;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        max-width: 150px;
    }
    .disk-table .file-size {
        color: #666;
        font-size: 14px;
        white-space: nowrap;
    }
    .disk-table .file-time {
        color: #888;
        font-size: 14px;
        white-space: nowrap;
    }
    .btn-manage-modern {
        padding: 8px 16px;
        border-radius: 8px;
        font-size: 13px;
        font-weight: 500;
        cursor: pointer;
        transition: all 0.2s;
        background: #e6f9f7;
        color: #0f766e;
        border: 1px solid #14b8a6;
        white-space: nowrap;
    }
.btn-manage-modern:hover {
    background: #14b8a6;
    color: #fff;
}
.quota-alert {
    background: linear-gradient(135deg, rgba(220, 38, 38, 0.1) 0%, rgba(220, 38, 38, 0.05) 100%);
    border: 1px solid #fca5a5;
    border-radius: 12px;
    padding: 15px 20px;
    margin-bottom: 20px;
    display: none;
    align-items: center;
    gap: 12px;
    color: #dc2626;
}
.quota-alert i {
    font-size: 20px;
}
.context-menu-modern {
    position: fixed;
    display: none;
    background: #fff;
    border-radius: 12px;
    box-shadow: 0 10px 40px rgba(0,0,0,0.15);
    z-index: 1000;
    overflow: hidden;
    min-width: 180px;
}
.context-menu-modern ul {
    list-style: none;
    padding: 8px 0;
    margin: 0;
}
.context-menu-modern li {
    padding: 12px 20px;
    cursor: pointer;
    display: flex;
    align-items: center;
    gap: 10px;
    color: #555;
    font-size: 14px;
    transition: all 0.2s;
}
.context-menu-modern li:hover {
    background: #f0fdfa;
    color: #0f766e;
}
.context-menu-modern li.danger:hover {
    background: #fee2e2;
    color: #dc2626;
}
.context-menu-modern li i {
    width: 20px;
    text-align: center;
}
.manage-list-item-modern {
    padding: 14px 20px;
    border-bottom: 1px solid #f0f0f0;
    cursor: pointer;
    transition: all 0.2s;
    display: flex;
    align-items: center;
    gap: 12px;
    color: #555;
    text-decoration: none !important;
    font-size: 14px;
}
.manage-list-item-modern:hover {
    background: #f0fdfa;
    color: #0f766e;
}
.manage-list-item-modern:last-child {
    border-bottom: none;
}
.manage-list-item-modern i {
    width: 20px;
    text-align: center;
    color: #0f766e;
}
.manage-list-item-modern.danger:hover {
    background: #fee2e2;
    color: #dc2626;
}
.manage-list-item-modern.danger i {
    color: #dc2626;
}
.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #999;
}
.empty-state i {
    font-size: 60px;
    color: #ddd;
    margin-bottom: 20px;
    display: block;
}
.empty-state p {
    font-size: 16px;
    margin: 0;
}
.share-settings-modal {
    padding: 0;
    display: flex;
    flex-direction: column;
    max-height: 100%;
}
.share-settings-scroll {
    padding: 15px;
    overflow-y: auto;
    flex: 1;
}
.share-section {
    margin-bottom: 20px;
    padding-bottom: 20px;
    border-bottom: 1px solid #eee;
}
.share-section:last-child {
    border-bottom: none;
    margin-bottom: 0;
}
.share-section:not(.share-preview-section):last-child {
    padding-bottom: 0;
}
.share-section h4 {
    margin: 0 0 12px 0;
    font-size: 15px;
    color: #333;
    font-weight: 600;
}
.share-section h4 i {
    color: #0f766e;
    margin-right: 6px;
}
.share-url-box {
    display: flex;
    gap: 10px;
}
.share-url-input {
    flex: 1;
    background: #f8f9fa;
    border: 1px solid #e0e0e0;
}
.share-notice-textarea {
    resize: vertical;
    min-height: 120px;
    font-family: monospace;
    font-size: 13px;
}
.share-preview-section {
    background: #f8f9fa;
    border-radius: 8px;
    padding: 15px;
}
.notice-preview-box {
    background: #fff;
    border: 1px solid #e0e0e0;
    border-radius: 6px;
    padding: 12px;
    min-height: 60px;
    max-height: 200px;
    overflow-y: auto;
}
.notice-preview-box img {
    max-width: 100%;
    height: auto;
}
.notice-preview-box a {
    color: #0f766e;
    text-decoration: underline;
}

.capsule-toggle {
    display: inline-flex;
    align-items: center;
    gap: 12px;
    cursor: pointer;
}
.capsule-switch {
    position: relative;
    width: 56px;
    height: 30px;
    background: #e0e0e0;
    border-radius: 15px;
    transition: all 0.3s;
    flex-shrink: 0;
}
.capsule-switch::after {
    content: '';
    position: absolute;
    top: 3px;
    left: 3px;
    width: 24px;
    height: 24px;
    background: #fff;
    border-radius: 50%;
    transition: all 0.3s;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}
.capsule-toggle.active .capsule-switch {
    background: #0284c7;
}
.capsule-toggle.active .capsule-switch::after {
    left: 3px;
    transform: translateX(26px);
}
.capsule-label {
    font-size: 14px;
    color: #6c757d;
    user-select: none;
}
.capsule-toggle.active .capsule-label {
    color: #014f77;
    font-weight: 600;
}

.pwd-input-area {
    margin-top: 16px;
    padding: 16px;
    background: #f8f9fa;
    border-radius: 10px;
    border: 1px solid #e0e0e0;
}
.pwd-input-header {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 12px;
    font-size: 13px;
    color: #666;
}
.pwd-input-header i {
    color: #14b8a6;
}
.pwd-input-wrapper {
    position: relative;
}
.pwd-input-wrapper .form-control {
    padding-right: 40px;
    font-size: 16px;
    letter-spacing: 2px;
}
.pwd-toggle-visible {
    position: absolute;
    right: 12px;
    top: 50%;
    transform: translateY(-50%);
    background: none;
    border: none;
    color: #999;
    cursor: pointer;
    font-size: 16px;
    padding: 0;
    width: 24px;
    height: 24px;
    display: flex;
    align-items: center;
    justify-content: center;
}
.pwd-toggle-visible:hover {
    color: #0f766e;
}
.pwd-hint {
    margin-top: 10px;
    font-size: 12px;
    color: #888;
    display: flex;
    align-items: center;
    gap: 6px;
}
.pwd-hint i {
    color: #14b8a6;
}
.transfer-modal-content {
    padding: 20px;
}
.transfer-input-group {
    margin-bottom: 15px;
}
.transfer-input-group label {
    display: block;
    margin-bottom: 8px;
    font-weight: 500;
    color: #555;
}
.transfer-url-input {
    width: 100%;
    padding: 12px 15px;
    border: 2px solid #e0e0e0;
    border-radius: 10px;
    font-size: 14px;
    transition: all 0.3s;
}
.transfer-url-input:focus {
    outline: none;
    border-color: #14b8a6;
    box-shadow: 0 0 0 3px rgba(20, 184, 166, 0.1);
}
.transfer-preview {
    background: #f8f9fa;
    border-radius: 12px;
    padding: 15px;
    margin-bottom: 15px;
    display: none;
}
.transfer-preview.show {
    display: block;
}
.transfer-preview-header {
    font-size: 13px;
    color: #666;
    margin-bottom: 10px;
    display: flex;
    align-items: center;
    gap: 6px;
}
.transfer-item-info {
    display: flex;
    align-items: center;
    gap: 12px;
}
.transfer-item-icon {
    width: 40px;
    height: 40px;
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
}
.transfer-item-icon.folder {
    background: linear-gradient(135deg, #fbbf24 0%, #f59e0b 100%);
    color: #fff;
}
.transfer-item-icon.file {
    background: linear-gradient(135deg, #0f766e 0%, #14b8a6 100%);
    color: #fff;
}
.transfer-item-details {
    flex: 1;
}
.transfer-item-name {
    font-weight: 500;
    color: #333;
    margin-bottom: 2px;
}
.transfer-item-meta {
    font-size: 12px;
    color: #888;
}
.transfer-password-section {
    display: none;
    margin-top: 15px;
    padding: 15px;
    background: #fff3cd;
    border-radius: 10px;
    border: 1px solid #ffeeba;
}
.transfer-password-section.show {
    display: block;
}
.transfer-password-header {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 12px;
    font-size: 14px;
    color: #856404;
}
.transfer-progress {
    display: none;
    margin-top: 15px;
}
.transfer-progress.show {
    display: block;
}
.transfer-progress-bar {
    height: 8px;
    background: #e9ecef;
    border-radius: 4px;
    overflow: hidden;
}
.transfer-progress-fill {
    height: 100%;
    background: linear-gradient(135deg, #0f766e 0%, #14b8a6 100%);
    transition: width 0.3s;
    width: 0%;
}
.transfer-progress-text {
    text-align: center;
    font-size: 13px;
    color: #666;
    margin-top: 8px;
}
@media (max-width: 768px) {
    .disk-page-wrapper {
        padding: 10px 0;
    }
    .disk-header-card {
        padding: 20px 15px;
        border-radius: 15px;
        margin-bottom: 15px;
    }
    .disk-header-card h1 {
        font-size: 20px;
        white-space: nowrap;
    }
    .disk-header-card p {
        font-size: 13px;
    }
    .disk-card {
        border-radius: 15px;
        margin-bottom: 15px;
        overflow: hidden;
    }
    .disk-toolbar {
        flex-direction: column;
        gap: 12px;
        padding: 16px;
    }
    .disk-toolbar-left,
    .disk-toolbar-right {
        width: 100%;
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
    }
    .disk-toolbar .btn-disk {
        min-height: 44px;
        padding: 12px 16px;
        font-size: 13px;
        white-space: nowrap;
    }
    .disk-breadcrumb {
        padding: 14px 16px;
        font-size: 12px;
        flex-wrap: wrap;
    }
    .disk-breadcrumb a {
        padding: 4px 8px;
    }
    
    .disk-table {
        display: table;
        width: 100%;
        border-collapse: collapse;
    }
    .disk-table thead {
        display: none;
    }
    .disk-table tbody {
        display: table-row-group;
    }
    .disk-table tbody tr {
        display: table-row;
        padding: 0;
        background: var(--cb-surface, #fff);
        border-bottom: 1px solid var(--cb-border, #f0f0f0);
        box-shadow: none;
    }
    .disk-table tbody tr:hover {
        background: var(--cb-light-bg, #f0fdfa);
    }
    .disk-table tbody td {
        padding: 14px 10px;
        border: none;
        display: table-cell;
        vertical-align: middle;
    }
    .disk-table tbody td:first-child {
        width: 40px;
        text-align: center;
        padding-left: 10px;
    }
    .disk-table tbody td:nth-child(2) {
        min-width: 150px;
    }
    .disk-table tbody td:nth-child(3),
    .disk-table tbody td:nth-child(4) {
        display: none;
    }
    .disk-table tbody td:nth-child(5) {
        width: 70px;
        text-align: right;
        padding-right: 10px;
    }
    .disk-table .file-icon,
    .disk-table .folder-icon {
        display: inline-flex;
        width: 32px;
        height: 32px;
        font-size: 14px;
        vertical-align: middle;
        margin-right: 8px;
    }
    .disk-table .file-name {
        display: inline-flex;
        align-items: center;
        gap: 0;
    }
    .disk-table .name-text {
        font-size: 14px;
        max-width: 120px;
    }
    .disk-table .btn-manage-modern {
        padding: 6px 10px;
        font-size: 11px;
    }
    .disk-table td:first-child input {
        width: 16px;
        height: 16px;
    }
    .disk-pagination {
        flex-wrap: wrap;
        gap: 5px;
        padding: 15px 10px;
    }
    .disk-pagination a,
    .disk-pagination span {
        padding: 8px 12px;
        font-size: 12px;
    }
    .disk-modal .modal-dialog {
        width: 95%;
        margin: 10px auto;
    }
    .disk-modal .modal-content {
        border-radius: 12px;
    }
    .disk-modal .modal-header {
        padding: 15px;
    }
    .disk-modal .modal-body {
        padding: 15px;
    }
    .disk-modal .modal-footer {
        padding: 10px 15px;
        flex-direction: column;
        gap: 10px;
    }
    .disk-modal .modal-footer .btn {
        width: 100%;
        min-height: 44px;
    }
    .quota-alert {
        padding: 12px 15px;
        border-radius: 10px;
        font-size: 13px;
    }
    
    .share-settings-modal {
        max-height: 100%;
    }
    .share-settings-scroll {
        padding: 12px;
    }
    .share-section {
        margin-bottom: 15px;
        padding-bottom: 15px;
    }
    .share-section h4 {
        font-size: 14px;
        margin-bottom: 10px;
    }
    .share-url-box {
        flex-direction: column;
        gap: 8px;
    }
    .share-url-input {
        width: 100%;
        font-size: 13px;
        padding: 10px 12px;
    }
    .share-url-box .btn {
        width: 100%;
        padding: 10px;
        font-size: 14px;
    }
    .capsule-switch {
        width: 48px;
        height: 26px;
    }
    .capsule-switch::after {
        width: 20px;
        height: 20px;
        top: 3px;
        left: 3px;
    }
    .capsule-toggle.active .capsule-switch::after {
        left: 3px;
        transform: translateX(22px);
    }
    .capsule-label {
        font-size: 13px;
    }
    .pwd-input-area {
        margin-top: 12px;
        padding: 12px;
    }
    .pwd-input-wrapper .form-control {
        font-size: 14px;
        padding: 10px 12px;
        padding-right: 40px;
    }
    .share-notice-textarea {
        min-height: 80px;
        font-size: 14px;
        padding: 10px 12px;
    }
    .share-preview-section {
        padding: 12px;
    }
    .notice-preview-box {
        padding: 10px;
        min-height: 50px;
        max-height: 150px;
    }
    .pwd-hint {
        font-size: 11px;
    }
    
    .transfer-modal-content {
        padding: 15px;
    }
    .transfer-input-group label {
        font-size: 14px;
    }
    .transfer-url-input {
        padding: 12px;
        font-size: 14px;
    }
    .transfer-preview {
        padding: 12px;
    }
    .transfer-item-icon {
        width: 36px;
        height: 36px;
        font-size: 16px;
    }
    .transfer-item-name {
        font-size: 14px;
    }
    .transfer-item-meta {
        font-size: 11px;
    }
    .transfer-password-section {
        padding: 12px;
    }
    .transfer-password-header {
        font-size: 13px;
    }
    .transfer-progress-text {
        font-size: 12px;
    }
}


#drive-ui-v2{--ink:#102233;--muted:#6b7b8c;--line:#e7edf3;--brand:#276ef1;--brand-dark:#1f59c9;--surface:#fff;--soft:#f6f8fb;max-width:1180px;margin:28px auto 72px;padding:0 20px;color:var(--ink)}
#drive-ui-v2 .drive-hero{position:relative;overflow:hidden;padding:34px 36px;border-radius:24px;background:linear-gradient(135deg,#142c4f 0%,#224a7e 55%,#276ef1 160%);box-shadow:0 22px 52px rgba(20,44,79,.20);color:#fff}
#drive-ui-v2 .drive-hero:after{content:"";position:absolute;width:310px;height:310px;border:42px solid rgba(255,255,255,.09);border-radius:50%;right:-100px;top:-172px}
#drive-ui-v2 .drive-eyebrow{display:flex;align-items:center;gap:8px;margin-bottom:12px;font-size:12px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:#a9c7ff}
#drive-ui-v2 h1{position:relative;z-index:1;margin:0;font-size:31px;font-weight:750;letter-spacing:-.035em}
#drive-ui-v2 .drive-hero p{position:relative;z-index:1;margin:8px 0 0;color:#d7e6ff;font-size:15px}
#drive-ui-v2 .drive-main{margin-top:20px;border:1px solid var(--line);border-radius:20px;background:var(--surface);box-shadow:0 12px 36px rgba(21,43,72,.07);overflow:hidden}
#drive-ui-v2 .drive-toolbar{display:flex;justify-content:space-between;align-items:center;gap:16px;padding:16px 20px;border-bottom:1px solid var(--line);background:#fff}
#drive-ui-v2 .drive-toolbar-group{display:flex;align-items:center;gap:8px;min-width:0}
#drive-ui-v2 .drive-tool{height:38px;padding:0 12px;border:1px solid transparent;border-radius:10px;background:transparent;color:#526579;font-size:14px;transition:.18s ease;white-space:nowrap}
#drive-ui-v2 .drive-tool:hover{background:#f0f5ff;border-color:#d9e5ff;color:var(--brand)}
#drive-ui-v2 .drive-tool i{margin-right:6px}
#drive-ui-v2 #batch-actions{display:none;gap:8px;align-items:center}
#drive-ui-v2 #batch-actions .btn-disk{height:36px;padding:0 11px;border-radius:9px;border:1px solid #dfe7f1;background:#fff;color:#405469;font-size:13px}
#drive-ui-v2 #batch-actions .btn-disk-danger{color:#c83e4d;border-color:#ffe0e3;background:#fff8f8}
#drive-ui-v2 .drive-path{display:flex;align-items:center;gap:8px;min-height:52px;padding:0 20px;background:#fbfcfe;border-bottom:1px solid var(--line);font-size:13px;color:var(--muted)}
#drive-ui-v2 .drive-path a{color:#46607c;text-decoration:none}
#drive-ui-v2 .drive-path a:hover{color:var(--brand)}
#drive-ui-v2 .disk-table{margin:0;background:#fff}
#drive-ui-v2 .disk-table thead th{padding:14px 20px;background:#fff;color:#8492a2;font-size:11px;letter-spacing:.08em;text-transform:uppercase;border-bottom:1px solid var(--line)}
#drive-ui-v2 .disk-table tbody td{padding:14px 20px;border-bottom:1px solid #f0f3f7}
#drive-ui-v2 .disk-table tbody tr:hover{background:#f8fbff}
#drive-ui-v2 .disk-table .folder-icon,#drive-ui-v2 .disk-table .file-icon{width:38px;height:38px;border-radius:11px;box-shadow:none}
#drive-ui-v2 .disk-table .folder-icon{background:#fff1d1;color:#d58a14}
#drive-ui-v2 .disk-table .file-icon{background:#eaf2ff;color:var(--brand)}
#drive-ui-v2 .disk-table .name-text{font-weight:650;color:#26394d}
#drive-ui-v2 .btn-manage-modern{border-radius:8px;background:#f3f7fc;border:1px solid #e2eaf4;color:#496078}
#drive-ui-v2 .btn-manage-modern:hover{background:var(--brand);border-color:var(--brand)}
.drive-fab{position:fixed;z-index:1050;right:26px;bottom:26px;width:54px;height:54px;display:grid;place-items:center;border:0;border-radius:18px;background:#0d9488;color:#fff;font-size:20px;box-shadow:0 16px 30px -14px rgba(13,148,136,.9);transition:transform .2s ease,background .2s ease}
.drive-fab:hover,.drive-fab:focus{color:#fff;background:#0f766e;transform:translateY(-2px);outline:0}.drive-fab:focus-visible{outline:3px solid #99e0d8;outline-offset:4px}
.drive-add-dialog[hidden]{display:none}.drive-add-dialog{position:fixed;inset:0;z-index:1100;display:flex;align-items:center;justify-content:center;padding:20px;background:rgba(12,27,46,.45);backdrop-filter:blur(4px)}
.drive-add-card{width:min(100%,430px);padding:24px;border-radius:22px;background:#fff;box-shadow:0 24px 68px rgba(8,25,46,.25)}
.drive-add-head{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:20px}.drive-add-head h2{margin:0;color:var(--ink);font-size:21px;font-weight:750}.drive-add-head p{margin:5px 0 0;color:var(--muted);font-size:13px}.drive-dialog-close{width:34px;height:34px;border:0;border-radius:9px;background:#f4f7fa;color:#5c6d7e;font-size:22px;line-height:1}.drive-dialog-close:hover{background:#eaf1f9}
.drive-add-options{display:grid;gap:10px}.drive-add-option{width:100%;display:flex;align-items:center;gap:14px;padding:15px;border:1px solid var(--line);border-radius:14px;background:#fff;text-align:left;color:var(--ink);transition:.18s ease}.drive-add-option:hover,.drive-add-option:focus{border-color:#a9c7ff;background:#f5f9ff;outline:0}.drive-add-icon{width:42px;height:42px;display:grid;place-items:center;border-radius:12px;background:#eaf2ff;color:var(--brand);font-size:18px}.drive-add-option:nth-child(2) .drive-add-icon{background:#eef8f0;color:#2e9b58}.drive-add-option:nth-child(3) .drive-add-icon{background:#fff2de;color:#df921f}.drive-add-option strong{display:block;font-size:14px}.drive-add-option small{display:block;margin-top:3px;color:var(--muted);font-size:12px}
@media(max-width:680px){#drive-ui-v2{margin:15px auto 60px;padding:0 12px}#drive-ui-v2 .drive-hero{padding:25px 22px;border-radius:18px}#drive-ui-v2 h1{font-size:26px}#drive-ui-v2 .drive-toolbar{padding:12px;align-items:flex-start;flex-direction:column}#drive-ui-v2 .drive-toolbar-group{width:100%;overflow-x:auto}#drive-ui-v2 .drive-tool{padding:0 9px;font-size:13px}#drive-ui-v2 .disk-table thead th:nth-child(3),#drive-ui-v2 .disk-table thead th:nth-child(4),#drive-ui-v2 .disk-table tbody td:nth-child(3),#drive-ui-v2 .disk-table tbody td:nth-child(4){display:none}#drive-ui-v2 .disk-table thead th,#drive-ui-v2 .disk-table tbody td{padding:13px 10px}.drive-fab{right:18px;bottom:18px;width:58px;height:58px}.drive-add-card{padding:20px;border-radius:18px}}.drive-selection-bar[hidden]{display:none}.drive-selection-bar{position:fixed;z-index:1060;left:50%;bottom:24px;display:flex;align-items:center;gap:3px;min-width:540px;padding:8px 10px 8px 16px;transform:translateX(-50%);border:1px solid rgba(210,222,238,.95);border-radius:17px;background:rgba(255,255,255,.96);box-shadow:0 16px 42px rgba(19,43,76,.2);backdrop-filter:blur(14px)}.drive-selection-count{min-width:84px;margin-right:5px;color:#526579;font-size:13px;white-space:nowrap}.drive-selection-action{display:flex;min-width:74px;flex-direction:column;align-items:center;gap:3px;padding:6px 9px;border:0;border-radius:10px;background:transparent;color:#53667a;font-size:11px;transition:.18s ease}.drive-selection-action i{font-size:16px}.drive-selection-action:hover,.drive-selection-action:focus{background:#edf4ff;color:var(--brand);outline:0}.drive-selection-action.danger:hover{background:#fff0f1;color:#d34b59}.file-icon.image-preview{overflow:hidden;background:#edf2f7!important}.file-icon.image-preview img{display:block;width:100%;height:100%;object-fit:cover}#drive-ui-v2 .disk-table .file-icon.image-preview{width:48px;height:48px;border-radius:0!important;background:#edf2f7!important}#drive-ui-v2 .disk-table .file-icon.image-preview img{border-radius:0!important;object-fit:cover}.drive-more-menu{padding:6px}.drive-more-menu button{display:flex;width:100%;align-items:center;gap:10px;padding:12px 14px;border:0;border-radius:9px;background:#fff;color:#33485f;text-align:left}.drive-more-menu button:hover{background:#edf4ff;color:var(--brand)}.drive-more-menu i{width:18px;text-align:center}@media(max-width:680px){.drive-selection-bar{bottom:13px;min-width:calc(100% - 24px);justify-content:space-between;padding:7px}.drive-selection-count{display:none}.drive-selection-action{min-width:52px;padding:7px 5px}.drive-selection-action i{font-size:17px}.drive-selection-action span{font-size:10px}.drive-fab{bottom:88px}}#drive-ui-v2 {
    --brand: #0284c7;
    --brand-dark: #014f77;
    --brand-soft: #c0e0f1;
    --brand-soft-hover: #9fd0ea;
    --ol-line: var(--cb-border, #e4e7ed);
    --ol-line-2: var(--cb-divider, #ebeef2);
    --ol-text: var(--cb-heading, #1f2327);
    --ol-text-2: var(--cb-text, #3e444a);
    --ol-text-3: var(--cb-muted, #6c757d);
    max-width: 1260px;
    margin: 0 auto;
    padding: 28px 24px 64px;
}

#drive-ui-v2 .drive-hero {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    flex-wrap: wrap;
    margin: 0 0 16px;
    padding: 20px 24px;
    border: 1px solid var(--ol-line);
    border-radius: 8px;
    background: var(--cb-surface, #ffffff);
    color: var(--ol-text);
    box-shadow: var(--cb-shadow, 0 1px 2px rgba(62, 68, 74, 0.06));
    overflow: hidden;
}

#drive-ui-v2 .drive-hero::after {
    content: "";
    position: absolute;
    right: 32px;
    top: 10px;
    width: 48px;
    height: 48px;
    border-radius: 50%;
    background: #2facb2;
    opacity: 0.14;
    filter: blur(16px);
    pointer-events: none;
}

#drive-ui-v2 .drive-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 24px;
    margin: 0 0 8px;
    padding: 0 10px;
    border: 0;
    border-radius: 999px;
    background: var(--brand-soft);
    color: var(--brand-dark);
    font-size: 11.5px;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
}

#drive-ui-v2 .drive-hero h1 {
    margin: 0;
    font-size: 22px;
    font-weight: 700;
    color: var(--ol-text);
    letter-spacing: -0.2px;
}

#drive-ui-v2 .drive-hero p {
    margin: 6px 0 0;
    font-size: 13.5px;
    line-height: 1.6;
    color: var(--ol-text-3);
}

#drive-ui-v2 .drive-hero-stat {
    display: flex;
    align-items: baseline;
    gap: 6px;
    padding: 8px 14px;
    border-radius: 999px;
    border: 1px solid var(--ol-line);
    background: var(--cb-light-bg, #f6f7f9);
    color: var(--ol-text-2);
    font-size: 12.5px;
}

#drive-ui-v2 .drive-hero-stat strong {
    font-size: 18px;
    font-weight: 700;
    color: var(--brand);
    font-variant-numeric: tabular-nums;
}

#drive-ui-v2 .drive-main {
    margin-top: 0;
    border: 1px solid var(--ol-line);
    border-radius: 8px;
    background: var(--cb-surface, #ffffff);
    box-shadow: var(--cb-shadow, 0 1px 2px rgba(62, 68, 74, 0.06));
    overflow: hidden;
}

#drive-ui-v2 .drive-toolbar {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 8px;
    padding: 12px 20px;
    border-bottom: 1px solid var(--ol-line);
    background: var(--cb-light-bg, #f6f7f9);
}

#drive-ui-v2 #batch-actions {
    margin-right: auto;
}

#drive-ui-v2 .drive-toolbar-group {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: nowrap;
}

#drive-ui-v2 .drive-tool,
#drive-ui-v2 .btn-disk {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    min-height: 36px;
    padding: 0 14px;
    border: 1px solid var(--ol-line);
    border-radius: 6px;
    background: var(--cb-surface, #ffffff);
    color: var(--ol-text-2);
    font-family: inherit;
    font-size: 13px;
    font-weight: 600;
    line-height: 1;
    white-space: nowrap;
    flex-shrink: 0;
    cursor: pointer;
    transition: background 0.15s, color 0.15s, border-color 0.15s;
}

#drive-ui-v2 .drive-tool:hover,
#drive-ui-v2 .btn-disk:hover {
    background: var(--brand-soft);
    border-color: var(--brand-soft);
    color: var(--brand-dark);
}

#drive-ui-v2 .btn-disk-primary {
    background: var(--brand-soft);
    border-color: var(--brand-soft);
    color: var(--brand-dark);
    box-shadow: none;
}

#drive-ui-v2 .btn-disk-primary:hover {
    background: var(--brand-soft-hover);
    border-color: var(--brand-soft-hover);
    color: #013550;
}

#drive-ui-v2 .btn-disk-danger {
    background: #f8d4d4;
    border-color: #f8d4d4;
    color: #841717;
}

#drive-ui-v2 .btn-disk-danger:hover {
    background: #f2bcbc;
    border-color: #f2bcbc;
    color: #841717;
}

#drive-ui-v2 .drive-path {
    display: flex;
    align-items: center;
    gap: 4px;
    flex-wrap: wrap;
    padding: 10px 20px;
    border-bottom: 1px solid var(--ol-line-2);
    background: var(--cb-surface, #ffffff);
    font-size: 13px;
}

#drive-ui-v2 .drive-path a {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 10px;
    border-radius: 6px;
    color: var(--ol-text-2);
    font-weight: 500;
    text-decoration: none;
    transition: background 0.15s, color 0.15s;
}

#drive-ui-v2 .drive-path a:hover {
    background: var(--brand-soft);
    color: var(--brand-dark);
}

#drive-ui-v2 .drive-path .current {
    padding: 4px 10px;
    border-radius: 6px;
    background: var(--cb-light-bg, #f6f7f9);
    color: var(--ol-text);
    font-weight: 600;
}

#drive-ui-v2 .drive-path .separator {
    color: #cbd5e1;
    font-size: 10px;
}

#drive-ui-v2 .disk-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    background: #ffffff;
}

#drive-ui-v2 .disk-table thead th {
    padding: 10px 16px;
    border-bottom: 1px solid var(--ol-line);
    background: #fbfcfe;
    color: var(--ol-text-3);
    font-size: 11.5px;
    font-weight: 600;
    letter-spacing: 0.04em;
    text-align: left;
    white-space: nowrap;
    text-transform: uppercase;
}

#drive-ui-v2 .disk-table tbody td {
    padding: 11px 16px;
    border-bottom: 1px solid var(--ol-line-2);
    color: var(--ol-text);
    font-size: 13px;
    vertical-align: middle;
}

#drive-ui-v2 .disk-table tbody tr:last-child td {
    border-bottom: 0;
}

#drive-ui-v2 .disk-table tbody tr:hover {
    background: var(--cb-light-bg, #f8fbfd);
}

#drive-ui-v2 .disk-table {
    table-layout: fixed;
}

#drive-ui-v2 .disk-table tbody td:first-child,
#drive-ui-v2 .disk-table thead th:first-child {
    width: 46px;
    padding-right: 0;
    padding-left: 16px;
    text-align: left;
}

#drive-ui-v2 .disk-table tbody td:nth-child(3),
#drive-ui-v2 .disk-table thead th:nth-child(3) {
    width: 110px;
}

#drive-ui-v2 .disk-table tbody td:nth-child(4),
#drive-ui-v2 .disk-table thead th:nth-child(4) {
    width: 180px;
}

#drive-ui-v2 .disk-table tbody td:last-child,
#drive-ui-v2 .disk-table thead th:last-child {
    width: 108px;
    text-align: right;
    padding-right: 18px;
}

#drive-ui-v2 .disk-table tbody tr {
    cursor: pointer;
}

#drive-ui-v2 .file-name {
    display: flex;
    align-items: center;
    gap: 12px;
    min-width: 0;
}

#drive-ui-v2 .disk-table .file-icon,
#drive-ui-v2 .disk-table .folder-icon {
    width: 36px;
    height: 36px;
    flex: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 10px;
    background: #f1f5f9;
    color: #64748b;
    font-size: 15px;
    overflow: hidden;
}

#drive-ui-v2 .disk-table .folder-icon {
    background: #fef3c7;
    color: #d97706;
}

#drive-ui-v2 .disk-table .file-icon.image-preview {
    width: 36px;
    height: 36px;
    border-radius: 10px !important;
    background: #f1f5f9 !important;
}

#drive-ui-v2 .disk-table .file-icon.image-preview img {
    width: 100%;
    height: 100%;
    border-radius: 10px !important;
    object-fit: cover;
}

#drive-ui-v2 .disk-table .name-text {
    display: block;
    max-width: 560px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 13.5px;
    font-weight: 600;
    color: var(--ol-text);
}

.drive-hidden-badge {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    flex: none;
    margin-left: 6px;
    padding: 1px 8px;
    border-radius: 999px;
    background: var(--cb-danger-soft, #fdecec);
    color: var(--cb-danger-ink, #b91c1c);
    font-size: 10.5px;
    font-weight: 700;
    line-height: 1.7;
    white-space: nowrap;
}

#drive-ui-v2 .file-size,
#drive-ui-v2 .file-time {
    color: var(--ol-text-2);
    font-size: 12.5px;
    white-space: nowrap;
}

#drive-ui-v2 .disk-table .btn-manage-modern {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 32px;
    padding: 0 12px;
    border: 0;
    border-radius: 6px;
    background: #f0f2f5;
    color: #3e444a;
    font-family: inherit;
    font-size: 12.5px;
    font-weight: 600;
    white-space: nowrap;
    cursor: pointer;
    transition: background 0.15s, color 0.15s;
}

#drive-ui-v2 .disk-table .btn-manage-modern:hover {
    background: #c0e0f1;
    color: #014f77;
}

#drive-ui-v2 .disk-table tbody tr:has(.empty-state) td {
    width: 100% !important;
}

#drive-ui-v2 .empty-state {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    width: 100%;
    padding: 52px 20px;
    text-align: center;
    color: var(--ol-text-3);
}

#drive-ui-v2 .empty-state i {
    display: block;
    margin-bottom: 10px;
    color: #cbd5e1;
    font-size: 30px;
}

#drive-ui-v2 .empty-state p {
    margin: 0;
    font-size: 13.5px;
    font-weight: 600;
    color: var(--ol-text-2);
}

#drive-ui-v2 .empty-state span {
    margin-top: 6px;
    font-size: 12px;
    color: var(--ol-text-3);
}

#drive-ui-v2 .quota-alert {
    display: none;
    align-items: center;
    gap: 9px;
    margin-bottom: 14px;
    padding: 11px 14px;
    border: 1px solid #fbe2c4;
    border-radius: 12px;
    background: #fff7ea;
    color: #9a6212;
    font-size: 12.5px;
}

#drive-ui-v2 .item-checkbox {
    width: 15px;
    height: 15px;
    accent-color: var(--brand);
    cursor: pointer;
}

.drive-fab {
    right: 24px;
    bottom: 24px;
    width: 52px;
    height: 52px;
    border: 1px solid #81c2e3;
    border-radius: 8px;
    background: #c0e0f1;
    color: #014f77;
    font-size: 20px;
    box-shadow: 0 8px 20px rgba(2, 132, 199, 0.22);
    cursor: pointer;
    transition: background 0.16s, transform 0.16s;
}

.drive-fab:hover {
    background: #9fd0ea;
    color: #013550;
    transform: translateY(-2px);
}

.drive-selection-bar {
    position: fixed;
    z-index: 1060;
    left: 50%;
    bottom: 24px;
    display: flex;
    align-items: center;
    gap: 4px;
    min-width: 500px;
    padding: 7px 10px 7px 16px;
    transform: translateX(-50%);
    border: 1px solid var(--cb-border, #e8edf5);
    border-radius: 16px;
    background: var(--cb-surface, rgba(255, 255, 255, 0.97));
    box-shadow: 0 18px 40px -22px rgba(15, 23, 42, 0.55);
    backdrop-filter: blur(12px);
}

.drive-selection-bar[hidden] {
    display: none;
}

.drive-selection-count {
    min-width: 84px;
    margin-right: 6px;
    color: var(--cb-text, #5b6b7f);
    font-size: 12.5px;
    white-space: nowrap;
}

.drive-selection-action {
    display: flex;
    min-width: 66px;
    flex-direction: column;
    align-items: center;
    gap: 3px;
    padding: 6px 9px;
    border: 0;
    border-radius: 10px;
    background: transparent;
    color: var(--cb-text, #5b6b7f);
    font-family: inherit;
    font-size: 11px;
    cursor: pointer;
    transition: background 0.15s, color 0.15s;
}

.drive-selection-action i {
    font-size: 15px;
}

.drive-selection-action:hover,
.drive-selection-action:focus {
    background: var(--cb-primary-soft, #c0e0f1);
    color: var(--cb-primary-dark, #014f77);
    outline: 0;
}

.drive-selection-action.danger:hover {
    background: var(--cb-danger-soft, #fdecec);
    color: var(--cb-danger-ink, #b91c1c);
}

.drive-add-dialog {
    position: fixed;
    inset: 0;
    z-index: 1080;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: rgba(15, 23, 42, 0.42);
}

.drive-add-dialog[hidden] {
    display: none;
}

.drive-add-card {
    width: 100%;
    max-width: 460px;
    padding: 22px;
    border: 1px solid var(--cb-border, transparent);
    border-radius: 16px;
    background: var(--cb-surface, #fff);
    box-shadow: 0 30px 60px -30px rgba(15, 23, 42, 0.6);
}

.drive-add-head {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 16px;
}

.drive-add-head h2 {
    margin: 0;
    font-size: 16px;
    font-weight: 700;
    color: var(--ol-text);
}

.drive-add-head p {
    margin: 4px 0 0;
    font-size: 12.5px;
    color: var(--ol-text-3);
}

.drive-dialog-close {
    width: 30px;
    height: 30px;
    border: 0;
    border-radius: 999px;
    background: var(--cb-light-bg, #f1f5f9);
    color: var(--cb-text, #64748b);
    font-size: 16px;
    line-height: 1;
    cursor: pointer;
}

.drive-dialog-close:hover {
    background: var(--cb-danger-soft, #fdecec);
    color: var(--cb-danger-ink, #b91c1c);
}

.drive-manage-dialog {
    position: fixed;
    inset: 0;
    z-index: 1090;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: rgba(15, 23, 42, 0.42);
}

.drive-manage-dialog[hidden] {
    display: none;
}

.drive-manage-card {
    width: 100%;
    max-width: 380px;
    padding: 18px;
    border: 1px solid var(--cb-border, transparent);
    border-radius: 18px;
    background: var(--cb-surface, #fff);
    box-shadow: 0 30px 60px -30px rgba(15, 23, 42, 0.6);
}

.drive-manage-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 14px;
}

.drive-manage-identity {
    display: flex;
    align-items: center;
    gap: 11px;
    min-width: 0;
    flex: 1;
}

.drive-manage-icon {
    width: 40px;
    height: 40px;
    flex: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    background: var(--cb-primary-soft, #e0f2fe);
    color: var(--cb-primary-dark, #0369a1);
    font-size: 16px;
}

.drive-manage-titles {
    min-width: 0;
}

.drive-manage-titles h2 {
    margin: 0;
    font-size: 15.5px;
    font-weight: 700;
    line-height: 1.35;
    color: var(--cb-heading, #1b2533);
}

.drive-manage-titles p {
    margin: 3px 0 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    font-size: 12px;
    color: var(--cb-muted, #64748b);
}

.drive-manage-state {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    margin-top: 5px;
    padding: 2px 8px;
    border-radius: 999px;
    font-size: 11px;
    font-weight: 700;
    line-height: 1.6;
}

.drive-manage-state[hidden] {
    display: none;
}

.drive-manage-state.is-hidden {
    background: var(--cb-danger-soft, #fdecec);
    color: var(--cb-danger-ink, #b91c1c);
}

.drive-manage-state.is-visible {
    background: #e7f8ef;
    color: #0f7a4d;
}

.drive-manage-list {
    display: grid;
    gap: 6px;
}

.drive-manage-item {
    display: flex;
    align-items: center;
    gap: 11px;
    width: 100%;
    padding: 10px 12px;
    border: 1px solid var(--cb-border, #e2e8f0);
    border-radius: 12px;
    background: var(--cb-surface, #fff);
    color: var(--cb-text, #475569);
    font-family: inherit;
    font-size: 13.5px;
    font-weight: 600;
    text-align: left;
    text-decoration: none;
    cursor: pointer;
    transition: background-color 0.15s, border-color 0.15s, color 0.15s;
}

.drive-manage-item:hover {
    background: var(--cb-light-bg, #f8fafc);
    border-color: var(--cb-primary-soft-hover, #cfe0ed);
    color: var(--cb-heading, #1b2533);
    text-decoration: none;
}

.drive-manage-item-icon {
    width: 32px;
    height: 32px;
    flex: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 9px;
    background: var(--cb-light-bg, #f1f5f9);
    color: var(--cb-primary, #0284c7);
    font-size: 13px;
    transition: background-color 0.15s, color 0.15s;
}

.drive-manage-item:hover .drive-manage-item-icon {
    background: var(--cb-primary-soft, #e0f2fe);
    color: var(--cb-primary-dark, #0369a1);
}

.drive-manage-item-body {
    min-width: 0;
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 2px;
}

.drive-manage-item-body strong {
    font-size: 13.5px;
    font-weight: 600;
    color: inherit;
}

.drive-manage-item-body small {
    font-size: 11.5px;
    font-weight: 400;
    color: var(--cb-muted, #64748b);
}

.drive-manage-item-arrow {
    flex: none;
    font-size: 13px;
    color: var(--cb-subtle, #94a3b8);
    opacity: 0.7;
}

.drive-manage-item.danger {
    color: var(--cb-danger-ink, #b91c1c);
}

.drive-manage-item.danger .drive-manage-item-icon {
    background: var(--cb-danger-soft, #fdecec);
    color: var(--cb-danger, #dc2626);
}

.drive-manage-item.danger:hover {
    background: var(--cb-danger-soft, #fdecec);
    border-color: var(--cb-danger-soft, #fdecec);
}

.drive-manage-item.danger:hover .drive-manage-item-icon {
    background: var(--cb-surface, #fff);
    color: var(--cb-danger-ink, #b91c1c);
}

.drive-manage-item.danger .drive-manage-item-body small {
    color: var(--cb-danger-ink, #b91c1c);
    opacity: 0.75;
}

@media (max-width: 639.98px) {
    .drive-manage-card {
        padding: 16px;
    }
}

.drive-add-options {
    display: grid;
    gap: 8px;
}

.drive-add-option {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px;
    border: 1px solid var(--cb-border, #e8edf5);
    border-radius: 12px;
    background: var(--cb-surface, #fff);
    color: var(--cb-text);
    text-align: left;
    cursor: pointer;
    transition: background 0.15s, border-color 0.15s;
}

.drive-add-option:hover {
    background: var(--cb-light-bg, #f6f7f9);
    border-color: var(--cb-primary, #81c2e3);
}

.drive-add-icon {
    width: 40px;
    height: 40px;
    flex: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 8px;
    background: #c0e0f1;
    color: #014f77;
    font-size: 16px;
}

.drive-add-option strong {
    display: block;
    font-size: 13.5px;
    color: var(--ol-text);
}

.drive-add-option small {
    display: block;
    margin-top: 3px;
    font-size: 12px;
    color: var(--ol-text-3);
}

.context-menu-modern {
    border: 1px solid var(--cb-border, #e8edf5);
    border-radius: 12px;
    background: var(--cb-surface, #fff);
    box-shadow: 0 20px 40px -24px rgba(15, 23, 42, 0.5);
    overflow: hidden;
}

.context-menu-modern ul {
    margin: 6px;
    padding: 0;
    list-style: none;
}

.context-menu-modern li {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 9px 12px;
    border-radius: 8px;
    color: var(--cb-text, #475569);
    font-size: 12.5px;
    cursor: pointer;
}

.context-menu-modern li i {
    width: 16px;
    text-align: center;
    color: var(--cb-muted, #94a3b8);
    font-size: 12px;
}

.context-menu-modern li:hover {
    background: var(--cb-primary-tint, #e0f2fe);
    color: var(--cb-primary-dark, #014f77);
}

.context-menu-modern li:hover i {
    color: var(--cb-primary, #0284c7);
}

.context-menu-modern li.danger {
    color: var(--cb-danger, #b91c1c);
}

.context-menu-modern li.danger:hover {
    background: var(--cb-danger-soft, #fdecec);
    color: var(--cb-danger-ink, #b91c1c);
}

.drive-more-menu {
    padding: 6px;
    border: 1px solid var(--cb-border, #e8edf5);
    border-radius: 12px;
    background: var(--cb-surface, #fff);
    box-shadow: 0 20px 40px -24px rgba(15, 23, 42, 0.5);
}

.drive-more-menu button {
    display: flex;
    width: 100%;
    align-items: center;
    gap: 10px;
    padding: 10px 12px;
    border: 0;
    border-radius: 8px;
    background: var(--cb-surface, #fff);
    color: var(--cb-text, #475569);
    font-family: inherit;
    font-size: 12.5px;
    text-align: left;
    cursor: pointer;
}

.drive-more-menu button:hover {
    background: #e0f2fe;
    color: #014f77;
}

.drive-more-menu i {
    width: 16px;
    text-align: center;
    color: #94a3b8;
}

@media (max-width: 760px) {
    #drive-ui-v2 {
        margin: 0 auto;
        padding: 20px 12px 96px;
    }

    #drive-ui-v2 .drive-hero {
        padding: 14px;
        border-radius: 12px;
    }

    #drive-ui-v2 .drive-hero h1 {
        font-size: 18px;
    }

    #drive-ui-v2 .drive-toolbar {
        flex-direction: column;
        align-items: flex-start;
        padding: 10px 12px;
    }

    #drive-ui-v2 .drive-toolbar-group {
        width: 100%;
        overflow-x: auto;
        flex-wrap: nowrap;
    }

    #drive-ui-v2 .disk-table thead th:nth-child(3),
    #drive-ui-v2 .disk-table thead th:nth-child(4),
    #drive-ui-v2 .disk-table tbody td:nth-child(3),
    #drive-ui-v2 .disk-table tbody td:nth-child(4) {
        display: none;
    }

    #drive-ui-v2 .disk-table {
        table-layout: fixed;
        width: 100%;
    }

    #drive-ui-v2 .disk-table thead th,
    #drive-ui-v2 .disk-table tbody td {
        padding: 10px 12px;
    }

    #drive-ui-v2 .disk-table tbody td:first-child,
    #drive-ui-v2 .disk-table thead th:first-child {
        width: 34px;
        padding-left: 10px;
    }

    #drive-ui-v2 .disk-table tbody td:last-child,
    #drive-ui-v2 .disk-table thead th:last-child {
        width: 74px;
        padding-right: 10px;
        text-align: right;
    }

    #drive-ui-v2 .disk-table .file-name {
        min-width: 0;
    }

    #drive-ui-v2 .disk-table .file-name > a,
    #drive-ui-v2 .disk-table td:nth-child(2) > a {
        display: block;
        min-width: 0;
    }

    #drive-ui-v2 .disk-table .name-text {
        display: block;
        max-width: none;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    #drive-ui-v2 .disk-table .btn-manage-modern {
        height: 30px;
        padding: 0 10px;
        font-size: 11.5px;
    }

    #drive-ui-v2 .disk-table .btn-manage-modern i {
        display: none;
    }

    .drive-selection-bar {
        min-width: calc(100% - 24px);
        justify-content: space-between;
    }

    .drive-selection-count {
        display: none;
    }

    .drive-fab {
        right: 18px;
        bottom: 88px;
        width: 50px;
        height: 50px;
        border-radius: 16px;
    }
}


#drive-ui-v2 .disk-table .file-icon.is-image{background:#e6f6f4;color:#0f766e}
#drive-ui-v2 .disk-table .file-icon.is-video{background:#efe9fd;color:#6d3fc4}
#drive-ui-v2 .disk-table .file-icon.is-audio{background:#fdeaf2;color:#b8387a}
#drive-ui-v2 .disk-table .file-icon.is-pdf{background:#fdecec;color:#c0392b}
#drive-ui-v2 .disk-table .file-icon.is-word{background:#e8eefe;color:#2f56c4}
#drive-ui-v2 .disk-table .file-icon.is-excel{background:#e7f8ef;color:#127c4c}
#drive-ui-v2 .disk-table .file-icon.is-ppt{background:#fff0e3;color:#bf5b12}
#drive-ui-v2 .disk-table .file-icon.is-archive{background:#fdf1df;color:#a56a12}
#drive-ui-v2 .disk-table .file-icon.is-code{background:#eaeefb;color:#3f4bb5}
#drive-ui-v2 .disk-table .file-icon.is-text{background:#f1f5f9;color:#526579}
#drive-ui-v2 .disk-table .file-icon.is-file{background:#f1f5f9;color:#64748b}
#drive-ui-v2 .drive-tool-add{display:inline-flex;align-items:center}
.drive-fab{display:none}
</style>

<section class="cb-page-hero cb-hero-bubbles">
    <span class="cb-bubble cb-bubble-lg cb-bg-corporate" style="top: 18%; left: 10%;"></span>
    <span class="cb-bubble cb-bg-info" style="top: 32%; left: 82%;"></span>
    <span class="cb-bubble cb-bubble-lg cb-bg-elegance" style="top: 72%; left: 90%;"></span>
    <div class="cb-page-hero-inner">
        <div class="cb-page-hero-title">
            <span class="cb-eyebrow"><i class="fa fa-cloud"></i> 文件管理</span>
            <h1 id="drive-title">我的网盘</h1>
            <p>文件、文件夹与共享内容都在这里统一管理。</p>
        </div>
        <div class="cb-page-hero-actions">
            <span class="ol-chip">当前目录 <b id="drive-total">0</b> 项</span>
        </div>
    </div>
</section>

<div id="drive-ui-v2">
    <input type="hidden" id="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
    <div id="quota-alert" class="quota-alert"><i class="fa fa-exclamation-triangle"></i><span id="quota-msg"></span></div>
    <main class="drive-main">
        <div class="drive-toolbar"><div class="drive-toolbar-group"><div id="batch-actions"><button class="btn-disk" onclick="batchAction('copy')"><i class="fa fa-copy"></i>复制</button><button class="btn-disk" onclick="batchAction('move')"><i class="fa fa-arrows"></i>移动</button><button class="btn-disk btn-disk-danger" onclick="batchAction('delete')"><i class="fa fa-trash"></i>删除</button></div></div><div class="drive-toolbar-group"><button class="drive-tool" onclick="openSearchModal()"><i class="fa fa-search"></i>搜索</button><button class="drive-tool" onclick="loadFolder(currentFolderId)"><i class="fa fa-refresh"></i>刷新</button><button class="drive-tool drive-tool-add" type="button" onclick="openAddFileDialog()" aria-label="添加文件"><i class="fa fa-plus"></i>添加</button></div></div>
        <nav class="drive-path" id="breadcrumb" aria-label="文件路径"><a href="javascript:loadFolder(0)"><i class="fa fa-home"></i> 根目录</a></nav>
        <table class="disk-table"><thead><tr><th><input type="checkbox" id="check-all" class="item-checkbox" aria-label="全选"></th><th>名称</th><th>大小</th><th>修改时间</th><th>操作</th></tr></thead><tbody id="file-list-body"><tr><td colspan="5" class="empty-state"><i class="fa fa-spinner fa-spin"></i><p>加载中...</p></td></tr></tbody></table>
    </main>
</div>
<div class="drive-selection-bar" id="selection-action-bar" hidden aria-label="已选项目操作"><div class="drive-selection-count"><span id="selected-item-count">0</span> 项已选</div><button type="button" class="drive-selection-action" onclick="shareSelectedItems()"><i class="fa fa-share-alt"></i><span>分享</span></button><button type="button" class="drive-selection-action" onclick="downloadSelectedItems()"><i class="fa fa-download"></i><span>下载</span></button><button type="button" class="drive-selection-action" onclick="batchAction('move')"><i class="fa fa-arrows"></i><span>移动</span></button><button type="button" class="drive-selection-action danger" onclick="batchAction('delete')"><i class="fa fa-trash"></i><span>删除</span></button><button type="button" class="drive-selection-action" onclick="openSelectedMoreActions()"><i class="fa fa-ellipsis-h"></i><span>更多</span></button></div><button class="drive-fab" type="button" onclick="openAddFileDialog()" aria-label="添加文件" aria-haspopup="dialog" title="添加文件"><i class="fa fa-plus"></i></button>
<div class="drive-add-dialog" id="add-file-dialog" hidden role="dialog" aria-modal="true" aria-labelledby="add-file-title" onclick="if(event.target===this)closeAddFileDialog()"><div class="drive-add-card"><div class="drive-add-head"><div><h2 id="add-file-title">添加文件</h2><p>选择要执行的操作</p></div><button class="drive-dialog-close" type="button" onclick="closeAddFileDialog()" aria-label="关闭">×</button></div><div class="drive-add-options"><button class="drive-add-option" type="button" onclick="openUploadPage()"><span class="drive-add-icon"><i class="fa fa-cloud-upload"></i></span><span><strong>上传文件/文件夹</strong><small>进入上传页，选择文件或整个文件夹</small></span></button><button class="drive-add-option" type="button" onclick="createFolderFromDialog()"><span class="drive-add-icon"><i class="fa fa-folder-o"></i></span><span><strong>新建文件夹</strong><small>在当前目录创建文件夹</small></span></button><button class="drive-add-option" type="button" onclick="openTransferFromDialog()"><span class="drive-add-icon"><i class="fa fa-download"></i></span><span><strong>转存文件</strong><small>通过链接保存文件或文件夹</small></span></button></div></div></div><div class="context-menu-modern" id="context-menu">
    <ul>
        <li onclick="menuAction('rename')"><i class="fa fa-edit"></i> 重命名</li>
        <li onclick="menuAction('move')"><i class="fa fa-arrows"></i> 移动到</li>
        <li onclick="menuAction('copy')" id="menu-copy"><i class="fa fa-copy"></i> 复制到</li>
        <li onclick="menuAction('toggle_hide')" id="menu-hide"><i class="fa fa-eye-slash"></i> 隐藏/显示</li>
        <li onclick="menuAction('password')" id="menu-pwd"><i class="fa fa-lock"></i> 设置密码</li>
        <li onclick="menuAction('share')" id="menu-share"><i class="fa fa-share-alt"></i> 分享</li>
        <li class="danger" onclick="menuAction('delete')"><i class="fa fa-trash"></i> 删除</li>
    </ul>
</div>

<div class="drive-manage-dialog" id="drive-manage-dialog" hidden role="dialog" aria-modal="true" aria-labelledby="drive-manage-title" onclick="if(event.target===this)closeManageDialog()">
    <div class="drive-manage-card">
        <div class="drive-manage-head">
            <div class="drive-manage-identity">
                <span class="drive-manage-icon" id="drive-manage-icon"><i class="fa fa-sliders"></i></span>
                <div class="drive-manage-titles">
                    <h2 id="drive-manage-title">管理项目</h2>
                    <p id="drive-manage-name"></p>
                    <span class="drive-manage-state" id="drive-manage-state" hidden></span>
                </div>
            </div>
            <button type="button" class="drive-dialog-close" aria-label="关闭管理弹窗" onclick="closeManageDialog()"><i class="fa fa-times"></i></button>
        </div>
        <div class="drive-manage-list" id="drive-manage-list"></div>
    </div>
</div>


<div id="folder-selector-tpl" style="display:none;">
    <div style="padding: 10px;">
        <div style="margin-bottom: 10px;">
            当前位置: <span id="fs-current-path">/</span>
            <button class="btn btn-xs btn-default pull-right" onclick="loadSelectorFolder(0)">根目录</button>
            <button class="btn btn-xs btn-default pull-right" onclick="loadSelectorFolder(fsCurrentParentId)" style="margin-right:5px;">上一级</button>
        </div>
        <div id="fs-tree" class="folder-tree-container"></div>
    </div>
</div>


<script src="https://s4.zstatic.net/ajax/libs/layer/3.1.1/layer.min.js"></script>
<script>
var currentFolderId = 0;
var currentRightClickItem = null; 
var fsCurrentFolderId = 0;
var fsCurrentParentId = 0;
var fsSelectedFolderId = null;
function toggleHide(id, btn, isManage) {
    var token = $('#csrf_token').val();
    if (!token) {
        token = $('input[name="csrf_token"]').val();
    }
    
    $.post('../ajax.php?act=toggle_hide', {id: id, csrf_token: token}, function(res){
        if(res.code == 0) {
            var toastText = res.hide == 1 ? '文件已隐藏' : '文件已显示';
            layer.msg(toastText, {icon: 1, time: 1400}, function(){
                closeManageDialog();
                loadFolder(currentFolderId);
            });
        } else {
            layer.msg(res.msg, {icon: 2});
        }
    }, 'json');
}

$(document).ready(function() {
    loadFolder(currentFolderId);

    $(document).on('click', function() {
        $('#context-menu').hide();
    });

    $('#check-all').change(function() {
        $('.item-checkbox').prop('checked', $(this).prop('checked'));
        updateBatchActions();
    });
    
    $(document).on('change', '.item-checkbox', function() {
        updateBatchActions();
    });

    var urlParams = new URLSearchParams(window.location.search);
    if(urlParams.get('open_upload') === '1') {
        window.location.href = '../upload.php?folder_id=' + encodeURIComponent(currentFolderId);
    }
});

function closeManageDialog() {
    var dialog = document.getElementById('drive-manage-dialog');
    if (!dialog) return;
    dialog.hidden = true;
    document.removeEventListener('keydown', handleManageDialogKeydown);
}

function handleManageDialogKeydown(event) {
    if (event.key === 'Escape') {
        closeManageDialog();
    }
}

function createManageItem(item) {
    var el;
    if (item.href) {
        el = document.createElement('a');
        el.href = item.href;
        el.target = '_blank';
        el.rel = 'noopener';
        el.addEventListener('click', function() {
            closeManageDialog();
        });
    } else {
        el = document.createElement('button');
        el.type = 'button';
        el.addEventListener('click', function() {
            closeManageDialog();
            item.run();
        });
    }
    el.className = 'drive-manage-item' + (item.danger ? ' danger' : '');
    el.setAttribute('data-action', item.key);
    var iconHtml = '<span class="drive-manage-item-icon"><i class="fa ' + item.icon + '"></i></span>';
    var labelHtml = '<span class="drive-manage-item-body"><strong>' + item.label + '</strong><small>' + item.desc + '</small></span>';
    el.innerHTML = iconHtml + labelHtml + '<i class="fa fa-angle-right drive-manage-item-arrow"></i>';
    return el;
}

function manageItem(type, id, name, sort, hash, hide, pay) {
    var dialog = document.getElementById('drive-manage-dialog');
    var list = document.getElementById('drive-manage-list');
    var title = document.getElementById('drive-manage-title');
    var nameEl = document.getElementById('drive-manage-name');
    var icon = document.getElementById('drive-manage-icon');
    var stateEl = document.getElementById('drive-manage-state');
    if (!dialog || !list) return;
    var isFolder = type === 'folder';
    var isPaid = Number(pay) === 1;
    var isHidden = Number(hide) === 1 || isPaid;
    var items = [];
    title.textContent = isFolder ? '管理文件夹' : '管理文件';
    nameEl.textContent = name || '';
    icon.innerHTML = isFolder ? '<i class="fa fa-folder-open-o"></i>' : '<i class="fa fa-file-o"></i>';
    if (stateEl) {
        if (isFolder) {
            stateEl.hidden = true;
            stateEl.className = 'drive-manage-state';
            stateEl.textContent = '';
        } else {
            stateEl.hidden = false;
            stateEl.className = 'drive-manage-state ' + (isHidden ? 'is-hidden' : 'is-visible');
            stateEl.innerHTML = '<i class="fa ' + (isHidden ? 'fa-eye-slash' : 'fa-eye') + '"></i>' + (isHidden ? '已隐藏' : '显示中');
        }
    }
    if (isFolder) {
        items = [
            {key: 'rename', icon: 'fa-edit', label: '重命名', desc: '修改文件夹名称', run: function() { promptRename('folder', id, name); }},
            {key: 'sort', icon: 'fa-sort-numeric-asc', label: '调整排序', desc: '设置文件夹显示顺序', run: function() { promptSort(id, sort || 0); }},
            {key: 'share', icon: 'fa-share-alt', label: '分享设置', desc: '配置分享链接与访问权限', run: function() { openShareSettings(id); }},
            {key: 'delete', icon: 'fa-trash', label: '删除', desc: '移入回收站', danger: true, run: function() { deleteItem('folder', id); }}
        ];
    } else {
        items = [
            {key: 'view', icon: 'fa-eye', label: '查看文件', desc: '在新窗口打开文件查看页', href: '../file.php?hash=' + encodeURIComponent(hash || '') + '&from=disk'},
            isPaid ? {key: 'hide', icon: 'fa-lock', label: '已隐藏（付费文件）', desc: '付费文件不在文件广场展示，取消付费后可恢复显示', run: function() { layer.msg('付费文件默认为隐藏状态，请先取消付费', {icon: 1}); }} : {key: 'hide', icon: isHidden ? 'fa-eye' : 'fa-eye-slash', label: isHidden ? '显示文件' : '隐藏文件', desc: isHidden ? '当前已隐藏，点击后在列表中显示' : '当前显示中，点击后在列表中隐藏', run: function() { toggleHide(id, null, true); }},
            {key: 'delete', icon: 'fa-trash', label: '删除', desc: '移入回收站', danger: true, run: function() { deleteItem('file', id, hash); }}
        ];
    }
    list.innerHTML = '';
    items.forEach(function(item) {
        list.appendChild(createManageItem(item));
    });
    dialog.hidden = false;
    document.addEventListener('keydown', handleManageDialogKeydown);
}

function promptRename(type, id, name) {
    layer.closeAll('page');
    layer.prompt({title: '重命名', value: name}, function(value, index){
        var act = type == 'folder' ? 'rename' : 'rename_file';
        var data = type == 'folder' ? {folder_id: id, new_name: value} : {file_id: id, new_name: value};
        $.post('../ajax.php?act='+act, data, function(res){
            if(res.code == 0) { 
                layer.msg('重命名成功', {icon: 1, time: 1200}, function(){
                    loadFolder(currentFolderId);
                });
            }
            else layer.msg(res.msg, {icon: 2});
            layer.close(index);
        }, 'json');
    });
}

function promptSort(id, currentSort) {
    layer.closeAll('page');
    layer.prompt({title: '输入排序 (1-999, 小号在前)', value: currentSort}, function(value, index){
        var sort = parseInt(value);
        if(isNaN(sort) || sort < 1 || sort > 999) {
            layer.msg('请输入1-999之间的数字', {icon: 2});
            return;
        }
        $.post('../ajax.php?act=sort', {folder_id: id, sort: sort}, function(res){
            if(res.code == 0) { 
                layer.msg('设置成功', {icon: 1, time: 1200}, function(){
                    loadFolder(currentFolderId);
                });
            }
            else layer.msg(res.msg, {icon: 2});
            layer.close(index);
        }, 'json');
    });
}

function openAddFileDialog() { var dialog=document.getElementById('add-file-dialog'); dialog.hidden=false; document.body.style.overflow='hidden'; dialog.querySelector('.drive-dialog-close').focus(); }
function closeAddFileDialog() { document.getElementById('add-file-dialog').hidden=true; document.body.style.overflow=''; }
function openUploadPage() { closeAddFileDialog(); window.location.href = '../upload.php?folder_id=' + encodeURIComponent(currentFolderId); }
function createFolderFromDialog() { closeAddFileDialog(); createFolder(); }
function openTransferFromDialog() { closeAddFileDialog(); openTransferModal(); }
document.addEventListener('keydown', function(event){ if(event.key==='Escape' && !document.getElementById('add-file-dialog').hidden) closeAddFileDialog(); });

function selectedDriveItems(){var items=[];jQuery('.item-checkbox[data-id]:checked').each(function(){var b=jQuery(this);items.push({type:String(b.data('type')),id:Number(b.data('id')),hash:String(b.data('hash')||''),name:b.closest('tr').find('.name-text').text().trim()});});return items;}
function selectedSingleFile(){var items=selectedDriveItems();if(items.length!==1||items[0].type!=='file'){layer.msg('该操作需要先选择一个文件',{icon:2});return null;}return items[0];}
function updateBatchActions(){var items=selectedDriveItems();jQuery('#batch-actions').hide();jQuery('#selection-action-bar').prop('hidden',items.length===0);jQuery('#selected-item-count').text(items.length);}
function copyDriveText(text,done){if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(text).then(done).catch(function(){layer.prompt({title:'复制分享链接',value:text,formType:0});});}else layer.prompt({title:'复制分享链接',value:text,formType:0});}
function shareSelectedItems(){var item=selectedSingleFile();if(!item)return;jQuery.post('../ajax.php?act=get_file_share_info',{file_id:item.id},function(res){if(res.code!==0){layer.msg(res.msg||'获取分享链接失败',{icon:2});return;}copyDriveText(res.data.share_link,function(){layer.msg('分享链接已复制',{icon:1,time:1600});});},'json');}
function downloadSelectedItems(){var items=selectedDriveItems();if(!items.length)return;if(items.some(function(item){return item.type!=='file';})){layer.msg('下载仅支持文件，请取消文件夹选择后重试',{icon:2});return;}items.forEach(function(item){window.open('../down.php?hash='+encodeURIComponent(item.hash),'_blank');});}
function openSelectedMoreActions(){var item=selectedSingleFile();if(!item)return;layer.open({type:1,title:'更多操作',area:['300px','auto'],shadeClose:true,content:'<div class="drive-more-menu"><button type="button" onclick="renameSelectedFile()"><i class="fa fa-edit"></i>重命名</button><button type="button" onclick="editSelectedFileAnnouncement()"><i class="fa fa-bullhorn"></i>编辑文件公告</button></div>'});}
function renameSelectedFile(){var item=selectedSingleFile();if(!item)return;layer.closeAll();promptRename('file',item.id,item.name);}
function editSelectedFileAnnouncement(){var item=selectedSingleFile();if(!item)return;jQuery.post('../ajax.php?act=get_file_share_info',{file_id:item.id},function(res){if(res.code!==0){layer.msg(res.msg||'读取文件公告失败',{icon:2});return;}var data=res.data,notice=jQuery('<div>').text(data.share_notice||'').html();layer.open({type:1,title:'编辑文件公告',area:['min(92vw,560px)','auto'],content:'<div style="padding:18px"><p style="color:#718096;font-size:13px">公告会显示在该文件的分享页面。</p><textarea id="file-share-notice" class="form-control" rows="7" maxlength="20000" placeholder="输入文件公告（支持 HTML 标签）">'+notice+'</textarea></div>',btn:['保存','取消'],yes:function(index){jQuery.post('../ajax.php?act=set_file_share',{file_id:item.id,share_type:data.share_type,share_notice:jQuery('#file-share-notice').val(),direct_share_enabled:data.direct_share_enabled,normal_share_enabled:data.normal_share_enabled,share_expiry:'keep'},function(saveRes){if(saveRes.code===0){layer.close(index);layer.msg('文件公告已保存',{icon:1});}else layer.msg(saveRes.msg||'保存失败',{icon:2});},'json');}});},'json');}
function batchAction(action) {
    var folderIds = [];
    var fileIds = [];
    
    $('.item-checkbox:checked').each(function(){
        var type = $(this).data('type');
        var id = $(this).data('id');
        if(type == 'folder') folderIds.push(id);
        else fileIds.push(id);
    });
    
    if(folderIds.length == 0 && fileIds.length == 0) {
        layer.msg('请选择要操作的项目', {icon: 2});
        return;
    }
    
    if(action == 'delete') {
        layer.confirm('确定要删除选中的 '+(folderIds.length+fileIds.length)+' 项吗？', {icon: 3}, function(index){
            var loadIndex = layer.load(1);
            $.post('../ajax.php?act=batch_delete', {folder_ids: folderIds, file_ids: fileIds}, function(res){
                layer.close(loadIndex);
                if(res.code == 0) {
                    layer.msg('删除成功', {icon: 1, time: 1400}, function(){
                        loadFolder(currentFolderId);
                        $('#check-all').prop('checked', false);
                        updateBatchActions();
                    });
                } else {
                    layer.msg(res.msg, {icon: 2});
                }
            }, 'json');
            layer.close(index);
        });
    } else if(action == 'move' || action == 'copy') {
        openFolderSelector(function(targetId){
            var loadIndex = layer.load(1);
            var act = action == 'move' ? 'move' : 'batch_copy';
            
            if(action == 'copy' && folderIds.length > 0) {
                layer.msg('暂不支持复制文件夹，仅复制文件', {icon: 2});
                if(fileIds.length == 0) { layer.close(loadIndex); return; }
            }
            
            var data = {target_id: targetId};
            if(action == 'move') {
                data.folder_ids = folderIds;
                data.file_ids = fileIds;
            } else {
                data.file_ids = fileIds;
            }
            
            $.post('../ajax.php?act='+act, data, function(res){
                layer.close(loadIndex);
                if(res.code == 0) {
                    layer.msg('操作成功', {icon: 1, time: 1400}, function(){
                        loadFolder(currentFolderId);
                        $('#check-all').prop('checked', false);
                        updateBatchActions();
                    });
                } else {
                    layer.msg(res.msg, {icon: 2});
                }
            }, 'json');
        });
    }
}

function openSearchModal() {
    layer.prompt({title: '搜索文件', formType: 0}, function(value, index){
        layer.close(index);
        doSearch(value);
    });
}

function doSearch(kw) {
    if(!kw) {
        loadFolder(currentFolderId);
        return;
    }
    
    var loadIndex = layer.load(1);
    $.get('../ajax.php', {act: 'list', kw: kw, t: new Date().getTime()}, function(res) {
        layer.close(loadIndex);
        if(res.code == 0) {
            renderList(res);
            $('#breadcrumb').html('<a href="javascript:loadFolder(0)"><i class="fa fa-home"></i> 根目录</a><span class="separator"><i class="fa fa-angle-right"></i></span><span class="current">搜索结果: "'+kw+'"</span>');
        } else {
            layer.msg(res.msg, {icon: 2});
        }
    }, 'json').fail(function() {
        layer.close(loadIndex);
        layer.msg('搜索失败', {icon: 2});
    });
}

function loadFolder(folderId, callback) {
    currentFolderId = folderId;
    var loadIndex = layer.load(1);
    
    $.get('../ajax.php', {act: 'list', parent_id: folderId, t: new Date().getTime()}, function(res) {
        layer.close(loadIndex);
        if(res.code == 0) {
            renderList(res);
            if (typeof callback === 'function') callback();
        } else {
            layer.msg(res.msg, {icon: 2});
        }
    }, 'json').fail(function() {
        layer.close(loadIndex);
        layer.msg('加载失败', {icon: 2});
    });
}

function driveFileTone(f){
    var type=String(f.type||'').toLowerCase(),name=String(f.name||''),m=name.match(/\.([a-z0-9]+)$/i),ext=(m?m[1]:type).toLowerCase();
    var groups={
        image:['png','jpg','jpeg','gif','bmp','webp','ico','svg','svgz','tif','tiff','heic','avif','psd'],
        video:['mp4','webm','flv','mov','3gp','avi','mpg','mpeg','wmv','mkv','ts','m4v','rmvb','ogv'],
        audio:['mp3','wav','wma','ogg','m4a','flac','ape','aac','mid','aif','au'],
        pdf:['pdf'],
        word:['doc','docx','rtf','wps','odt','xps'],
        excel:['xls','xlsx','ods','csv'],
        ppt:['ppt','pptx','pptm','odp'],
        archive:['zip','7z','rar','tgz','gz','xz','tar','jar','iso','cab','bz2'],
        code:['php','py','js','css','html','htm','json','xml','sql','java','go','c','cpp','h','sh','bat','rb','ts','vue','yml','yaml'],
        text:['txt','log','md','ini','conf','config']
    };
    var icons={image:'fa-file-image-o',video:'fa-file-video-o',audio:'fa-file-audio-o',pdf:'fa-file-pdf-o',word:'fa-file-word-o',excel:'fa-file-excel-o',ppt:'fa-file-powerpoint-o',archive:'fa-file-archive-o',code:'fa-file-code-o',text:'fa-file-text-o',file:'fa-file-o'};
    var tone='file';
    if(type.indexOf('image/')===0) tone='image';
    else if(type.indexOf('video/')===0) tone='video';
    else if(type.indexOf('audio/')===0) tone='audio';
    else { for (var k in groups) { if (groups[k].indexOf(ext)!==-1) { tone=k; break; } } }
    return {tone:tone,icon:icons[tone]||'fa-file-o'};
}

function driveFileVisual(f){
    var meta=driveFileTone(f),images=['png','jpg','jpeg','gif','webp','bmp','svg','avif','heic','ico'];
    var type=String(f.type||'').toLowerCase(),name=String(f.name||''),m=name.match(/\.([a-z0-9]+)$/i),ext=(m?m[1]:type).toLowerCase();
    if(type.indexOf('image/')===0||images.indexOf(ext)!==-1)return '<div class="file-icon is-image image-preview"><img src="../thumb.php?id='+encodeURIComponent(f.id)+'" alt="" loading="lazy"></div>';
    return '<div class="file-icon is-'+meta.tone+'"><i class="fa '+meta.icon+'"></i></div>';
}
function renderList(data) {
    if(data.quota && data.quota.code !== 0) {
        $('#quota-msg').text(data.quota.msg);
        $('#quota-alert').css('display', 'flex');
    } else {
        $('#quota-alert').hide();
    }

    var html = '';
    
    var bcHtml = '<a href="javascript:loadFolder(0)"><i class="fa fa-home"></i> 根目录</a>';
    if(data.path) {
        data.path.forEach(function(p) {
            bcHtml += '<span class="separator"><i class="fa fa-angle-right"></i></span>';
            bcHtml += '<a href="javascript:loadFolder('+p.folder_id+')">'+p.name+'</a>';
        });
    }
    $('#breadcrumb').html(bcHtml);

    if(data.folders && Array.isArray(data.folders)) {
        data.folders.forEach(function(f) {
            html += '<tr oncontextmenu="showContextMenu(event, \'folder\', '+f.folder_id+', \''+f.name+'\')">';
            html += '<td><input type="checkbox" class="item-checkbox" data-type="folder" data-id="'+f.folder_id+'"></td>';
            html += '<td onclick="loadFolder('+f.folder_id+')"><div class="file-name"><div class="folder-icon"><i class="fa fa-folder"></i></div><span class="name-text">'+f.name+'</span></div></td>';
            html += '<td class="file-size">-</td>';
            html += '<td class="file-time">'+f.updated_at+'</td>';
            html += '<td><button class="btn-manage-modern" onclick="event.stopPropagation(); manageItem(\'folder\', '+f.folder_id+', \''+f.name+'\', '+f.sort+')"><i class="fa fa-cog"></i> 管理</button></td>';
            html += '</tr>';
        });
    }

    if(data.files) {
        data.files.forEach(function(f) {
            html += '<tr oncontextmenu="showContextMenu(event, \'file\', '+f.id+', \''+f.name+'\', \''+f.hash+'\')">';
            html += '<td><input type="checkbox" class="item-checkbox" data-type="file" data-id="'+f.id+'" data-hash="'+f.hash+'"></td>';
            html += '<td><a href="../file.php?hash='+f.hash+'&from=disk" target="_blank"><div class="file-name">'+driveFileVisual(f)+'<span class="name-text">'+f.name+'</span>'+((f.hide == 1 || f.pay_enabled == 1) ? '<span class="drive-hidden-badge"><i class="fa fa-eye-slash"></i>已隐藏</span>' : '')+'</div></a></td>';
            html += '<td class="file-size">'+formatSize(f.size)+'</td>';
            html += '<td class="file-time">'+f.addtime+'</td>';
            html += '<td><button class="btn-manage-modern" onclick="event.stopPropagation(); manageItem(\'file\', '+f.id+', \''+f.name+'\', 0, \''+f.hash+'\', '+((f.hide == 1 || f.pay_enabled == 1) ? 1 : 0)+', '+(f.pay_enabled == 1 ? 1 : 0)+')"><i class="fa fa-cog"></i> 管理</button></td>';
            html += '</tr>';
        });
    }
    
    if(html == '') {
        html = '<tr class="empty-row"><td colspan="5"><div class="empty-state"><i class="fa fa-folder-open-o"></i><p>空文件夹</p><span>当前目录还没有文件，点击「添加」上传文件</span></div></td></tr>';
    }

    $('#file-list-body').html(html);
    $('#check-all').prop('checked',false);
    var totalItems = 0;
    if (data.folders && Array.isArray(data.folders)) totalItems += data.folders.length;
    if (data.files && Array.isArray(data.files)) totalItems += data.files.length;
    $('#drive-total').text(totalItems);
    updateBatchActions();
}

function formatSize(size) {
    if (size < 1024) return size + ' B';
    if (size < 1024 * 1024) return (size / 1024).toFixed(2) + ' KB';
    if (size < 1024 * 1024 * 1024) return (size / 1024 / 1024).toFixed(2) + ' MB';
    return (size / 1024 / 1024 / 1024).toFixed(2) + ' GB';
}

function createFolder() {
    layer.prompt({title: '请输入文件夹名称', offset: 'auto'}, function(value, index, elem){
        $.post('../ajax.php?act=create', {name: value, parent_id: currentFolderId}, function(res) {
            if(res.code == 0) {
                layer.msg('创建成功', {icon: 1, time: 1400}, function(){
                    loadFolder(currentFolderId, function() {
                        setTimeout(function(){
                            var $row = $('#file-list-body tr').filter(function() {
                                return $(this).find('td:nth-child(2)').text().trim() === value;
                            });
                            if($row.length > 0) {
                                $row.addClass('new-item-highlight');
                                $('html, body').animate({
                                    scrollTop: $row.offset().top - 100
                                }, 500);
                            }
                        }, 200);
                    });
                });
            } else {
                layer.msg(res.msg, {icon: 2});
            }
            layer.close(index);
        }, 'json');
    });
}

function deleteItem(type, id, hash) {
    var msg = type == 'folder' ? '确定要删除该文件夹及其内容吗？' : '确定要删除该文件吗？';
    layer.confirm(msg, {icon: 3}, function(index){
        if(type == 'folder') {
            $.post('../ajax.php?act=delete', {folder_id: id}, function(res) {
                if(res.code == 0) { 
                    layer.msg('删除成功', {icon: 1, time: 1400}, function(){
                        loadFolder(currentFolderId); 
                        $('#context-menu').hide();
                        closeManageDialog();
                    }); 
                } else {
                    layer.msg(res.msg, {icon: 2});
                }
                layer.close(index);
            }, 'json');
        } else {
            var token = $('#csrf_token').val();
            $.post('../ajax.php?act=deleteFile', {hash: hash, csrf_token: token}, function(res) {
                if(res.code == 0) { 
                    layer.msg('删除成功', {icon: 1, time: 1400}, function(){
                        loadFolder(currentFolderId); 
                        $('#context-menu').hide();
                        closeManageDialog();
                    }); 
                } else {
                    layer.msg(res.msg, {icon: 2});
                }
                layer.close(index);
            }, 'json');
        }
    });
}

function showContextMenu(e, type, id, name, hash) {
    e.preventDefault();
    currentRightClickItem = {type: type, id: id, name: name, hash: hash};
    $('#context-menu').css({
        top: e.pageY + 'px',
        left: e.pageX + 'px'
    }).show();
    
    if (type == 'file') {
        $('#menu-pwd').show();
        $('#menu-copy').show();
    } else {
        $('#menu-pwd').hide();
        $('#menu-copy').hide();
    }
}

function quickAction(action, type, id, name) {
    currentRightClickItem = {type: type, id: id, name: name};
    menuAction(action);
}

function menuAction(action) {
    if(!currentRightClickItem) return;
    var item = currentRightClickItem;
    
    if(action == 'share') {
        if(item.type == 'folder') {
            openShareSettings(item.id);
        } else {
            layer.msg('只有文件夹可以设置分享', {icon: 2});
        }
    } else if(action == 'rename') {
        if(item.type == 'folder') {
            layer.prompt({title: '重命名', value: item.name}, function(value, index){
                $.post('../ajax.php?act=rename', {folder_id: item.id, new_name: value}, function(res){
                    if(res.code == 0) { 
                        layer.msg('重命名成功', {icon: 1, time: 1200}, function(){
                            loadFolder(currentFolderId);
                        }); 
                    }
                    else layer.msg(res.msg, {icon: 2});
                    layer.close(index);
                }, 'json');
            });
        } else {
             layer.prompt({title: '重命名文件', value: item.name}, function(value, index){
                $.post('../ajax.php?act=rename_file', {file_id: item.id, new_name: value}, function(res){
                    if(res.code == 0) { 
                        layer.msg('重命名成功', {icon: 1, time: 1200}, function(){
                            loadFolder(currentFolderId);
                        }); 
                    }
                    else layer.msg(res.msg, {icon: 2});
                    layer.close(index);
                }, 'json');
            });
        }
    } else if(action == 'password') {
         if(item.type == 'file') {
             $.post('../ajax.php?act=get_password', {file_id: item.id}, function(res){
                 var oldPwdVal = '';
                 if(res.code == 0 && res.password) {
                     oldPwdVal = res.password;
                 }
                 
                 layer.open({
                     type: 1,
                     title: '设置/修改密码',
                     content: '<div style="padding:20px"><input type="text" id="old_pwd" class="form-control" placeholder="原密码(若无留空)" value="'+oldPwdVal+'"><br><input type="password" id="new_pwd" class="form-control" placeholder="新密码(留空则清除)"></div>',
                     btn: ['确定', '取消'],
                     yes: function(index, layero){
                         var oldPwd = $('#old_pwd').val();
                         var newPwd = $('#new_pwd').val();
                         $.post('../ajax.php?act=set_password', {file_id: item.id, password: newPwd, old_password: oldPwd}, function(res){
                             if(res.code == 0) { layer.msg('设置成功', {icon: 1, time: 1200}, function(){ layer.close(index); }); }
                             else layer.msg(res.msg, {icon: 2});
                         }, 'json');
                     }
                 });
             }, 'json');
         }
    } else if(action == 'delete') {
        if(item.type == 'folder') deleteItem('folder', item.id);
        else deleteItem('file', item.id, item.hash);
    } else if(action == 'toggle_hide') {
        toggleHide(item.id, null, true);
    } else if(action == 'move' || action == 'copy') {
        openFolderSelector(function(targetId){
            if (action == 'move') {
                 var data = {target_id: targetId};
                 if(item.type == 'folder') data.folder_ids = [item.id];
                 else data.file_ids = [item.id];
                 
                 $.post('../ajax.php?act=move', data, function(res){
                     if(res.code == 0) { 
                         layer.msg('移动成功', {icon: 1, time: 1200}, function(){
                             loadFolder(currentFolderId);
                         }); 
                     }
                     else layer.msg(res.msg, {icon: 2});
                 }, 'json');
            } else if (action == 'copy') {
                 if (item.type == 'file') {
                     $.post('../ajax.php?act=batch_copy', {file_ids: [item.id], target_id: targetId}, function(res){
                         if(res.code == 0) { layer.msg('复制成功', {icon: 1, time: 1200}); loadFolder(currentFolderId); }
                         else layer.msg(res.msg, {icon: 2});
                     }, 'json');
                 } else {
                     layer.msg('暂不支持文件夹复制', {icon: 2});
                 }
            }
        });
    }
}

function openFolderSelector(callback) {
    fsSelectedFolderId = null;
    fsCurrentFolderId = 0;
    
    layer.open({
        type: 1,
        skin: 'layer-no-padding',
        title: '选择目标文件夹',
        area: ['300px', '400px'],
        content: $('#folder-selector-tpl').html(),
        btn: ['确定', '取消'],
        success: function(layero, index){
            loadSelectorFolder(0);
        },
        yes: function(index, layero){
            if (fsSelectedFolderId === null) {
                layer.msg('请选择一个文件夹', {icon: 2});
                return;
            }
            callback(fsSelectedFolderId);
            layer.close(index);
        }
    });
}

function loadSelectorFolder(folderId) {
    fsCurrentFolderId = folderId;
    $('#fs-tree').html('<div style="text-align:center;padding:10px;"><i class="fa fa-spinner fa-spin"></i> 加载中...</div>');
    
    $.get('../ajax.php', {act: 'list', parent_id: folderId}, function(res) {
        if(res.code == 0) {
            var pathStr = '/';
            if (res.path && res.path.length > 0) {
                pathStr = '';
                res.path.forEach(function(p){ pathStr += '/' + p.name; });
            }
            if (res.path && res.path.length > 0) {
                var current = res.path[res.path.length-1];
                fsCurrentParentId = current.parent_id;
            } else {
                fsCurrentParentId = 0;
            }
            
            var $container = $('.layui-layer-content');
            $container.find('#fs-current-path').text(pathStr);
            $container.find('button[onclick*="loadSelectorFolder(fsCurrentParentId)"]').attr('onclick', 'loadSelectorFolder('+fsCurrentParentId+')');

            var html = '';
            html += '<div class="folder-tree-item" onclick="selectFsItem('+folderId+', this)">';
            html += '<i class="fa fa-folder-open"></i> . (当前文件夹)';
            html += '</div>';
            
            if(res.folders) {
                res.folders.forEach(function(f) {
                    html += '<div class="folder-tree-item" onclick="selectFsItem('+f.folder_id+', this)" ondblclick="loadSelectorFolder('+f.folder_id+')">';
                    html += '<i class="fa fa-folder"></i> '+f.name;
                    html += '<button class="btn btn-xs btn-default pull-right" onclick="event.stopPropagation();loadSelectorFolder('+f.folder_id+')">进入</button>';
                    html += '</div>';
                });
            }
            $container.find('#fs-tree').html(html);
        } else {
            $('.layui-layer-content').find('#fs-tree').html('<div class="text-danger">加载失败</div>');
        }
    }, 'json');
}

function selectFsItem(folderId, elem) {
    $('.folder-tree-item').removeClass('selected');
    $(elem).addClass('selected');
    fsSelectedFolderId = folderId;
}

function openShareSettings(folderId) {
    layer.closeAll('page');
    var loadIndex = layer.load(1);
    
    $.post('../ajax.php?act=get_share_info', {folder_id: folderId}, function(res) {
        layer.close(loadIndex);
        if(res.code !== 0) {
            layer.msg(res.msg, {icon: 2});
            return;
        }
        
        var data = res.data;
        var shareUrl = window.location.origin + '/folder.php?key=' + encodeURIComponent(data.share_key);
        
        var html = '<div class="share-settings-modal">';
        html += '<div class="share-settings-scroll">';
        html += '<div class="share-section">';
        html += '<h4><i class="fa fa-link"></i> 分享链接</h4>';
        html += '<div class="share-url-box">';
        html += '<input type="text" id="share_url_input" class="form-control share-url-input" value="' + shareUrl + '" readonly>';
        html += '<button class="btn btn-primary" onclick="copyShareUrl()"><i class="fa fa-copy"></i> 复制</button>';
        html += '</div>';
        html += '</div>';
        
        html += '<div class="share-section">';
        html += '<h4><i class="fa fa-lock"></i> 访问密码</h4>';
        html += '<div class="form-group">';
        html += '<div class="capsule-toggle ' + (data.share_need_pwd ? 'active' : '') + '" id="capsule_toggle">';
        html += '<div class="capsule-switch"></div>';
        html += '<span class="capsule-label">' + (data.share_need_pwd ? '已开启访问密码' : '未开启访问密码') + '</span>';
        html += '</div>';
        html += '<input type="hidden" id="share_need_pwd" value="' + (data.share_need_pwd ? '1' : '0') + '">';
        html += '</div>';
        html += '<div class="pwd-input-area" id="pwd_input_group" style="' + (data.share_need_pwd ? '' : 'display:none;') + '">';
        html += '<div class="pwd-input-header">';
        html += '<i class="fa fa-key"></i>';
        html += '<span>访问密码设置</span>';
        html += '</div>';
        html += '<div class="pwd-input-wrapper">';
        html += '<input type="password" id="share_pwd" class="form-control" placeholder="请输入访问密码" value="' + (data.share_pwd || '') + '">';
        html += '<button type="button" class="pwd-toggle-visible" onclick="togglePwdVisible()" title="显示/隐藏密码">';
        html += '<i class="fa fa-eye" id="pwd_eye_icon"></i>';
        html += '</button>';
        html += '</div>';
        html += '<div class="pwd-hint">';
        html += '<i class="fa fa-info-circle"></i>';
        html += '<span>访问者需要输入此密码才能查看文件夹内容</span>';
        html += '</div>';
        html += '</div>';
        html += '</div>';
        
        html += '<div class="share-section">';
        html += '<h4><i class="fa fa-bullhorn"></i> 公告栏</h4>';
        html += '<div class="form-group">';
        html += '<textarea id="share_notice" class="form-control share-notice-textarea" rows="6" placeholder="在此输入公告内容，支持HTML标签">' + escapeHtml(data.share_notice || '') + '</textarea>';
        html += '<p class="help-block">支持HTML标签，如 &lt;b&gt;加粗&lt;/b&gt;、&lt;i&gt;斜体&lt;/i&gt;、&lt;a href=\"...\"&gt;链接&lt;/a&gt; 等</p>';
        html += '</div>';
        html += '</div>';
        
        html += '<div class="share-section share-preview-section">';
        html += '<h4><i class="fa fa-eye"></i> 公告预览</h4>';
        html += '<div id="notice_preview" class="notice-preview-box">' + (data.share_notice || '<span class="text-muted">暂无公告内容</span>') + '</div>';
        html += '</div>';
        
        html += '</div></div>';
        
        var isMobile = window.innerWidth <= 768;
        layer.open({
            type: 1,
            title: '分享设置 - ' + data.name,
            area: isMobile ? ['90%', '80%'] : ['600px', 'auto'],
            maxHeight: isMobile ? '80vh' : '80vh',
            content: html,
            btn: ['保存设置', '取消'],
            btnAlign: isMobile ? 'c' : 'r',
            yes: function(index, layero) {
                var needPwd = parseInt($('#share_need_pwd').val()) || 0;
                var pwd = $('#share_pwd').val().trim();
                var notice = $('#share_notice').val();
                
                if(needPwd && pwd === '') {
                    layer.msg('已开启访问密码，请填写密码', {icon: 2});
                    return;
                }
                
                var saveIndex = layer.load(1);
                $.post('../ajax.php?act=set_share', {
                    folder_id: folderId,
                    share_need_pwd: needPwd,
                    share_pwd: pwd,
                    share_notice: notice
                }, function(saveRes) {
                    layer.close(saveIndex);
                    if(saveRes.code === 0) {
                        layer.msg('保存成功', {icon: 1, time: 1400}, function() {
                            layer.close(index);
                        });
                    } else {
                        layer.msg(saveRes.msg, {icon: 2});
                    }
                }, 'json');
            },
            success: function(layero, index) {
                $('#capsule_toggle').on('click', function() {
                    var $this = $(this);
                    var $hidden = $('#share_need_pwd');
                    var isActive = $this.hasClass('active');
                    
                    if(isActive) {
                        $this.removeClass('active');
                        $this.find('.capsule-label').text('未开启访问密码');
                        $hidden.val('0');
                        $('#pwd_input_group').slideUp(200);
                    } else {
                        $this.addClass('active');
                        $this.find('.capsule-label').text('已开启访问密码');
                        $hidden.val('1');
                        $('#pwd_input_group').slideDown(200);
                    }
                });
                
                $('#share_notice').on('input', function() {
                    var content = $(this).val();
                    if(content.trim() === '') {
                        $('#notice_preview').html('<span class="text-muted">暂无公告内容</span>');
                    } else {
                        $('#notice_preview').html(content);
                    }
                });
            }
        });
    }, 'json');
}

function copyShareUrl() {
    var input = document.getElementById('share_url_input');
    input.select();
    input.setSelectionRange(0, 99999);
    if(document.execCommand('copy')) {
        layer.msg('链接已复制到剪贴板', {icon: 1, time: 1500});
    } else {
        layer.msg('复制失败，请手动复制', {icon: 2, time: 1500});
    }
}

function escapeHtml(text) {
    var div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function togglePwdVisible() {
    var $input = $('#share_pwd');
    var $icon = $('#pwd_eye_icon');
    var currentType = $input.attr('type');
    
    if(currentType === 'password') {
        $input.attr('type', 'text');
        $icon.removeClass('fa-eye').addClass('fa-eye-slash');
    } else {
        $input.attr('type', 'password');
        $icon.removeClass('fa-eye-slash').addClass('fa-eye');
    }
}

function openTransferModal() {
    var isMobile = window.innerWidth <= 768;
    layer.open({
        type: 1,
        title: '转存文件/文件夹',
        area: isMobile ? ['90%', 'auto'] : ['500px', 'auto'],
        content: '<div class="transfer-modal-content">' +
            '<div class="transfer-input-group">' +
            '<label><i class="fa fa-link"></i> 请粘贴文件/文件夹直链或普通链接</label>' +
            '<input type="text" id="transfer_url" class="form-control transfer-url-input" placeholder="例如: https://example.com/file.php?hash=xxx 或 https://example.com/folder.php?key=xxx">' +
            '</div>' +
            '<div id="transfer_preview" class="transfer-preview"></div>' +
            '<div id="transfer_password_section" class="transfer-password-section">' +
            '<div class="transfer-password-header"><i class="fa fa-lock"></i> 该文件/文件夹已设置访问密码</div>' +
            '<input type="password" id="transfer_password" class="form-control" placeholder="请输入访问密码">' +
            '</div>' +
            '<div id="transfer_progress" class="transfer-progress">' +
            '<div class="transfer-progress-bar"><div id="transfer_progress_fill" class="transfer-progress-fill"></div></div>' +
            '<div id="transfer_progress_text" class="transfer-progress-text">准备中...</div>' +
            '</div>' +
            '</div>',
        btn: ['转存到网盘', '取消'],
        btnAlign: 'c',
        yes: function(index, layero) {
            var url = $('#transfer_url').val().trim();
            var password = $('#transfer_password').val().trim();
            
            if(!url) {
                layer.msg('请输入链接', {icon: 2});
                return;
            }
            
            performTransfer(url, password, index);
        },
        success: function(layero, index) {
            $('#transfer_url').on('input', function() {
                var url = $(this).val().trim();
                if(url.length > 10) {
                    previewTransfer(url);
                } else {
                    $('#transfer_preview').removeClass('show').html('');
                    $('#transfer_password_section').removeClass('show');
                }
            });
        }
    });
}

function previewTransfer(url) {
    var loadIndex = layer.load(1);
    
    $.post('../ajax.php?act=transfer_preview', {url: url}, function(res) {
        layer.close(loadIndex);
        
        if(res.code === 0) {
            var iconClass = res.type === 'folder' ? 'folder' : 'file';
            var icon = res.type === 'folder' ? 'fa-folder' : 'fa-file';
            var html = '<div class="transfer-preview-header"><i class="fa fa-info-circle"></i> 待转存内容</div>' +
                '<div class="transfer-item-info">' +
                '<div class="transfer-item-icon ' + iconClass + '"><i class="fa ' + icon + '"></i></div>' +
                '<div class="transfer-item-details">' +
                '<div class="transfer-item-name">' + escapeHtml(res.name) + '</div>' +
                '<div class="transfer-item-meta">';
            
            if(res.type === 'file') {
                html += formatSize(res.size);
            } else {
                html += '文件夹';
                if(res.folder_count) html += ' · ' + res.folder_count + ' 个子文件夹';
                if(res.file_count) html += ' · ' + res.file_count + ' 个文件';
            }
            
            html += '</div></div></div>';
            
            $('#transfer_preview').html(html).addClass('show');
            
            if(res.need_password) {
                $('#transfer_password_section').addClass('show');
            } else {
                $('#transfer_password_section').removeClass('show');
            }
        } else {
            layer.msg(res.msg, {icon: 2});
            $('#transfer_preview').removeClass('show').html('');
        }
    }, 'json').fail(function() {
        layer.close(loadIndex);
        layer.msg('预览失败，请检查链接是否正确', {icon: 2});
    });
}

function performTransfer(url, password, layerIndex) {
    var loadIndex = layer.load(1, {shade: [0.3, '#000']});
    $('#transfer_progress').addClass('show');
    $('#transfer_progress_fill').css('width', '10%');
    $('#transfer_progress_text').text('正在转存...');
    
    $.post('../ajax.php?act=transfer', {
        url: url,
        password: password,
        target_folder: currentFolderId,
        csrf_token: $('#csrf_token').val()
    }, function(res) {
        layer.close(loadIndex);
        $('#transfer_progress').removeClass('show');
        
        if(res.code === 0) {
            var successCount = res.success_count || 1;
            var failCount = res.fail_count || 0;
            var msg = successCount > 0 ? '成功转存 ' + successCount + ' 个项目' : '';
            if(failCount > 0) msg += (msg ? '，失败 ' + failCount + ' 个' : '失败 ' + failCount + ' 个');
            
            layer.msg(msg, {icon: 1, time: 1400}, function() {
                layer.close(layerIndex);
                loadFolder(currentFolderId);
            });
        } else {
            layer.msg(res.msg, {icon: 2});
        }
    }, 'json').fail(function() {
        layer.close(loadIndex);
        $('#transfer_progress').removeClass('show');
        layer.msg('转存失败，请检查链接或密码是否正确', {icon: 2});
    });
}
</script>
<?php include SYSTEM_ROOT.'footer.php';?>

