(function () {
  'use strict';
  const configNode = document.getElementById('announcement-config');
  if (!configNode || typeof window.AnnouncementModal === 'undefined') return;
  try {
    const config = JSON.parse(configNode.textContent || '{}');
    window.AnnouncementModal.init({
      title: config.title || '系统公告',
      content: config.content || '',
      expireHours: config.expireHours || 1
    });
  } catch (error) {
    configNode.remove();
  }
})();
