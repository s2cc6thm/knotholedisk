(function () {
  'use strict';
  const node = document.getElementById('player-config');
  if (!node) return;
  let config;
  try {
    config = JSON.parse(node.textContent || '{}');
  } catch (error) {
    return;
  }
  if (config.viewType === 'audio') {
    const container = document.getElementById('aplayer');
    if (!container || typeof window.APlayer === 'undefined') return;
    new window.APlayer({
      container: container,
      loop: 'none',
      theme: '#b2dae6',
      audio: [{
        title: config.name || '',
        author: 'none',
        url: config.url || '',
        cover: config.cover || 'assets/img/music.png'
      }]
    });
    return;
  }
  if (config.viewType === 'video') {
    const playerNode = document.querySelector('.videoplayer');
    if (!playerNode || typeof window.ckplayer === 'undefined' || typeof window.$ === 'undefined') return;
    window.$('.videoplayer').height(window.$(window).height());
    const videoObject = {
      container: '.videoplayer',
      plug: config.plug || '',
      video: config.url || '',
      webFull: true
    };
    new window.ckplayer(videoObject);
  }
})();
