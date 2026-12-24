



(function() {
    'use strict';

    
    var STORAGE_KEY = 'file_page_active_tab';
    
    var STORAGE_EXPIRE = 30 * 60 * 1000;

    


    function getPageHash() {
        var urlParams = new URLSearchParams(window.location.search);
        return urlParams.get('hash') || '';
    }

    


    function saveActiveTab(tabName) {
        var data = {
            tab: tabName,
            hash: getPageHash(),
            timestamp: Date.now()
        };
        try {
            localStorage.setItem(STORAGE_KEY, JSON.stringify(data));
        } catch (e) {
            
        }
    }

    


    function getSavedTab() {
        try {
            var data = localStorage.getItem(STORAGE_KEY);
            if (!data) return null;

            var parsed = JSON.parse(data);
            var now = Date.now();

            
            if (now - parsed.timestamp > STORAGE_EXPIRE) {
                localStorage.removeItem(STORAGE_KEY);
                return null;
            }

            
            if (parsed.hash !== getPageHash()) {
                return null;
            }

            return parsed.tab;
        } catch (e) {
            return null;
        }
    }

    


    function switchToTab(tabName) {
        
        document.querySelectorAll('.file-tab').forEach(function(tab) {
            tab.classList.remove('active');
            if (tab.getAttribute('data-tab') === tabName) {
                tab.classList.add('active');
            }
        });

        
        document.querySelectorAll('.tab-content-pane').forEach(function(pane) {
            pane.classList.remove('active');
        });

        var targetPane = document.getElementById('tab-' + tabName);
        if (targetPane) {
            targetPane.classList.add('active');
        }
    }

    


    function initTabs() {
        var tabs = document.querySelectorAll('.file-tab');
        if (!tabs.length) return;

        
        tabs.forEach(function(tab) {
            tab.addEventListener('click', function() {
                var targetTab = this.getAttribute('data-tab');
                switchToTab(targetTab);
                saveActiveTab(targetTab);
            });
        });

        
        var savedTab = getSavedTab();
        if (savedTab) {
            var tabExists = false;
            tabs.forEach(function(tab) {
                if (tab.getAttribute('data-tab') === savedTab) {
                    tabExists = true;
                }
            });

            if (tabExists) {
                switchToTab(savedTab);
            }
        }
    }

    
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initTabs);
    } else {
        initTabs();
    }
})();
