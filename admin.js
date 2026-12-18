/**
 * admin.js — admin_dashboard.html
 * بيحمّل الإحصائيات والمنظمات من api/admin.php، وبينفّذ Approve / Reject ونشر الإعلانات بـ fetch (بدون ما الصفحة تروح لـ 404).
 */
(function () {
  'use strict';
  var API = 'api/admin.php';
  var PICS = ['pic1.jpeg', 'pic2.jpeg', 'pic3.jpeg', 'pic4.jpeg'];

  function esc(v) {
    return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function call(body) {
    return fetch(API, {
      method: body ? 'POST' : 'GET',
      credentials: 'same-origin',
      headers: Object.assign({ Accept: 'application/json' }, body ? { 'Content-Type': 'application/json' } : {}),
      body: body ? JSON.stringify(body) : undefined
    }).then(function (res) {
      return res.json().catch(function () { return null; }).then(function (json) {
        if (res.status === 401) { window.location.href = 'login.html?error=login_required'; throw new Error('login_required'); }
        if (!res.ok || !json || json.ok === false) throw new Error((json && json.error) || 'Request failed (' + res.status + ')');
        return json;
      });
    });
  }

  function say(msg, ok, id) {
    var box = document.getElementById(id || 'js-admin-feedback');
    if (!box) return;
    box.style.cssText = 'margin: 0 0 0.75rem; font-size: 0.85rem; color: ' + (ok ? 'green' : 'var(--danger)');
    box.textContent = msg;
  }

  function render(data) {
    var u = document.getElementById("js-adm-users-count"); if (u) u.textContent = data.stats.users;
    document.getElementById('js-adm-pending-orgs').textContent = data.stats.pending_orgs;
    document.getElementById('js-adm-campaigns-count').textContent = data.stats.campaigns;

    document.getElementById('js-adm-orgs-body').innerHTML = data.orgs.map(function (o) {
      var action = o.status === 'pending'
        ? '<button type="button" class="btn btn-primary js-org-act" data-id="' + Number(o.org_id) + '" data-status="approved">Approve</button> ' +
          '<button type="button" class="btn btn-outline js-org-act" data-id="' + Number(o.org_id) + '" data-status="rejected">Reject</button>'
        : '<span style="color: var(--muted); font-size: 0.82rem;">' + (o.status === 'approved' ? 'Active' : 'Rejected') + '</span>';
      return '<tr style="border-bottom: 1px solid var(--border);">' +
        '<td style="padding: 0.8rem 0.75rem;"><div class="opportunity-left">' +
        '<img src="' + PICS[(Number(o.org_id) - 1) % PICS.length] + '" alt="" class="opportunity-thumb" /><span>' + esc(o.org_name) + '</span></div></td>' +
        '<td style="padding: 0.8rem 0.75rem;">' + esc(o.city) + '</td>' +
        '<td style="padding: 0.8rem 0.75rem;">' + esc(o.contact_email) + '</td>' +
        '<td style="padding: 0.8rem 0.75rem;"><span class="badge status-' + esc(o.status) + '">' + esc(o.status) + '</span></td>' +
        '<td style="padding: 0.8rem 0.75rem; display: flex; gap: 0.5rem;">' + action + '</td></tr>';
    }).join('') || '<tr><td colspan="5" style="padding:1rem;color:var(--muted)">No organizations yet.</td></tr>';

    var sel = document.getElementById('ann-campaign-id');
    if (sel) {
      var keep = sel.value;
      sel.innerHTML = '<option value="">General Platform Announcement</option>' + data.campaigns.map(function (c) {
        return '<option value="' + Number(c.campaign_id) + '">' + esc(c.title) + '</option>';
      }).join('');
      sel.value = keep;
    }
  }

  function load() {
    return call().then(render).catch(function (err) { if (err.message !== 'login_required') say(err.message, false, 'js-org-feedback'); });
  }

  document.addEventListener('DOMContentLoaded', function () {
    document.getElementById('js-adm-orgs-body').addEventListener('click', function (e) {
      var btn = e.target.closest('.js-org-act');
      if (!btn) return;
      btn.disabled = true;
      call({ action: 'org_status', org_id: Number(btn.dataset.id), status: btn.dataset.status })
        .then(function (r) { say(r.message, true, 'js-org-feedback'); return load(); })
        .catch(function (err) { say(err.message, false, 'js-org-feedback'); btn.disabled = false; });
    });

    var form = document.getElementById('js-announcement-form');
    if (form) {
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        call({
          action: 'announce',
          campaign_id: form.campaign_id.value,
          title: form.title.value,
          body: form.body.value
        }).then(function (r) { say(r.message, true); form.reset(); })
          .catch(function (err) { say(err.message, false); });
      });
    }
    load();
  });
})();
