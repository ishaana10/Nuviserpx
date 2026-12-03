/* Notification bell: polls the server every 60 s; all text is rendered with textContent (never as HTML). */
(function () {
  'use strict';
  var base = window._base_url_ || '';
  var cfg = window.NV_NOTIFY || {};   // portals set { api, linkBase }; the staff app uses the defaults
  var api = cfg.api || (base + 'admin/notifications/api.php');
  var linkBase = cfg.linkBase !== undefined ? cfg.linkBase : base + 'admin/';
  var countEl = document.getElementById('nv-bell-count');
  var listEl = document.getElementById('nv-bell-list');
  var token = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
  var icons = { info: 'fa-info-circle text-info', success: 'fa-check-circle text-success', warning: 'fa-exclamation-triangle text-warning', danger: 'fa-exclamation-circle text-danger' };

  function safeLink(l) {            // only same-site relative links ("./?page=...") are followed
    return typeof l === 'string' && l.indexOf('./') === 0 ? l : '';
  }
  function post(action, id) {
    return fetch(api + (api.indexOf('?') < 0 ? '?' : '&') + 'action=' + action + (id ? '&id=' + encodeURIComponent(id) : ''), {
      method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': token }
    }).then(function (r) { return r.json(); });
  }
  function setCount(n) {
    if (!countEl) return;
    countEl.textContent = n > 99 ? '99+' : String(n);
    countEl.style.display = n > 0 ? '' : 'none';
    var b = document.getElementById('nvb-btn') || countEl.parentNode;
    if (b && b.setAttribute) b.setAttribute('aria-label', n > 0 ? 'Notifications, ' + n + ' unread' : 'Notifications');
  }
  function render(items) {
    if (!listEl) return;
    while (listEl.firstChild) listEl.removeChild(listEl.firstChild);
    if (!items.length) {
      var empty = document.createElement('div');
      empty.className = 'dropdown-item text-muted text-center';
      empty.textContent = 'No notifications';
      listEl.appendChild(empty);
      return;
    }
    items.forEach(function (it) {
      var a = document.createElement('a');
      a.className = 'dropdown-item nv-notif' + (it.read ? '' : ' font-weight-bold');
      a.href = safeLink(it.link) ? linkBase + safeLink(it.link).slice(2) : '#';
      a.style.whiteSpace = 'normal';
      var i = document.createElement('i');
      i.className = 'fas mr-2 ' + (icons[it.severity] || icons.info);
      var t = document.createElement('span');
      t.textContent = it.title;
      var m = document.createElement('small');
      m.className = 'd-block text-muted font-weight-normal';
      m.textContent = it.message + ' · ' + it.created_at;
      a.appendChild(i); a.appendChild(t); a.appendChild(m);
      a.addEventListener('click', function (e) {
        if (it.read) return;
        e.preventDefault();
        var go = a.href;
        post('read', it.id).then(function () { if (go && go.slice(-1) !== '#') location.href = go; else refresh(); }, function () { location.href = go; });
      });
      listEl.appendChild(a);
    });
  }
  function refresh() {
    return fetch(api + (api.indexOf('?') < 0 ? '?' : '&') + 'action=list', { credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (d) { if (d && d.ok) { setCount(d.unread); render(d.items || []); } })
      .catch(function () { /* offline or signed out: the session notice handles that */ });
  }

  var markAll = document.getElementById('nv-bell-readall');
  if (markAll) markAll.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); post('read_all').then(refresh); });

  window.NvNotify = { refresh: refresh, markAndGo: function (id, link) { post('read', id).then(function () { if (safeLink(link)) location.href = linkBase + safeLink(link).slice(2); else location.reload(); }); }, markAll: function () { return post('read_all').then(function () { location.reload(); }); } };

  if (!countEl) return;
  refresh();
  setInterval(function () { if (!document.hidden) refresh(); }, 60000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) refresh(); });
})();
