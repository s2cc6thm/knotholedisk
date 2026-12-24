<?php
define('IN_ADMIN', true);
include("../includes/common.php");
$title='彩虹外链网盘管理中心';
$pageCss = 'admin-dashboard.css?v=5';
include './head.php';
if($islogin==1){}else exit("<script language='javascript'>window.location.href='./login.php';</script>");
?>
<?php
$mysqlversion=$DB->getColumn("select VERSION()");
$hour = intval(date('G'));
if ($hour < 5) {
    $greeting = '凌晨好';
} elseif ($hour < 9) {
    $greeting = '早上好';
} elseif ($hour < 12) {
    $greeting = '上午好';
} elseif ($hour < 14) {
    $greeting = '中午好';
} elseif ($hour < 18) {
    $greeting = '下午好';
} else {
    $greeting = '晚上好';
}
?>
<div id="popup-notice-modal"></div>
<div class="main-content od-dash">
<div id="browser-notice"></div>

<div class="page-header-section">
    <div class="page-title">
        <div class="page-title-icon"><i class="fa fa-home"></i></div>
        <div class="page-title-text">
            <h1>后台首页</h1>
            <p class="od-subline">
                <span class="od-greeting"><?php echo $greeting; ?>，<b><?php echo htmlspecialchars($conf['admin_user']); ?></b></span>
                <span class="od-sep"></span>
                <span class="od-chip"><i class="fa fa-tag"></i>v<?php echo htmlspecialchars(APP_VERSION); ?></span>
                <span class="od-chip"><i class="fa fa-calendar-o"></i><?php echo date('Y-m-d'); ?></span>
                <span class="od-chip"><i class="fa fa-clock-o"></i><?php echo date('H:i'); ?></span>
            </p>
        </div>
    </div>
    <div class="od-badges">
        <span class="od-badge od-badge--brand"><i class="fa fa-code"></i> PHP <?php echo htmlspecialchars(phpversion()); ?></span>
        <span class="od-badge od-badge--neutral"><i class="fa fa-database"></i> MySQL <?php echo htmlspecialchars($mysqlversion); ?></span>
        <span class="od-badge od-badge--neutral"><i class="fa fa-server"></i> <?php echo htmlspecialchars((string) $_SERVER['SERVER_SOFTWARE']); ?></span>
        <?php if (is_https()) { ?>
        <span class="od-badge od-badge--green"><i class="fa fa-lock"></i> HTTPS 已启用</span>
        <?php } else { ?>
        <span class="od-badge od-badge--amber"><i class="fa fa-unlock-alt"></i> 未启用 HTTPS</span>
        <?php } ?>
    </div>
</div>

<div class="od-stats">
    <a class="od-stat" href="./file.php">
        <div class="od-stat-head">
            <span class="od-stat-icon is-blue"><i class="fa fa-cloud"></i></span>
            <span class="od-badge od-badge--blue">文件总数</span>
        </div>
        <div class="od-stat-num" id="count1">0</div>
        <span class="od-stat-more">查看文件<i class="fa fa-angle-right"></i></span>
    </a>
    <a class="od-stat" href="./file.php">
        <div class="od-stat-head">
            <span class="od-stat-icon is-green"><i class="fa fa-cloud-upload"></i></span>
            <span class="od-badge od-badge--green">今日上传</span>
        </div>
        <div class="od-stat-num" id="count2">0</div>
        <span class="od-stat-more">查看文件<i class="fa fa-angle-right"></i></span>
    </a>
    <a class="od-stat" href="./file.php">
        <div class="od-stat-head">
            <span class="od-stat-icon is-amber"><i class="fa fa-inbox"></i></span>
            <span class="od-badge od-badge--amber">昨日上传</span>
        </div>
        <div class="od-stat-num" id="count3">0</div>
        <span class="od-stat-more">查看文件<i class="fa fa-angle-right"></i></span>
    </a>
    <a class="od-stat" href="./user.php">
        <div class="od-stat-head">
            <span class="od-stat-icon is-violet"><i class="fa fa-users"></i></span>
            <span class="od-badge od-badge--violet">用户总数</span>
        </div>
        <div class="od-stat-num" id="count4">0</div>
        <span class="od-stat-more">查看用户<i class="fa fa-angle-right"></i></span>
    </a>
</div>

<div class="od-grid">
    <section class="od-card">
        <header class="od-card-head">
            <span class="od-card-icon is-amber"><i class="fa fa-bullhorn"></i></span>
            <h2>系统公告</h2>
            <button type="button" class="od-card-refresh" id="refreshNoticeBtn" title="刷新公告" aria-label="刷新公告">
                <i class="fa fa-refresh"></i>
            </button>
        </header>
        <div class="od-card-body" id="checkupdate">
            <div class="notice-load">
                <div class="notice-load-icon"><i class="fa fa-spinner"></i></div>
                <span class="notice-load-text">正在加载公告…</span>
            </div>
        </div>
    </section>
    <section class="od-card">
        <header class="od-card-head">
            <span class="od-card-icon is-brand"><i class="fa fa-server"></i></span>
            <h2>服务器信息</h2>
        </header>
        <ul class="od-list">
            <li class="od-list-item">
                <span class="od-list-label">程序版本</span>
                <span class="od-list-values">
                    <span class="od-pill">v<?php echo htmlspecialchars(APP_VERSION); ?></span>
                    <span class="od-pill od-pill--muted">#<?php echo htmlspecialchars((string) VERSION_CODE); ?></span>
                </span>
            </li>
            <li class="od-list-item">
                <span class="od-list-label">PHP 版本</span>
                <span class="od-list-values">
                    <span class="od-pill"><?php echo htmlspecialchars(phpversion()); ?></span>
                    <span class="od-pill od-pill--muted"><?php echo ini_get('safe_mode') ? '线程安全' : '非线程安全'; ?></span>
                </span>
            </li>
            <li class="od-list-item">
                <span class="od-list-label">MySQL 版本</span>
                <span class="od-list-values"><span class="od-pill"><?php echo htmlspecialchars($mysqlversion); ?></span></span>
            </li>
            <li class="od-list-item">
                <span class="od-list-label">WEB 软件</span>
                <span class="od-list-values"><span class="od-pill"><?php echo htmlspecialchars((string) $_SERVER['SERVER_SOFTWARE']); ?></span></span>
            </li>
            <li class="od-list-item">
                <span class="od-list-label">服务器时间</span>
                <span class="od-list-values"><span class="od-pill"><?php echo $date; ?></span></span>
            </li>
            <li class="od-list-item">
                <span class="od-list-label">POST 数据上限</span>
                <span class="od-list-values"><span class="od-pill"><?php echo htmlspecialchars(ini_get('post_max_size')); ?></span></span>
            </li>
            <li class="od-list-item">
                <span class="od-list-label">单文件上传上限</span>
                <span class="od-list-values"><span class="od-pill"><?php echo htmlspecialchars(ini_get('upload_max_filesize')); ?></span></span>
            </li>
        </ul>
    </section>
</div>
</div>
<script>
$(document).ready(function(){
    $.ajax({
        type : "GET",
        url : "ajax.php?act=getcount",
        dataType : 'json',
        async: true,
        success : function(data) {
            $('#count1').html(data.count1);
            $('#count2').html(data.count2);
            $('#count3').html(data.count3);
            $('#count4').html(data.count4);
        }
    });

    function escapeHtml(text) {
        return String(text == null ? '' : text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function formatMultiline(text) {
        return escapeHtml(text).replace(/\r\n|\r|\n/g, '<br>');
    }

    function sanitizeUrl(url) {
        if (!url || typeof url !== 'string') return '';
        var trimmed = $.trim(url);
        return /^https?:\/\//i.test(trimmed) ? trimmed : '';
    }

    function sanitizePopupKey(id) {
        return String(id || '').replace(/[^a-zA-Z0-9_-]/g, '');
    }

    function isPopupDismissed(id) {
        var key = sanitizePopupKey(id);
        if (!key) return false;
        var name = 'popup_notice_' + key;
        if (document.cookie.indexOf(name + '=1') !== -1) return true;
        try {
            return window.localStorage && window.localStorage.getItem(name) === '1';
        } catch (e) {
            return false;
        }
    }

    function markPopupDismissed(id) {
        var key = sanitizePopupKey(id);
        if (!key) return;
        var name = 'popup_notice_' + key;
        var expires = new Date(Date.now() + 365 * 86400 * 1000).toUTCString();
        document.cookie = name + '=1; expires=' + expires + '; path=/; SameSite=Lax';
        try {
            if (window.localStorage) window.localStorage.setItem(name, '1');
        } catch (e) {
        }
    }

    function renderNotices(notices) {
        var html = '<div class="notice-list">';
        var count = 0;
        for (var i = 0; i < notices.length; i++) {
            var item = notices[i] || {};
            var title = item.title ? escapeHtml(item.title) : '';
            var content = item.content ? formatMultiline(item.content) : '';
            var link = sanitizeUrl(item.url);
            if (!title && !content) continue;
            count++;
            html += '<div class="notice-item">';
            if (title) {
                html += '<div class="notice-item-head"><span class="notice-item-title">' + title + '</span></div>';
            }
            if (content) {
                html += '<div class="notice-item-body">' + content + '</div>';
            }
            if (link) {
                html += '<a class="notice-item-link" href="' + escapeHtml(link) + '" target="_blank" rel="noopener noreferrer">查看详情 <i class="fa fa-angle-right"></i></a>';
            }
            html += '</div>';
        }
        html += '</div>';
        return count > 0 ? html : '';
    }

    function syncNoticeListHeight() {
        var list = document.querySelector('#checkupdate .notice-list');
        if (!list) return;
        var items = [];
        for (var i = 0; i < list.children.length; i++) {
            if (list.children[i].classList.contains('notice-item')) {
                items.push(list.children[i]);
            }
        }
        if (items.length <= 3) {
            list.classList.remove('is-scrollable');
            list.style.maxHeight = '';
            return;
        }
        var listRect = list.getBoundingClientRect();
        var thirdRect = items[2].getBoundingClientRect();
        var maxHeight = Math.ceil(thirdRect.bottom - listRect.top + list.scrollTop);
        if (maxHeight > 0) {
            list.classList.add('is-scrollable');
            list.style.maxHeight = maxHeight + 'px';
        }
    }

    function loadNotices(forceRefresh) {
        var $btn = $('#refreshNoticeBtn');
        $btn.addClass('is-loading').prop('disabled', true);
        if (forceRefresh) {
            $("#checkupdate").html('<div class="notice-load"><div class="notice-load-icon"><i class="fa fa-spinner"></i></div><span class="notice-load-text">正在刷新公告…</span></div>');
        }
        $.ajax({
            url: 'ajax.php?act=get_update_notice' + (forceRefresh ? '&refresh=1' : ''),
            type: 'get',
            dataType: 'json',
            success: function(data){
                if(data && data.code === 0 && $.isArray(data.data) && data.data.length > 0){
                    var rendered = renderNotices(data.data);
                    if (rendered) {
                        $("#checkupdate").html(rendered);
                        syncNoticeListHeight();
                        if (document.fonts && document.fonts.ready && typeof document.fonts.ready.then === 'function') {
                            document.fonts.ready.then(syncNoticeListHeight);
                        }
                        return;
                    }
                }
                if(data && data.code === 0){
                    $("#checkupdate").html('<div class="notice-none"><div class="notice-none-icon"><i class="fa fa-bell-slash"></i></div><span class="notice-none-text">暂无公告</span><span class="notice-none-hint">稍后再来看看吧</span></div>');
                }else{
                    var errText = (data && data.msg) ? escapeHtml(data.msg) : '请检查网络连接后重试';
                    $("#checkupdate").html('<div class="notice-err"><div class="notice-err-icon"><i class="fa fa-exclamation-circle"></i></div><span class="notice-err-text">加载失败</span><span class="notice-err-hint">' + errText + '</span></div>');
                }
            },
            error: function(){
                $("#checkupdate").html('<div class="notice-err"><div class="notice-err-icon"><i class="fa fa-exclamation-circle"></i></div><span class="notice-err-text">加载失败</span><span class="notice-err-hint">请检查网络连接后重试</span></div>');
            },
            complete: function(){
                $btn.removeClass('is-loading').prop('disabled', false);
            }
        });
    }

    function loadPopupNotice(forceRefresh) {
        if ($("#popupNoticeModal").length) return;
        $.ajax({
            url: 'ajax.php?act=get_popup_notice' + (forceRefresh ? '&refresh=1' : ''),
            type: 'get',
            dataType: 'json',
            success: function(data){
                if(!data || data.code !== 0 || !data.data) return;
                var popup = data.data;
                if (isPopupDismissed(popup.id)) return;
                var title = escapeHtml(popup.title ? popup.title : '系统通知');
                var content = formatMultiline(popup.content ? popup.content : '');
                var link = sanitizeUrl(popup.url);
                var linkText = escapeHtml(popup.url_text ? popup.url_text : '查看详情');
                var footerLink = link ? '<a class="popup-notice-btn-link" href="' + escapeHtml(link) + '" target="_blank" rel="noopener noreferrer">' + linkText + ' <i class="fa fa-external-link"></i></a>' : '';
                var html = '<div class="popup-notice-modal-wrapper" id="popupNoticeModal" role="dialog" aria-modal="true" aria-labelledby="popupNoticeTitle">' +
                    '<div class="popup-notice-modal">' +
                    '<div class="popup-notice-header">' +
                    '<div class="popup-notice-icon"><i class="fa fa-bell-o"></i></div>' +
                    '<h4 class="popup-notice-title" id="popupNoticeTitle">' + title + '</h4>' +
                    '<button type="button" class="popup-notice-close" id="popupNoticeX" aria-label="关闭"><i class="fa fa-times"></i></button>' +
                    '</div>' +
                    '<div class="popup-notice-body">' +
                    '<div class="popup-notice-content">' + content + '</div>' +
                    '</div>' +
                    '<div class="popup-notice-footer">' +
                    footerLink +
                    '<button type="button" class="popup-notice-btn-confirm" id="popupNoticeConfirm">我知道了</button>' +
                    '</div>' +
                    '</div>' +
                    '</div>';
                $("#popup-notice-modal").html(html);

                var closed = false;
                function closePopup() {
                    if (closed) return;
                    closed = true;
                    markPopupDismissed(popup.id);
                    $(document).off('keydown.popupNotice');
                    $("#popupNoticeModal").removeClass('show');
                    setTimeout(function() {
                        $("#popup-notice-modal").html('');
                    }, 220);
                }

                setTimeout(function() {
                    $("#popupNoticeModal").addClass('show');
                }, 60);

                $("#popupNoticeConfirm, #popupNoticeX").on('click', closePopup);
                $("#popupNoticeModal").on('click', function(e) {
                    if (e.target === this) closePopup();
                });
                $(document).on('keydown.popupNotice', function(e) {
                    if (e.key === 'Escape') closePopup();
                });
            }
        });
    }

    $(window).on('resize', syncNoticeListHeight);

    $('#refreshNoticeBtn').on('click', function(){
        loadNotices(true);
        loadPopupNotice(true);
    });

    loadNotices(false);
    loadPopupNotice(false);
});
</script>
<script>
function speedModeNotice(){
    var ua = window.navigator.userAgent;
    if(ua.indexOf('Windows NT')>-1 && ua.indexOf('Trident/')>-1){
        var html = "<div class=\"panel panel-default\"><div class=\"panel-body\">当前浏览器是兼容模式，为确保后台功能正常使用，请切换到<b style='color:#51b72f'>极速模式</b>！<br>操作方法：点击浏览器地址栏右侧的IE符号<b style='color:#51b72f;'><i class='fa fa-internet-explorer fa-fw'></i></b>→选择“<b style='color:#51b72f;'><i class='fa fa-flash fa-fw'></i></b><b style='color:#51b72f;'>极速模式</b>”</div></div>";
        $("#browser-notice").html(html)
    }
}
speedModeNotice();
</script>
