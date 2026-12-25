(function (window, document, $) {
    'use strict';

    const KD = window.KD || {};

    function formatMultiline(text) {
        return KD.escapeHtml(text).replace(/\r\n|\r|\n/g, '<br>');
    }

    function sanitizeUrl(url) {
        if (!url || typeof url !== 'string') return '';
        const trimmed = $.trim(url);
        return /^https?:\/\//i.test(trimmed) ? trimmed : '';
    }

    function sanitizePopupKey(id) {
        return String(id || '').replace(/[^a-zA-Z0-9_-]/g, '');
    }

    function isPopupDismissed(id) {
        const key = sanitizePopupKey(id);
        if (!key) return false;
        const name = 'popup_notice_' + key;
        if (document.cookie.indexOf(name + '=1') !== -1) return true;
        try {
            return window.localStorage && window.localStorage.getItem(name) === '1';
        } catch (e) {
            return false;
        }
    }

    function markPopupDismissed(id) {
        const key = sanitizePopupKey(id);
        if (!key) return;
        const name = 'popup_notice_' + key;
        const expires = new Date(Date.now() + 365 * 86400 * 1000).toUTCString();
        document.cookie = name + '=1; expires=' + expires + '; path=/; SameSite=Lax';
        try {
            if (window.localStorage) window.localStorage.setItem(name, '1');
        } catch (e) {}
    }

    function renderNotices(notices) {
        let html = '<div class="notice-list">';
        let count = 0;
        for (let i = 0; i < notices.length; i++) {
            const item = notices[i] || {};
            const title = item.title ? KD.escapeHtml(item.title) : '';
            const content = item.content ? formatMultiline(item.content) : '';
            const link = sanitizeUrl(item.url);
            if (!title && !content) continue;
            count++;
            html += '<div class="notice-item">';
            if (title) {
                html += '<div class="notice-item-head">' +
                    '<span class="notice-item-title">' + title + '</span>' +
                    '</div>';
            }
            if (content) {
                html += '<div class="notice-item-body">' + content + '</div>';
            }
            if (link) {
                html += '<a class="notice-item-link" href="' + KD.escapeAttr(link) + '" ' +
                    'target="_blank" rel="noopener noreferrer">' +
                    '查看详情 <i class="fa fa-angle-right"></i></a>';
            }
            html += '</div>';
        }
        html += '</div>';
        return count > 0 ? html : '';
    }

    function syncNoticeListHeight() {
        const list = document.querySelector('#checkupdate .notice-list');
        if (!list) return;
        const items = [];
        for (let i = 0; i < list.children.length; i++) {
            if (list.children[i].classList.contains('notice-item')) {
                items.push(list.children[i]);
            }
        }
        if (items.length <= 3) {
            list.classList.remove('is-scrollable');
            list.style.maxHeight = '';
            return;
        }
        const listRect = list.getBoundingClientRect();
        const thirdRect = items[2].getBoundingClientRect();
        const maxHeight = Math.ceil(thirdRect.bottom - listRect.top + list.scrollTop);
        if (maxHeight > 0) {
            list.classList.add('is-scrollable');
            list.style.maxHeight = maxHeight + 'px';
        }
    }

    function buildNoticeErrorHtml(errText) {
        return '<div class="notice-err">' +
            '<div class="notice-err-icon"><i class="fa fa-exclamation-circle"></i></div>' +
            '<span class="notice-err-text">加载失败</span>' +
            '<span class="notice-err-hint">' + errText + '</span>' +
            '</div>';
    }

    function loadNotices(forceRefresh) {
        const $btn = $('#refreshNoticeBtn');
        $btn.addClass('is-loading').prop('disabled', true);
        if (forceRefresh) {
            $('#checkupdate').html(
                '<div class="notice-load">' +
                '<div class="notice-load-icon"><i class="fa fa-spinner"></i></div>' +
                '<span class="notice-load-text">正在刷新公告…</span>' +
                '</div>'
            );
        }
        $.ajax({
            url: 'ajax.php?act=get_update_notice' + (forceRefresh ? '&refresh=1' : ''),
            type: 'get',
            dataType: 'json',
            success: function (data) {
                if (data && data.code === 0 && $.isArray(data.data) && data.data.length > 0) {
                    const rendered = renderNotices(data.data);
                    if (rendered) {
                        $('#checkupdate').html(rendered);
                        syncNoticeListHeight();
                        if (document.fonts && document.fonts.ready && typeof document.fonts.ready.then === 'function') {
                            document.fonts.ready.then(syncNoticeListHeight);
                        }
                        return;
                    }
                }
                if (data && data.code === 0) {
                    $('#checkupdate').html(
                        '<div class="notice-none">' +
                        '<div class="notice-none-icon"><i class="fa fa-bell-slash"></i></div>' +
                        '<span class="notice-none-text">暂无公告</span>' +
                        '<span class="notice-none-hint">稍后再来看看吧</span>' +
                        '</div>'
                    );
                } else {
                    const errText = (data && data.msg) ? KD.escapeHtml(data.msg) : '请检查网络连接后重试';
                    $('#checkupdate').html(buildNoticeErrorHtml(errText));
                }
            },
            error: function () {
                $('#checkupdate').html(buildNoticeErrorHtml('请检查网络连接后重试'));
            },
            complete: function () {
                $btn.removeClass('is-loading').prop('disabled', false);
            }
        });
    }

    function loadPopupNotice(forceRefresh) {
        if ($('#popupNoticeModal').length) return;
        $.ajax({
            url: 'ajax.php?act=get_popup_notice' + (forceRefresh ? '&refresh=1' : ''),
            type: 'get',
            dataType: 'json',
            success: function (data) {
                if (!data || data.code !== 0 || !data.data) return;
                const popup = data.data;
                if (isPopupDismissed(popup.id)) return;
                const title = KD.escapeHtml(popup.title ? popup.title : '系统通知');
                const content = formatMultiline(popup.content ? popup.content : '');
                const link = sanitizeUrl(popup.url);
                const linkText = KD.escapeHtml(popup.url_text ? popup.url_text : '查看详情');
                const footerLink = link
                    ? '<a class="popup-notice-btn-link" href="' + KD.escapeAttr(link) + '" ' +
                        'target="_blank" rel="noopener noreferrer">' +
                        linkText + ' <i class="fa fa-external-link"></i></a>'
                    : '';
                const html = '<div class="popup-notice-modal-wrapper" id="popupNoticeModal" ' +
                    'role="dialog" aria-modal="true" aria-labelledby="popupNoticeTitle">' +
                    '<div class="popup-notice-modal">' +
                    '<div class="popup-notice-header">' +
                    '<div class="popup-notice-icon"><i class="fa fa-bell-o"></i></div>' +
                    '<h4 class="popup-notice-title" id="popupNoticeTitle">' + title + '</h4>' +
                    '<button type="button" class="popup-notice-close" id="popupNoticeX" ' +
                    'aria-label="关闭"><i class="fa fa-times"></i></button>' +
                    '</div>' +
                    '<div class="popup-notice-body">' +
                    '<div class="popup-notice-content">' + content + '</div>' +
                    '</div>' +
                    '<div class="popup-notice-footer">' +
                    footerLink +
                    '<button type="button" class="popup-notice-btn-confirm" ' +
                    'id="popupNoticeConfirm">我知道了</button>' +
                    '</div>' +
                    '</div>' +
                    '</div>';
                $('#popup-notice-modal').html(html);
                let closed = false;
                function closePopup() {
                    if (closed) return;
                    closed = true;
                    markPopupDismissed(popup.id);
                    $(document).off('keydown.popupNotice');
                    $('#popupNoticeModal').removeClass('show');
                    setTimeout(function () {
                        $('#popup-notice-modal').html('');
                    }, 220);
                }
                setTimeout(function () {
                    $('#popupNoticeModal').addClass('show');
                }, 60);
                $('#popupNoticeConfirm, #popupNoticeX').on('click', closePopup);
                $('#popupNoticeModal').on('click', function (e) {
                    if (e.target === this) closePopup();
                });
                $(document).on('keydown.popupNotice', function (e) {
                    if (e.key === 'Escape') closePopup();
                });
            }
        });
    }

    function speedModeNotice() {
        const ua = window.navigator.userAgent;
        if (ua.indexOf('Windows NT') > -1 && ua.indexOf('Trident/') > -1) {
            const html = '<div class="panel panel-default">' +
                '<div class="panel-body">' +
                '当前浏览器是兼容模式，为确保后台功能正常使用，请切换到' +
                '<b style="color:#51b72f">极速模式</b>！<br>' +
                '操作方法：点击浏览器地址栏右侧的IE符号' +
                '<b style="color:#51b72f;"><i class="fa fa-internet-explorer fa-fw"></i></b>→选择“' +
                '<b style="color:#51b72f;"><i class="fa fa-flash fa-fw"></i></b>' +
                '<b style="color:#51b72f;">极速模式</b>”' +
                '</div></div>';
            $('#browser-notice').html(html);
        }
    }

    $(document).ready(function () {
        $.ajax({
            type: 'GET',
            url: 'ajax.php?act=getcount',
            dataType: 'json',
            async: true,
            success: function (data) {
                $('#count1').text(data.count1);
                $('#count2').text(data.count2);
                $('#count3').text(data.count3);
                $('#count4').text(data.count4);
            }
        });
        $(window).on('resize', syncNoticeListHeight);
        $('#refreshNoticeBtn').on('click', function () {
            loadNotices(true);
            loadPopupNotice(true);
        });
        loadNotices(false);
        loadPopupNotice(false);
    });

    speedModeNotice();
})(window, document, window.jQuery);
