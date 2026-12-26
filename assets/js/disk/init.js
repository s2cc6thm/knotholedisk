(function (window, document) {
  'use strict';
  const node = document.getElementById('page-data');
  if (node) {
    try {
      const data = JSON.parse(node.textContent || '{}');
      if (data && typeof data === 'object') {
        if (data.verify !== undefined) {
          window.CB_VERIFY = data.verify;
        }
        if (data.quickRegister !== undefined) {
          window.CB_QUICK_REGISTER = data.quickRegister;
        }
        if (data.inboxData !== undefined) {
          window.INBOX_DATA = data.inboxData;
        }
        if (data.emailEnabled !== undefined) {
          document.body.setAttribute('data-email-enabled', data.emailEnabled ? '1' : '0');
        }
      }
    } catch (error) {
      node.remove();
    }
  }
  const images = document.querySelectorAll('img[data-avatar-fallback]');
  Array.prototype.forEach.call(images, function (img) {
    function applyFallback() {
      const fallback = img.getAttribute('data-avatar-fallback');
      if (fallback && img.getAttribute('src') !== fallback) {
        img.setAttribute('src', fallback);
      }
    }
    img.addEventListener('error', applyFallback);
    if (img.complete && img.naturalWidth === 0) {
      applyFallback();
    }
  });
})(window, document);

(function (window, document) {
    'use strict';

    const KD = window.KD = window.KD || {};
    const actions = {
        'batch-copy': function () { KD.disk.batchAction('copy'); },
        'batch-move': function () { KD.disk.batchAction('move'); },
        'batch-delete': function () { KD.disk.batchAction('delete'); },
        'search': function () { KD.disk.openSearchModal(); },
        'refresh': function () { KD.disk.loadFolder(KD.disk.state.currentFolderId || 0); },
        'add': function () { KD.disk.openAddFileDialog(); },
        'home': function () { KD.disk.loadFolder(0); },
        'share-selected': function () { KD.disk.shareSelectedItems(); },
        'download-selected': function () { KD.disk.downloadSelectedItems(); },
        'more-selected': function () { KD.disk.openSelectedMoreActions(); },
        'open-upload': function () { KD.disk.openUploadPage(); },
        'create-folder': function () { KD.disk.createFolderFromDialog(); },
        'transfer': function () { KD.disk.openTransferFromDialog(); },
        'close-add-dialog': function () { KD.disk.closeAddFileDialog(); },
        'close-manage-dialog': function () { KD.disk.closeManageDialog(); },
        'selector-root': function () { KD.folderSelector.loadSelectorFolder(0); },
        'selector-parent': function () { KD.folderSelector.loadSelectorFolder(KD.disk.state.fsCurrentParentId || 0); }
    };

    document.addEventListener('click', function (event) {
        const target = event.target instanceof Element ? event.target : null;
        if (!target) {
            return;
        }
        const menu = target.closest('[data-drive-menu]');
        if (menu) {
            event.preventDefault();
            KD.disk.menuAction(menu.getAttribute('data-drive-menu') || '');
            return;
        }
        const command = target.closest('[data-drive-command]');
        if (command) {
            const name = command.getAttribute('data-drive-command') || '';
            if (actions[name]) {
                event.preventDefault();
                actions[name]();
            }
            return;
        }
        const backdrop = target.closest('[data-drive-backdrop]');
        if (backdrop && event.target === backdrop) {
            const kind = backdrop.getAttribute('data-drive-backdrop');
            if (kind === 'add') {
                KD.disk.closeAddFileDialog();
            } else if (kind === 'manage') {
                KD.disk.closeManageDialog();
            }
        }
    });
})(window, document);
