(function (window, document) {
  'use strict';
  const actions = {
    'batch-copy': function () { window.batchAction('copy'); },
    'batch-move': function () { window.batchAction('move'); },
    'batch-delete': function () { window.batchAction('delete'); },
    'search': function () { window.openSearchModal(); },
    'refresh': function () { window.loadFolder(window.currentFolderId || 0); },
    'add': function () { window.openAddFileDialog(); },
    'home': function () { window.loadFolder(0); },
    'share-selected': function () { window.shareSelectedItems(); },
    'download-selected': function () { window.downloadSelectedItems(); },
    'more-selected': function () { window.openSelectedMoreActions(); },
    'open-upload': function () { window.openUploadPage(); },
    'create-folder': function () { window.createFolderFromDialog(); },
    'transfer': function () { window.openTransferFromDialog(); },
    'close-add-dialog': function () { window.closeAddFileDialog(); },
    'close-manage-dialog': function () { window.closeManageDialog(); },
    'selector-root': function () { window.loadSelectorFolder(0); },
    'selector-parent': function () { window.loadSelectorFolder(window.fsCurrentParentId || 0); }
  };
  document.addEventListener('click', function (event) {
    const target = event.target instanceof Element ? event.target : null;
    if (!target) {
      return;
    }
    const menu = target.closest('[data-drive-menu]');
    if (menu) {
      event.preventDefault();
      window.menuAction(menu.getAttribute('data-drive-menu') || '');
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
        window.closeAddFileDialog();
      } else if (kind === 'manage') {
        window.closeManageDialog();
      }
    }
  });
})(window, document);
