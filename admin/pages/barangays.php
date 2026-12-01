<?php if (!defined('WAYFARE_ADMIN_LAYOUT')) { http_response_code(404); exit; } ?>
<section class="admin-panel" id="panabo-barangays"><div class="admin-panel-head"><div><span class="section-tag">PSA / PSGC CITY MASTER LIST</span><h2>Panabo barangays</h2><p>All 40 official barangays are imported into MySQL and used in account forms and route endpoint suggestions. <a href="https://psa.gov.ph/classification/psgc/barangays/1102315000" target="_blank" rel="noopener">PSA / PSGC source</a>.</p></div><span class="matrix-state matrix-active"><?= count($data['barangays']) ?> barangays</span></div><div class="table-scroll"><table class="admin-table"><thead><tr><th>PSGC code</th><th>Barangay</th><th>Classification</th></tr></thead><tbody><?php foreach ($data['barangays'] as $barangayRecord): ?><tr><td><?= htmlspecialchars($barangayRecord['psgc_code'], ENT_QUOTES, 'UTF-8') ?></td><td><strong><?= htmlspecialchars($barangayRecord['name'], ENT_QUOTES, 'UTF-8') ?></strong></td><td><?= htmlspecialchars(ucfirst($barangayRecord['classification']), ENT_QUOTES, 'UTF-8') ?></td></tr><?php endforeach; ?></tbody></table></div></section>
<section class="admin-panel" id="panabo-local-reference"><div class="admin-panel-head"><div><span class="section-tag">LOCAL PICKUP REFERENCES</span><h2>Barangay, purok &amp; street directory</h2><p>Search the location references used by registration suggestions and passenger GPS labels. Coordinates are approximate neighborhood anchors.</p></div></div><label class="field-label" for="location-reference-search">Search by barangay, purok, street, or landmark<input class="portal-select" id="location-reference-search" type="search" placeholder="e.g. New Pandan, Purok 4, Strawberry Street"></label><div class="table-scroll"><table class="admin-table"><thead><tr><th>Barangay</th><th>Purok / subdivision</th><th>Street / landmark</th><th>Coordinates</th><th>Area</th></tr></thead><tbody id="location-reference-rows"><tr><td colspan="5" class="empty-row">Loading local reference data…</td></tr></tbody></table></div><p id="location-reference-count" class="muted-copy" aria-live="polite"></p></section>
<script>
(() => {
  const input = document.querySelector('#location-reference-search');
  const body = document.querySelector('#location-reference-rows');
  const count = document.querySelector('#location-reference-count');
  if (!input || !body) return;
  const escapeHtml = (value) => { const node = document.createElement('span'); node.textContent = String(value ?? ''); return node.innerHTML; };
  fetch("<?= htmlspecialchars($basePath, ENT_QUOTES, 'UTF-8') ?>/api/panabo_locations.php", { headers: { Accept: 'application/json' } })
    .then((response) => response.json())
    .then((result) => {
      if (!result.success) throw new Error('Could not load the location directory.');
      const entries = result.locations || [];
      const render = () => {
        const query = input.value.trim().toLocaleLowerCase();
        const matches = entries.filter((entry) => [entry.barangay, entry.purok_or_subdivision, entry.street_or_landmark].some((part) => String(part).toLocaleLowerCase().includes(query)));
        body.innerHTML = matches.slice(0, 100).map((entry) => `<tr><td>${escapeHtml(entry.barangay)}</td><td>${escapeHtml(entry.purok_or_subdivision)}</td><td>${escapeHtml(entry.street_or_landmark)}</td><td>${Number(entry.lat).toFixed(5)}, ${Number(entry.lng).toFixed(5)}</td><td>${entry.is_urban ? 'Urban' : 'Rural'}</td></tr>`).join('') || '<tr><td colspan="5" class="empty-row">No matching locations.</td></tr>';
        count.textContent = `Showing ${Math.min(matches.length, 100)} of ${matches.length} matching references${matches.length > 100 ? ' (refine your search to see more)' : ''}.`;
      };
      input.addEventListener('input', render); render();
    })
    .catch(() => { body.innerHTML = '<tr><td colspan="5" class="empty-row">The location directory is temporarily unavailable.</td></tr>'; });
})();
</script>
