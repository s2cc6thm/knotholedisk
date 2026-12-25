(function () {
  'use strict';
  const configNode = document.getElementById('announcement-config');
  const modal = window.KD && window.KD.announcementModal;
  if (!configNode || !modal) return;
  try {
    const config = JSON.parse(configNode.textContent || '{}');
    modal.init({
      title: config.title || '系统公告',
      content: config.content || '',
      expireHours: config.expireHours || 1
    });
  } catch (error) {
    configNode.remove();
  }
})();
