/**
 * registrations.js  (العضو الرابع)
 * يربط الصفحات بـ api/registrations.php و api/attendance.php و api/certificate.php:
 *  - campaigns.html            : زر Register / Join Waitlist
 *  - volunteer_dashboard.html  : جدول تسجيلاتي + الإحصائيات + إلغاء التسجيل
 *  - organizer_dashboard.html  : جدول المتطوعين + زر Mark Attended
 *  - certificate.html          : عرض بيانات الشهادة من ?code=
 */
(function () {
  'use strict';

  const API = 'api/';

  const esc = (v) =>
    String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  const fmtHours = (n) => Number(n || 0).toFixed(2);
  const fmtDate = (d) =>
    d ? new Date(String(d).replace(' ', 'T')).toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' }) : '-';


  /* ---------- Toast + confirm بنفس ثيم الموقع (بدل alert/confirm) ---------- */
  const ICONS = {
    success: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>',
    warning: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>',
    error:   '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M6 6l12 12M18 6L6 18"/></svg>',
    info:    '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>',
  };
  const DEFAULT_TITLES = { success: 'Done!', warning: 'Added to waitlist', error: 'Oops', info: 'Notice' };

  // رسالة في منتصف الشاشة بنفس ثيم الموقع
  function toast(message, type = 'info', title = '') {
    document.querySelectorAll('.notice-backdrop').forEach((n) => n.remove());
    const wrap = document.createElement('div');
    wrap.className = 'notice-backdrop';
    wrap.innerHTML =
      '<div class="notice-box notice-' + type + '" role="alertdialog" aria-modal="true">' +
      '<div class="notice-icon">' + (ICONS[type] || ICONS.info) + '</div>' +
      '<h3>' + esc(title || DEFAULT_TITLES[type] || 'Notice') + '</h3>' +
      '<p>' + esc(message) + '</p>' +
      '<button type="button" class="btn btn-primary notice-ok">OK</button></div>';
    const close = () => { wrap.classList.add('hide'); setTimeout(() => wrap.remove(), 180); };
    wrap.querySelector('.notice-ok').addEventListener('click', close);
    wrap.addEventListener('click', (e) => { if (e.target === wrap) close(); });
    document.addEventListener('keydown', function onKey(e) {
      if (e.key === 'Escape' || e.key === 'Enter') { close(); document.removeEventListener('keydown', onKey); }
    });
    document.body.appendChild(wrap);
    wrap.querySelector('.notice-ok').focus();
  }

  function confirmBox(title, text) {
    return new Promise((resolve) => {
      const wrap = document.createElement('div');
      wrap.className = 'modal-backdrop';
      wrap.innerHTML = '<div class="modal-box" role="dialog" aria-modal="true"><h3>' + esc(title) + '</h3><p>' + esc(text) +
        '</p><div class="modal-actions"><button type="button" class="btn btn-outline js-no">Back</button>' +
        '<button type="button" class="btn btn-primary js-yes">Confirm</button></div></div>';
      const done = (v) => { wrap.remove(); resolve(v); };
      wrap.querySelector('.js-no').onclick = () => done(false);
      wrap.querySelector('.js-yes').onclick = () => done(true);
      wrap.addEventListener('click', (e) => { if (e.target === wrap) done(false); });
      document.body.appendChild(wrap);
      wrap.querySelector('.js-yes').focus();
    });
  }

  // رسالة تنتقل مع الصفحة بعد reload
  function flash(message, type) { try { sessionStorage.setItem('flash', JSON.stringify({ message, type })); } catch (_) {} }
  function showFlash() {
    try {
      const f = JSON.parse(sessionStorage.getItem('flash') || 'null');
      if (f) { sessionStorage.removeItem('flash'); toast(f.message, f.type); }
    } catch (_) {}
  }

  async function api(file, { method = 'GET', body, query } = {}) {
    const url = API + file + (query ? '?' + new URLSearchParams(query) : '');
    const res = await fetch(url, {
      method,
      credentials: 'same-origin',
      headers: { Accept: 'application/json', ...(body ? { 'Content-Type': 'application/json' } : {}) },
      body: body ? JSON.stringify(body) : undefined,
    });
    let json = null;
    try { json = await res.json(); } catch (_) { /* ignore */ }
    if (res.status === 401) {
      window.location.href = 'login.html?error=login_required';
      throw new Error('login_required');
    }
    if (!res.ok || !json || json.ok === false) {
      throw new Error((json && json.error) || 'Request failed (' + res.status + ')');
    }
    return json;
  }

  /* ---------- 1) campaigns.html : التسجيل في دور / waitlist ---------- */
  function initCampaignRegistration() {
    // event delegation لأن campaigns.js بيرسم الكروت ديناميكياً
    document.addEventListener('submit', async (e) => {
      const form = e.target;
      if (!form.matches || !form.matches('form[action*="api/registrations.php"]')) return;
      e.preventDefault();
      const btn = form.querySelector('button[type="submit"]');
      const roleId = Number(form.querySelector('[name="role_id"]').value);
      if (btn) btn.disabled = true;
      try {
        const r = await api('registrations.php', { method: 'POST', body: { action: 'register', role_id: roleId } });
        flash(r.message, r.status === 'waitlist' ? 'warning' : 'success');
        window.location.reload();           // يحدّث العدّادات (confirmed/waitlist)
      } catch (err) {
        if (err.message !== 'login_required') toast(err.message, 'error');
        if (btn) btn.disabled = false;
      }
    });

    // استبدال الزرار بحالة المتطوع لو هو مسجل بالفعل في الدور
    const markMine = async () => {
      let regs;
      try { regs = (await api('registrations.php')).registrations; } catch (_) { return; }
      const mine = new Map(regs.filter((r) => r.status !== 'cancelled').map((r) => [Number(r.role_id), r.status]));
      document.querySelectorAll('.opportunity-item[data-role-id]').forEach((item) => {
        const st = mine.get(Number(item.dataset.roleId));
        const form = item.querySelector('form[action*="api/registrations.php"]');
        if (st && form) {
          form.outerHTML = '<a href="volunteer_dashboard.html" class="badge status-' + st + '" title="Open My Registrations">You are ' +
            (st === 'waitlist' ? 'on the waitlist' : 'registered') + '</a>';
        }
      });
    };
    // الكروت بتترسم بعد التحميل → نراقب الـ DOM
    const mo = new MutationObserver(() => { clearTimeout(markMine.t); markMine.t = setTimeout(markMine, 150); });
    mo.observe(document.body, { childList: true, subtree: true });
    markMine();
  }

  /* ---------- 2) volunteer_dashboard.html ---------- */
  function attendanceCell(r) {
    if (Number(r.attended) === 1) return 'Attended';
    return r.status === 'confirmed' ? 'Pending' : '-';
  }

  function volunteerActions(r) {
    if (Number(r.attended) === 1 && r.certificate_code)
      return '<a href="certificate.html?code=' + encodeURIComponent(r.certificate_code) + '" class="btn btn-primary">View Certificate</a>';
    if (r.status === 'cancelled') return '<span style="color:var(--muted)">Cancelled</span>';
    return '<button type="button" class="btn btn-outline js-cancel" data-id="' + Number(r.registration_id) + '">Cancel</button>';
  }

  async function initVolunteerDashboard() {
    const body = document.getElementById('js-my-registrations-body');
    const load = async () => {
      const { registrations } = await api('registrations.php');
      const active = registrations.filter((r) => r.status !== 'cancelled');
      const attended = registrations.filter((r) => Number(r.attended) === 1);

      const set = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
      set('js-vol-hours', fmtHours(attended.reduce((s, r) => s + Number(r.earned_hours), 0)));
      set('js-vol-registrations', active.length);
      set('js-vol-certificates', attended.filter((r) => r.certificate_code).length);

      body.innerHTML = registrations.length
        ? registrations.map((r) => `
          <tr style="border-bottom: 1px solid var(--border);">
            <td style="padding:0.8rem 0.75rem;">${esc(r.campaign_title)}</td>
            <td style="padding:0.8rem 0.75rem;">${esc(r.role_title)}</td>
            <td style="padding:0.8rem 0.75rem;">${fmtHours(r.hours_credit)} hrs</td>
            <td style="padding:0.8rem 0.75rem;"><span class="badge status-${esc(r.status)}">${esc(r.status)}</span></td>
            <td style="padding:0.8rem 0.75rem;">${attendanceCell(r)}</td>
            <td style="padding:0.8rem 0.75rem;">${volunteerActions(r)}</td>
          </tr>`).join('')
        : '<tr><td colspan="6" style="padding:1rem;color:var(--muted)">No registrations yet. Explore opportunities to join one.</td></tr>';
    };

    body.addEventListener('click', async (e) => {
      const btn = e.target.closest('.js-cancel');
      if (!btn) return;
      if (!(await confirmBox('Cancel registration', 'Are you sure you want to cancel this registration?'))) return;
      btn.disabled = true;
      try {
        const r = await api('registrations.php', { method: 'POST', body: { action: 'cancel', registration_id: Number(btn.dataset.id) } });
        toast(r.message, 'success');
        await load();
      } catch (err) { toast(err.message, 'error'); btn.disabled = false; }
    });

    try { await load(); } catch (err) { if (err.message !== 'login_required') body.innerHTML = '<tr><td colspan="6">' + esc(err.message) + '</td></tr>'; }
  }

  /* ---------- 3) organizer_dashboard.html : تأكيد الحضور ---------- */
  function organizerActions(r) {
    if (Number(r.attended) === 1 && r.certificate_code)
      return '<a href="certificate.html?code=' + encodeURIComponent(r.certificate_code) + '" class="btn btn-outline">View Cert</a>';
    if (r.status === 'confirmed')
      return '<button type="button" class="btn btn-primary js-attend" data-id="' + Number(r.registration_id) + '">Mark Attended</button>';
    if (r.status === 'waitlist') return '<span style="color:var(--muted);font-size:0.82rem;">Waiting for spot</span>';
    return '<span style="color:var(--muted);font-size:0.82rem;">Cancelled</span>';
  }

  async function initOrganizerAttendance() {
    const body = document.getElementById('js-org-attendance-body');
    const load = async () => {
      const { registrations } = await api('registrations.php');
      const counter = document.getElementById('js-org-registrations-count');
      if (counter) counter.textContent = registrations.filter((r) => r.status !== 'cancelled').length;

      body.innerHTML = registrations.length
        ? registrations.map((r) => `
          <tr style="border-bottom: 1px solid var(--border);">
            <td style="padding:0.8rem 0.75rem;">${esc(r.full_name)}</td>
            <td style="padding:0.8rem 0.75rem;">${esc(r.campaign_title)}</td>
            <td style="padding:0.8rem 0.75rem;">${esc(r.role_title)}</td>
            <td style="padding:0.8rem 0.75rem;"><span class="badge status-${esc(r.status)}">${esc(r.status)}</span></td>
            <td style="padding:0.8rem 0.75rem;">${Number(r.attended) === 1 ? 'Yes (' + fmtHours(r.earned_hours) + 'h)' : 'No'}</td>
            <td style="padding:0.8rem 0.75rem;">${organizerActions(r)}</td>
          </tr>`).join('')
        : '<tr><td colspan="6" style="padding:1rem;color:var(--muted)">No registrations for your campaigns yet.</td></tr>';
    };

    body.addEventListener('click', async (e) => {
      const btn = e.target.closest('.js-attend');
      if (!btn) return;
      btn.disabled = true;
      try {
        const r = await api('attendance.php', { method: 'POST', body: { registration_id: Number(btn.dataset.id) } });
        toast('Certificate code: ' + r.certificate_code, 'success', 'Attendance confirmed');
        await load();
      } catch (err) { toast(err.message, 'error'); btn.disabled = false; }
    });

    try { await load(); } catch (err) { if (err.message !== 'login_required') body.innerHTML = '<tr><td colspan="6">' + esc(err.message) + '</td></tr>'; }
  }

  /* ---------- 4) certificate.html ---------- */
  async function initCertificate() {
    const params = new URLSearchParams(window.location.search);
    const code = params.get('code');
    const regId = params.get('registration_id');
    const sheet = document.querySelector('.certificate-sheet');
    if (!code && !regId) {
      // فتح الصفحة من القائمة الجانبية (من غير كود): نعرض شهادات المستخدم
      try {
        const { registrations } = await api('registrations.php');
        const certs = registrations.filter((r) => Number(r.attended) === 1 && r.certificate_code);
        if (certs.length === 1) {
          window.location.replace('certificate.html?code=' + encodeURIComponent(certs[0].certificate_code));
          return;
        }
        if (!certs.length) {
          sheet.innerHTML = '<p>You have no certificates yet. Certificates appear here after an organizer confirms your attendance.</p>';
          return;
        }
        sheet.innerHTML = '<h2 style="margin-bottom:1rem;">My Certificates</h2>' + certs.map((r) =>
          '<div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;padding:0.8rem 0;border-bottom:1px solid var(--border);">' +
          '<div><strong>' + esc(r.campaign_title) + '</strong><br><span style="color:var(--muted);font-size:0.85rem;">' +
          esc(r.role_title) + (r.full_name ? ' &middot; ' + esc(r.full_name) : '') + ' &middot; ' + fmtHours(r.earned_hours) + ' hrs &middot; ' + esc(r.certificate_code) + '</span></div>' +
          '<a class="btn btn-primary" href="certificate.html?code=' + encodeURIComponent(r.certificate_code) + '">View</a></div>').join('');
      } catch (err) {
        if (err.message !== 'login_required') sheet.innerHTML = '<p>' + esc(err.message) + '</p>';
      }
      return;
    }
    try {
      const { certificate: c } = await api('certificate.php', { query: code ? { code } : { registration_id: regId } });
      const set = (id, v) => { document.getElementById(id).textContent = v; };
      set('js-cert-name', c.full_name);
      set('js-cert-hours', fmtHours(c.earned_hours));
      set('js-cert-role', c.role_title);
      set('js-cert-campaign', c.campaign_title);
      set('js-cert-org', c.org_name || '-');
      set('js-cert-code', c.certificate_code);
      set('js-cert-date', fmtDate(c.attended_at));
    } catch (err) {
      if (err.message !== 'login_required') sheet.innerHTML = '<p>' + esc(err.message) + '</p>';
    }
  }

  document.addEventListener('DOMContentLoaded', () => {
    showFlash();
    if (document.getElementById('js-my-registrations-body')) initVolunteerDashboard();
    if (document.getElementById('js-org-attendance-body')) initOrganizerAttendance();
    if (document.getElementById('js-cert-name')) initCertificate();
    if (document.querySelector('script[src*="campaigns.js"]')) initCampaignRegistration();
  });
})();
