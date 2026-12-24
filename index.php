<?php
if (version_compare(PHP_VERSION, '7.1.0', '<')) {
    die('require PHP >= 7.1 !');
}
include("./includes/common.php");

if (isset($_GET['m']) && $_GET['m'] == 'mine') {
    header('Location: tour/index.php');
    exit;
}

$title = $conf['title'];
$hostedFiles = (int) $DB->getColumn("SELECT COUNT(*) FROM pre_file");
$downloadCount = (int) $DB->getColumn("SELECT COALESCE(SUM(`count`),0) FROM pre_file");
$registeredUsers = (int) $DB->getColumn("SELECT COUNT(*) FROM pre_user");

include SYSTEM_ROOT.'header.php';
?>
<style>
body.is-home #cb-main {
    display: flex;
    flex-direction: column;
}

body.is-home #cb-main .main-content {
    flex: 1 0 auto;
    display: flex;
    flex-direction: column;
}

body.is-home .cb-hero-bubbles {
    flex: 1 0 auto;
    display: flex;
    align-items: center;
}

.cb-home-hero-inner {
    position: relative;
    z-index: 1;
    width: 100%;
    max-width: 1260px;
    margin: 0 auto;
    padding: clamp(40px, 6vh, 64px) 24px;
    display: grid;
    grid-template-columns: minmax(0, 7fr) minmax(0, 5fr);
    gap: 32px;
    align-items: center;
}

.cb-home-lead {
    min-width: 0;
}

.cb-home-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 28px;
    padding: 0 12px;
    border-radius: 999px;
    background-color: var(--cb-primary-soft);
    color: var(--cb-primary-dark);
    font-size: 12px;
    font-weight: 700;
    margin-bottom: 16px;
    white-space: nowrap;
}

.cb-home-lead h1 {
    margin: 0 0 12px;
    font-size: 36px;
    font-weight: 700;
    line-height: 1.25;
    color: var(--cb-heading);
    white-space: normal;
}

.cb-home-lead p {
    margin: 0 0 28px;
    font-size: 16px;
    font-weight: 500;
    line-height: 1.65;
    color: var(--cb-muted);
    max-width: 56ch;
}

.cb-home-cta {
    display: flex;
    flex-direction: row;
    flex-wrap: nowrap;
    align-items: center;
    gap: 12px;
}

.cb-home-stats {
    display: flex;
    align-items: center;
    padding: 8px 0;
}

.cb-home-stats-text {
    margin: 0;
    font-size: 22px;
    font-weight: 500;
    line-height: 1.6;
    color: var(--cb-heading);
}

.cb-home-stat-line {
    display: block;
}

.cb-home-stat {
    white-space: nowrap;
}

.cb-home-stat-number {
    display: inline-block;
    padding: 0 2px;
    font-size: 1.32em;
    font-weight: 700;
    line-height: 1.2;
    color: var(--cb-primary);
    font-variant-numeric: tabular-nums;
}

.cb-features-head {
    position: relative;
    z-index: 1;
    width: 100%;
    max-width: 1400px;
    margin: 0 auto;
    padding: 40px 32px 0;
    text-align: center;
}

.cb-features-eyebrow {
    display: inline-block;
    margin-bottom: 10px;
    padding: 4px 12px;
    border-radius: 999px;
    background-color: var(--cb-surface);
    border: 1px solid var(--cb-border);
    color: var(--cb-primary);
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 0.08em;
}

.cb-features-head h2 {
    display: block;
    margin: 0;
    font-size: 28px;
    font-weight: 700;
    line-height: 1.35;
    color: var(--cb-heading);
}

.cb-features-head p {
    margin: 12px auto 0;
    max-width: 52ch;
    font-size: 15px;
    font-weight: 500;
    line-height: 1.65;
    color: var(--cb-muted);
}

.cb-features-inner {
    position: relative;
    z-index: 1;
    width: 100%;
    max-width: 1400px;
    margin: 0 auto;
    padding: 32px 32px 48px;
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 28px;
    text-align: center;
}

.cb-feature-item {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    min-height: 304px;
    padding: 32px 28px 36px;
    border-radius: var(--cb-radius-lg);
    background-color: var(--cb-surface);
    border: 1px solid var(--cb-border);
    box-shadow: var(--cb-shadow);
}

.cb-feature-item h3 {
    margin: 0 0 10px;
    font-size: 22px;
    font-weight: 700;
    color: var(--cb-heading);
    white-space: normal;
}

.cb-feature-item p {
    margin: 0 auto;
    font-size: 15px;
    font-weight: 500;
    line-height: 1.7;
    color: var(--cb-muted);
    max-width: 36ch;
}

@media (max-width: 1023.98px) {
    .cb-home-hero-inner {
        grid-template-columns: minmax(0, 1fr);
        padding: 48px 24px;
        text-align: center;
    }

    .cb-home-lead p {
        margin-left: auto;
        margin-right: auto;
    }

    .cb-home-cta {
        justify-content: center;
    }

    .cb-home-stats {
        justify-content: center;
        text-align: center;
    }

    .cb-features-head {
        padding: 36px 24px 0;
    }

    .cb-features-inner {
        grid-template-columns: minmax(0, 1fr);
        padding: 24px 24px 36px;
        gap: 16px;
    }

    .cb-feature-item {
        min-height: 0;
        padding: 24px 20px 28px;
    }
}

@media (max-width: 639.98px) {
    .cb-home-hero-inner {
        padding: 36px 16px 40px;
        gap: 24px;
    }

    .cb-home-lead h1 {
        font-size: 26px;
    }

    .cb-home-lead p {
        font-size: 14px;
        margin-bottom: 20px;
    }

    .cb-home-cta {
        gap: 8px;
    }

    .cb-home-cta .cb-btn-lg {
        min-height: 44px;
        padding: 0 12px;
        font-size: 13px;
    }

    .cb-home-stats-text {
        font-size: 16px;
        line-height: 1.8;
    }

    .cb-features-head {
        padding: 30px 16px 0;
    }

    .cb-features-head h2 {
        font-size: 22px;
    }

    .cb-features-inner {
        padding: 20px 16px 30px;
    }

    .cb-feature-item {
        padding: 22px 16px 24px;
    }

    .cb-feature-item h3 {
        font-size: 20px;
    }

    .cb-feature-item p {
        font-size: 14px;
    }
}
</style>

<section class="cb-hero-bubbles">
    <span class="cb-bubble cb-bubble-lg cb-bg-warning" style="top: 20%; left: 10%;"></span>
    <span class="cb-bubble cb-bg-success" style="top: 20%; left: 80%;"></span>
    <span class="cb-bubble cb-bubble-sm cb-bg-corporate" style="top: 40%; left: 25%;"></span>
    <span class="cb-bubble cb-bubble-lg cb-bg-earth" style="top: 10%; left: 20%;"></span>
    <span class="cb-bubble cb-bubble-lg cb-bg-pulse" style="top: 30%; left: 90%;"></span>
    <span class="cb-bubble cb-bubble-lg cb-bg-danger" style="top: 35%; left: 20%;"></span>
    <span class="cb-bubble cb-bubble-lg cb-bg-warning" style="top: 60%; left: 35%;"></span>
    <span class="cb-bubble cb-bg-info" style="top: 60%; left: 80%;"></span>
    <span class="cb-bubble cb-bubble-lg cb-bg-flat" style="top: 75%; left: 70%;"></span>
    <span class="cb-bubble cb-bubble-lg cb-bg-earth" style="top: 75%; left: 10%;"></span>
    <span class="cb-bubble cb-bg-elegance" style="top: 90%; left: 90%;"></span>

    <div class="cb-home-hero-inner">
        <div class="cb-home-lead">
            <span class="cb-home-badge"><i class="fa fa-cloud"></i> 云端文件存储与分发平台</span>
            <h1><?php echo htmlspecialchars((string)$conf['title']); ?></h1>
            <p><?php echo htmlspecialchars((string)($conf['description'] ?: '高速上传、安全托管与一键分享，为个人与团队提供简洁可靠的云端文件空间。')); ?></p>
            <?php if(!$islogin2){ ?>
            <div class="cb-home-cta">
                <a class="cb-btn cb-btn-alt-primary cb-btn-lg" href="<?php echo !empty($conf['userlogin']) ? 'user/index.php' : 'tour/index.php'; ?>">
                    <i class="fa fa-arrow-right cb-icon-muted"></i>
                    <span>立即开始</span>
                </a>
            </div>
            <?php } ?>
        </div>

        <div class="cb-home-stats" aria-label="站点统计">
            <p class="cb-home-stats-text">
                <span class="cb-home-stat-line">本站已为 <span class="cb-home-stat"><strong class="cb-home-stat-number" data-count-to="<?php echo $registeredUsers; ?>"><?php echo number_format($registeredUsers); ?></strong> 位用户</span>托管 <span class="cb-home-stat"><strong class="cb-home-stat-number" data-count-to="<?php echo $hostedFiles; ?>"><?php echo number_format($hostedFiles); ?></strong> 个文件</span></span>
                <span class="cb-home-stat-line">共承载 <span class="cb-home-stat"><strong class="cb-home-stat-number" data-count-to="<?php echo $downloadCount; ?>"><?php echo number_format($downloadCount); ?></strong> 次下载</span></span>
            </p>
        </div>
    </div>
</section>

<section class="cb-skew-wrap" aria-label="核心特性">
    <div class="cb-skew-bg"></div>
    <div class="cb-features-head">
        <span class="cb-features-eyebrow">核心特性</span>
        <h2>从上传到分享，一站式完成</h2>
        <p>围绕文件的上传、分享与多端存取，提供更省心的云端使用体验。</p>
    </div>
    <div class="cb-features-inner">
        <div class="cb-feature-item">
            <div class="cb-feature-box">
                <div class="cb-feature-box-inner is-corporate">
                    <i class="fa fa-cloud-upload"></i>
                </div>
            </div>
            <h3>更高效的云端托管</h3>
            <p>分片直传与哈希秒传校验，游客免登即传，登录账户享专属目录管理。</p>
        </div>
        <div class="cb-feature-item">
            <div class="cb-feature-box">
                <div class="cb-feature-box-inner is-pulse">
                    <i class="fa fa-share-alt"></i>
                </div>
            </div>
            <h3>更灵活的权限分享</h3>
            <p>支持外链直读、音视频图片在线预览、提取密码与有效期精细控制。</p>
        </div>
        <div class="cb-feature-item">
            <div class="cb-feature-box">
                <div class="cb-feature-box-inner is-elegance">
                    <i class="fa fa-rocket"></i>
                </div>
            </div>
            <h3>更便捷的多端同步</h3>
            <p>内置文件广场、回收站保护与标准 WebDAV 协议，跨设备随时存取。</p>
        </div>
    </div>
</section>

<?php include SYSTEM_ROOT.'footer.php'; ?>
<script>
(function () {
    var counters = document.querySelectorAll('.cb-home-stat-number[data-count-to]');
    if (!counters.length) return;
    var format = function (value) {
        return Number(value).toLocaleString('en-US');
    };
    var targets = [];
    for (var i = 0; i < counters.length; i++) {
        targets.push(Number(counters[i].getAttribute('data-count-to')) || 0);
    }
    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reduceMotion || !window.requestAnimationFrame) {
        for (var j = 0; j < counters.length; j++) {
            counters[j].textContent = format(targets[j]);
        }
        return;
    }
    for (var k = 0; k < counters.length; k++) {
        counters[k].textContent = '0';
    }
    var duration = 1500;
    var startTime = null;
    var update = function (timestamp) {
        if (startTime === null) startTime = timestamp;
        var progress = Math.min((timestamp - startTime) / duration, 1);
        var eased = 1 - Math.pow(1 - progress, 3);
        for (var n = 0; n < counters.length; n++) {
            counters[n].textContent = format(Math.round(targets[n] * eased));
        }
        if (progress < 1) window.requestAnimationFrame(update);
    };
    window.requestAnimationFrame(update);
})();
</script>
<?php if(!empty($conf['gonggao'])){ ?>
<link rel="stylesheet" href="./assets/css/announcement.css?v=4">
<script src="./assets/js/announcement.js?v=3"></script>
<script>
(function() {
    AnnouncementModal.init({
        title: '系统公告',
        content: <?php echo json_encode(htmlspecialchars_decode($conf['gonggao'], ENT_QUOTES), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
        expireHours: 1
    });
})();
</script>
<?php } ?>
</body>
</html>
