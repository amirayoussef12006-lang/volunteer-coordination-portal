/**
 * user_ui.js
 * - بيجيب المستخدم الحالي من api/me.php ويحط اسمه/الحروف الأولى في الـ avatar (بدل SA / Sara Ali الثابتة).
 * - الصفحات المحمية: <body data-require-role="admin"> (أو "organizer,admin" ...) -> لو مش مسجل دخول أو الدور غلط يحوّل.
 */
(function () {
  'use strict';
  var required = (document.body.getAttribute('data-require-role') || '').split(',').map(function (s) { return s.trim(); }).filter(Boolean);

  function initials(name) {
    var parts = String(name || '').trim().split(/\s+/).filter(Boolean);
    if (!parts.length) return '?';
    return (parts[0][0] + (parts.length > 1 ? parts[parts.length - 1][0] : '')).toUpperCase();
  }

  fetch('api/me.php', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
    .then(function (res) { return res.ok ? res.json() : null; })
    .catch(function () { return null; })
    .then(function (data) {
      var user = data && data.ok ? data.user : null;

      if (required.length) {
        if (!user) { window.location.href = 'login.html?error=login_required'; return; }
        if (required.indexOf(user.role) === -1) { window.location.href = data.home || 'login.html'; return; }
      }

      document.querySelectorAll('.avatar').forEach(function (el) {
        if (!user) { el.style.display = 'none'; return; }
        el.textContent = initials(user.full_name);
        el.title = user.full_name;
      });
      var nameEl = document.querySelector('.topbar-actions .js-user-name');
      if (nameEl && user) nameEl.textContent = user.full_name;
      document.dispatchEvent(new CustomEvent('user:ready', { detail: user }));
    });
})();
