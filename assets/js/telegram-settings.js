(function () {
  'use strict';
  function init() {
    var root = document.getElementById('telegram-settings');
    if (!root || !window.bootstrap || !window.bootstrap.Tab) return;
    var tabs = Array.from(root.querySelectorAll('#telegram-settings-tabs [data-bs-toggle="tab"]'));
    var storageKey = 'finance.telegram.settings.tab';
    function findTab(selector) {
      return tabs.find(function (tab) { return tab.getAttribute('data-bs-target') === selector; });
    }
    function remember(tab) {
      var selector = tab.getAttribute('data-bs-target');
      try { window.sessionStorage.setItem(storageKey, selector); } catch (error) { /* Storage may be disabled. */ }
      try { window.history.replaceState(window.history.state, '', window.location.pathname + window.location.search + selector); } catch (error) { /* Tabs still work without history access. */ }
    }
    function show(tab) { if (tab) window.bootstrap.Tab.getOrCreateInstance(tab).show(); }
    tabs.forEach(function (tab) {
      tab.addEventListener('shown.bs.tab', function () { remember(tab); });
    });
    root.querySelectorAll('[data-tg-open]').forEach(function (link) {
      link.addEventListener('click', function (event) {
        var tab = findTab('#tg-settings-' + link.getAttribute('data-tg-open'));
        if (!tab) return;
        event.preventDefault();
        show(tab);
        tab.focus();
      });
    });
    root.addEventListener('submit', function (event) {
      var pane = event.target.closest('.tab-pane');
      if (pane) {
        var tab = findTab('#' + pane.id);
        if (tab) remember(tab);
      }
    });
    var hash = window.location.hash === '#module-notifications' ? '#tg-settings-notifications' : window.location.hash;
    var selected = findTab(hash);
    if (!selected) {
      try { selected = findTab(window.sessionStorage.getItem(storageKey)); } catch (error) { /* Default to the overview. */ }
    }
    show(selected);
    window.addEventListener('hashchange', function () {
      show(findTab(window.location.hash === '#module-notifications' ? '#tg-settings-notifications' : window.location.hash));
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
