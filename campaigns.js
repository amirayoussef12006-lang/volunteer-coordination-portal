(() => {
  const API_URL = 'api/campaigns.php';

  const listEl = document.getElementById('js-explore-campaigns-list');
  const searchInput = document.getElementById('js-explore-search');
  const statusSelect = document.getElementById('js-filter-status');
  const cityInput = document.getElementById('js-filter-city');
  const resetBtn = document.getElementById('js-reset-filters');

  if (!listEl) return;

  let searchTimer = null;
  let activeRequestId = 0;

  function escapeHtml(value) {
    return String(value ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function normalizeStatus(status) {
    const allowed = ['open', 'completed', 'closed', 'draft'];
    const s = String(status || '').toLowerCase();
    return allowed.includes(s) ? s : 'draft';
  }

  function formatDateRange(startStr, endStr) {
    const start = startStr ? new Date(startStr.replace(' ', 'T')) : null;
    const end = endStr ? new Date(endStr.replace(' ', 'T')) : null;
    if (!start || Number.isNaN(start.getTime())) {
      return escapeHtml(startStr || '');
    }

    const datePart = start.toLocaleDateString('en-US', {
      month: 'short',
      day: 'numeric',
      year: 'numeric',
    });

    const startTime = start.toLocaleTimeString('en-US', {
      hour: '2-digit',
      minute: '2-digit',
    });

    if (!end || Number.isNaN(end.getTime())) {
      return `${datePart} (${startTime})`;
    }

    const endTime = end.toLocaleTimeString('en-US', {
      hour: '2-digit',
      minute: '2-digit',
    });

    return `${datePart} (${startTime} - ${endTime})`;
  }

  function buildListUrl() {
    const params = new URLSearchParams();
    const q = searchInput ? searchInput.value.trim() : '';
    const status = statusSelect ? statusSelect.value.trim() : '';
    const location = cityInput ? cityInput.value.trim() : '';

    if (q) params.set('q', q);
    if (status) params.set('status', status);
    if (location) params.set('location', location);

    const qs = params.toString();
    return qs ? `${API_URL}?${qs}` : API_URL;
  }

  async function fetchJson(url) {
    const res = await fetch(url, { headers: { Accept: 'application/json' } });
    const json = await res.json();
    if (!res.ok || !json || json.ok === false) {
      throw new Error(json?.error || `Request failed (${res.status})`);
    }
    return json.data;
  }

  function renderRoleItem(role, campaignStatus) {
    const roleId = Number(role.role_id);
    const capacity = Number(role.capacity ?? 0);
    const confirmed = Number(role.confirmed_count ?? 0);
    const waitlist = Number(role.waitlist_count ?? 0);
    const hours = escapeHtml(role.hours_credit ?? '0.00');
    const title = escapeHtml(role.role_title ?? 'Volunteer Role');

    const isFull = capacity > 0 && confirmed >= capacity;
    let actionHtml = '';

    if (campaignStatus === 'completed') {
      actionHtml = `<span class="badge status-completed">Finished</span>`;
    } else if (campaignStatus !== 'open') {
      actionHtml = `<span class="badge status-${escapeHtml(campaignStatus)}">${escapeHtml(campaignStatus)}</span>`;
    } else {
      const btnLabel = isFull ? 'Join Waitlist' : 'Register';
      actionHtml = `
        <form action="/volunteer-coordination-portal/api/registrations.php" method="POST">
          <input type="hidden" name="role_id" value="${roleId}" />
          <button type="submit" class="btn btn-primary">${btnLabel}</button>
        </form>
      `;
    }

    const metaExtra =
      role.confirmed_count !== undefined
        ? ` &middot; ${confirmed}/${capacity} confirmed` + (waitlist > 0 ? ` (${waitlist} waitlist)` : '')
        : '';

    return `
      <div class="opportunity-item" data-role-id="${roleId}">
        <div class="opportunity-info">
          <h3>${title}</h3>
          <span>Capacity: ${capacity} &middot; ${hours} hrs${metaExtra}</span>
        </div>
        ${actionHtml}
      </div>
    `;
  }

  function renderCampaignCard(campaign, roles) {
    const id = Number(campaign.campaign_id);
    const status = normalizeStatus(campaign.status);
    const orgLine = campaign.city
      ? `${escapeHtml(campaign.org_name || '')} (${escapeHtml(campaign.city)})`
      : escapeHtml(campaign.org_name || '');

    const rolesHtml = Array.isArray(roles) && roles.length > 0
      ? roles.map((r) => renderRoleItem(r, status)).join('')
      : `<p style="font-size: 0.85rem; color: var(--muted);">No roles listed yet.</p>`;

    return `
      <article class="card" data-campaign-id="${id}" data-status="${escapeHtml(status)}" data-location="${escapeHtml(campaign.location || '')}">
        <div style="display: flex; justify-content: space-between; align-items: center; gap: 0.5rem; margin-bottom: 0.5rem;">
          <h2 class="card-title" style="margin-bottom: 0;">${escapeHtml(campaign.title)}</h2>
          <span class="badge status-${escapeHtml(status)}">${escapeHtml(status)}</span>
        </div>
        <p style="font-size: 0.9rem; color: var(--muted); margin-bottom: 0.75rem;">
          ${escapeHtml(campaign.description || '')}
        </p>
        <div style="font-size: 0.82rem; color: var(--muted); margin-bottom: 1rem; display: flex; flex-direction: column; gap: 0.25rem;">
          <span><strong>Organization:</strong> ${orgLine}</span>
          <span><strong>Location:</strong> ${escapeHtml(campaign.location || '')}</span>
          <span><strong>Date:</strong> ${formatDateRange(campaign.start_date, campaign.end_date)}</span>
        </div>
        <div class="opportunity-list">
          ${rolesHtml}
        </div>
      </article>
    `;
  }

  async function loadCampaigns() {
    const reqId = ++activeRequestId;
    listEl.innerHTML = `<p style="color: var(--muted);">Loading campaigns...</p>`;

    try {
      const campaigns = await fetchJson(buildListUrl());
      if (reqId !== activeRequestId) return;

      if (!Array.isArray(campaigns) || campaigns.length === 0) {
        listEl.innerHTML = `<div class="card"><p style="margin: 0; color: var(--muted);">No campaigns match your current filters.</p></div>`;
        return;
      }

      const details = await Promise.all(
        campaigns.map(async (c) => {
          try {
            const detail = await fetchJson(`${API_URL}?action=show&id=${encodeURIComponent(c.campaign_id)}`);
            return { campaign: { ...c, ...detail }, roles: detail?.roles || [] };
          } catch {
            return { campaign: c, roles: [] };
          }
        })
      );

      if (reqId !== activeRequestId) return;
      listEl.innerHTML = details.map(({ campaign, roles }) => renderCampaignCard(campaign, roles)).join('');
    } catch (err) {
      if (reqId !== activeRequestId) return;
      listEl.innerHTML = `
        <div class="card">
          <p style="margin: 0; color: var(--danger, #b91c1c);">Failed to load campaigns: ${escapeHtml(err.message)}</p>
        </div>
      `;
    }
  }

  function scheduleReload() {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(loadCampaigns, 250);
  }

  searchInput?.addEventListener('input', scheduleReload);
  statusSelect?.addEventListener('change', loadCampaigns);
  cityInput?.addEventListener('input', scheduleReload);

  resetBtn?.addEventListener('click', () => {
    if (searchInput) searchInput.value = '';
    if (statusSelect) statusSelect.value = '';
    if (cityInput) cityInput.value = '';
    loadCampaigns();
  });

  loadCampaigns();
})();

