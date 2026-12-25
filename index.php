<?php
if (version_compare(PHP_VERSION, '8.0.0', '<')) {
    die('require PHP >= 8.0 !');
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
<link rel="stylesheet" href="assets/css/index.css?v=1">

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
