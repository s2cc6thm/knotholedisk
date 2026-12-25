(function () {
  'use strict';
  try {
    if (localStorage.getItem('cb_dark_mode') === '1') {
      document.documentElement.classList.add('cb-dark');
    }
  } catch (error) {
    document.documentElement.classList.remove('cb-dark');
  }
})();
