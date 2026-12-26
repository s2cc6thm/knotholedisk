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
  if (config.viewType !== 'video') return;
  let video = document.getElementById('videoPlayer');
  if (!video) {
    const container = document.querySelector('.videoplayer');
    if (!container) return;
    video = document.createElement('video');
    video.id = 'videoPlayer';
    video.className = 'video-player';
    video.controls = true;
    video.playsInline = true;
    video.preload = 'metadata';
    container.appendChild(video);
  }
  const url = config.url || '';
  if (config.plug === 'hls.js' && typeof window.Hls !== 'undefined' && window.Hls.isSupported()) {
    const hls = new window.Hls();
    hls.loadSource(url);
    hls.attachMedia(video);
    return;
  }
  if (config.plug === 'flv.js' && typeof window.flvjs !== 'undefined' && window.flvjs.isSupported()) {
    const flvPlayer = window.flvjs.createPlayer({ type: 'flv', url: url });
    flvPlayer.attachMediaElement(video);
    flvPlayer.load();
    return;
  }
  video.src = url;
})();
