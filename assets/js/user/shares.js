(function () {
  'use strict';
  document.addEventListener('DOMContentLoaded', function () {
    const search = document.getElementById('shareSearch');
    const filter = document.getElementById('shareFilter');
    const list = document.getElementById('shareList');
    const rows = Array.prototype.slice.call(document.querySelectorAll('.share-row'));
    const empty = document.getElementById('shareNoResults');
    function update() {
      const query = (search && search.value ? search.value : '').trim().toLocaleLowerCase();
      const state = filter && filter.value ? filter.value : 'all';
      let visible = 0;
      rows.forEach(function (row) {
        const matchesName = (row.getAttribute('data-name') || '').indexOf(query) !== -1;
        const rowState = row.getAttribute('data-state') || '';
        const matchesState = state === 'all' ||
          (state === 'active' && rowState === 'active') ||
          (state === 'off' && rowState === 'off') ||
          (state === 'expired' && rowState === 'expired');
        row.hidden = !(matchesName && matchesState);
        if (!row.hidden) {
          visible++;
        }
      });
      if (list) {
        list.hidden = !visible;
      }
      if (empty) {
        empty.style.display = visible > 0 ? 'none' : 'block';
      }
    }
    if (search) {
      search.addEventListener('input', update);
    }
    if (filter) {
      filter.addEventListener('change', update);
    }
  });
})();
