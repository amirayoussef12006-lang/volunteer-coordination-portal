/**
 * organizer.js — organizer_dashboard.html
 * بيحمّل منظمات/حملات المنظم من api/organizer.php، وبيبعت Save Campaign و Add Role لـ api/campaigns.php بـ fetch.
 */
(function () {
  'use strict';
  var PICS = ['pic1.jpeg', 'pic2.jpeg', 'pic3.jpeg', 'pic4.jpeg'];
  var $ = function (id) { return document.getElementById(id); };

  function esc(v) {
    return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function fmtDate(d) {
    var t = new Date(String(d).replace(' ', 'T'));
    return isNaN(t) ? '' : t.toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' });
  }
  function say(id, msg, ok) {
    var box = $(id);
    if (!box) return;
    box.style.color = ok ? 'green' : 'var(--danger)';
    box.textContent = msg;
  }

  function request(url, body) {
    return fetch(url, {
      method: body ? 'POST' : 'GET',
      credentials: 'same-origin',
      headers: Object.assign({ Accept: 'application/json' }, body ? { 'Content-Type': 'application/json' } : {}),
      body: body ? JSON.stringify(body) : undefined
    }).then(function (res) {
      if (res.status === 401) { window.location.href = 'login.html?error=login_required'; throw new Error('login_required'); }
      return res.text().then(function (txt) {
        var json = null;
        try { json = JSON.parse(txt); } catch (_) {}
        if (!res.ok || !json || json.ok === false) {
          var msg = json && (json.errors ? json.errors.join(' ') : json.error);
          throw new Error(msg || 'Request failed (' + res.status + ')');
        }
        return json;
      });
    });
  }


  // لو الصفحة (نسخة تانية من organizer_dashboard.html) مفيهاش كارت المنظمات، نضيفه بالـ JS
  function ensureOrgCard() {
    if ($('js-org-form')) return;
    var anchor = $('js-create-campaign-form');
    if (!anchor) return;
    var grid = anchor.closest('.dashboard-grid') || anchor.closest('section') || anchor.parentElement;
    var card = document.createElement('section');
    card.className = 'card';
    card.innerHTML =
      '<h2 class="card-title">My Organizations</h2>' +
      '<div id="js-my-orgs" style="margin-bottom: 1rem; font-size: 0.9rem;"></div>' +
      '<h3 style="font-size: 1rem; margin-bottom: 0.75rem;">Apply for a New Organization</h3>' +
      '<form id="js-org-form" novalidate>' +
      '<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 0.75rem;">' +
      '<div class="form-group"><label for="org-name">Organization Name</label><input type="text" id="org-name" name="org_name" class="form-control" required /></div>' +
      '<div class="form-group"><label for="org-city">City</label><input type="text" id="org-city" name="city" class="form-control" /></div>' +
      '<div class="form-group"><label for="org-email">Contact Email</label><input type="email" id="org-email" name="contact_email" class="form-control" required /></div>' +
      '</div>' +
      '<div class="form-group"><label for="org-desc">Description</label><textarea id="org-desc" name="description" rows="2" class="form-control"></textarea></div>' +
      '<div id="js-org-form-feedback" style="margin-bottom: 0.75rem; font-size: 0.85rem;"></div>' +
      '<button type="submit" class="btn btn-primary">Submit for Approval</button></form>';
    grid.parentNode.insertBefore(card, grid);
  }

  var state = { orgs: [], campaigns: [] };

  function render() {
    var approved = state.orgs.filter(function (o) { return o.status === 'approved'; });
    var orgInput = document.querySelector('#js-create-campaign-form [name="org_id"]');
    var submit = document.querySelector('#js-create-campaign-form button[type="submit"]');

    if (!approved.length) {
      say('js-campaign-feedback', 'Your organization has not been approved by an admin yet.', false);
      if (submit) submit.disabled = true;
    } else {
      if (submit) submit.disabled = false;
      if (orgInput) {
        if (approved.length === 1) {
          orgInput.value = approved[0].org_id;
        } else if (orgInput.tagName === 'INPUT') {
          var sel = document.createElement('select');
          sel.name = 'org_id'; sel.id = 'camp-org'; sel.className = 'form-control';
          sel.innerHTML = approved.map(function (o) { return '<option value="' + Number(o.org_id) + '">' + esc(o.org_name) + '</option>'; }).join('');
          var group = document.createElement('div');
          group.className = 'form-group';
          group.innerHTML = '<label for="camp-org">Organization</label>';
          group.appendChild(sel);
          orgInput.replaceWith(group);
        }
      }
    }

    var mine = $('js-my-orgs');
    if (mine) {
      mine.innerHTML = state.orgs.map(function (o) {
        return '<div style="display:flex;justify-content:space-between;align-items:center;padding:0.5rem 0;border-bottom:1px solid var(--border);">' +
          '<span>' + esc(o.org_name) + '</span><span class="badge status-' + esc(o.status) + '">' + esc(o.status) + '</span></div>';
      }).join('') || '<p style="color:var(--muted)">You have no organizations yet. Apply for one below.</p>';
    }

    var roleSel = $('role-campaign-id');
    if (roleSel) {
      var keep = roleSel.value;
      roleSel.innerHTML = state.campaigns.map(function (c) {
        return '<option value="' + Number(c.campaign_id) + '">' + esc(c.title) + '</option>';
      }).join('');
      if (keep) roleSel.value = keep;
    }

    var list = $('js-managed-campaigns');
    if (list) {
      list.innerHTML = state.campaigns.map(function (c, i) {
        return '<div class="opportunity-item"><div class="opportunity-left">' +
          '<img src="' + PICS[i % PICS.length] + '" alt="" class="opportunity-thumb" />' +
          '<div class="opportunity-info"><h3>' + esc(c.title) + '</h3><span>' + esc(c.location) + ' &middot; ' + esc(fmtDate(c.start_date)) + '</span></div></div>' +
          '<span class="badge status-' + esc(c.status) + '">' + esc(c.status) + '</span></div>';
      }).join('') || '<p style="color:var(--muted)">No campaigns yet.</p>';
    }

    var cc = $('js-org-campaigns-count'); if (cc) cc.textContent = state.campaigns.length;
    var rc = $('js-org-roles-count');
    if (rc) rc.textContent = state.campaigns.reduce(function (s, c) { return s + Number(c.roles_count || 0); }, 0);
  }

  function load() {
    return request('api/organizer.php').then(function (d) { state = d; render(); })
      .catch(function (err) { if (err.message !== 'login_required') say('js-campaign-feedback', err.message, false); });
  }

  document.addEventListener('DOMContentLoaded', function () {
    ensureOrgCard();
    var oform = $('js-org-form');
    if (oform) {
      oform.addEventListener('submit', function (e) {
        e.preventDefault();
        var f = oform.elements;
        var btn = oform.querySelector('button[type="submit"]');
        btn.disabled = true;
        request('api/organizer.php', {
          action: 'create_org',
          org_name: f.org_name.value,
          city: f.city.value,
          contact_email: f.contact_email.value,
          description: f.description.value
        }).then(function (r) {
          if (!r.message) throw new Error('The server did not save the application. Make sure api/organizer.php is the latest version.');
          say('js-org-form-feedback', r.message, true);
          oform.reset();
          return load();
        }).catch(function (err) { say('js-org-form-feedback', err.message, false); })
          .then(function () { btn.disabled = false; });
      });
    }

    var cform = $('js-create-campaign-form');
    var rform = $('js-create-role-form');

    // قيم افتراضية (بكرة 9ص -> 1م) عشان خانة الوقت ما تفضلش فاضية
    var d = new Date(); d.setDate(d.getDate() + 1);
    var day = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    [['start_date', 'T09:00'], ['end_date', 'T13:00']].forEach(function (p) {
      var el = cform.elements[p[0]];
      el.defaultValue = day + p[1];
      el.value = day + p[1];
    });

    cform.addEventListener('submit', function (e) {
      e.preventDefault();
      var f = cform.elements;
      if (!f.start_date.value || !f.end_date.value) {
        say('js-campaign-feedback', 'Please choose both the date AND the time (hh:mm AM/PM) for start and end.', false);
        return;
      }
      var btn = cform.querySelector('button[type="submit"]');
      btn.disabled = true;
      request('api/campaigns.php?action=create', {
        action: 'create',
        org_id: Number(f.org_id.value),
        title: f.title.value,
        description: f.description.value,
        location: f.location.value,
        start_date: String(f.start_date.value).replace('T', ' '),
        end_date: String(f.end_date.value).replace('T', ' '),
        status: f.status.value
      }).then(function () {
        say('js-campaign-feedback', 'Campaign saved.', true);
        cform.reset();
        return load();
      }).catch(function (err) { say('js-campaign-feedback', err.message, false); })
        .then(function () { btn.disabled = false; });
    });

    rform.addEventListener('submit', function (e) {
      e.preventDefault();
      var f = rform.elements;
      var btn = rform.querySelector('button[type="submit"]');
      btn.disabled = true;
      request('api/campaigns.php?action=add_role', {
        action: 'add_role',
        campaign_id: Number(f.campaign_id.value),
        role_title: f.role_title.value,
        capacity: Number(f.capacity.value),
        hours_credit: Number(f.hours_credit.value)
      }).then(function () {
        say('js-role-feedback', 'Role added.', true);
        var keep = f.campaign_id.value;
        rform.reset();
        f.campaign_id.value = keep;
        return load();
      }).catch(function (err) { say('js-role-feedback', err.message, false); })
        .then(function () { btn.disabled = false; });
    });

    load();
  });
})();
