(() => {
  'use strict';

  const trailUrl = document.body.dataset.trailUrl;
  if (!trailUrl) return;

  const dialog = document.createElement('dialog');
  dialog.className = 'trip-history-dialog';
  dialog.innerHTML = '<div class="trip-history-heading"><div><span class="section-tag">COMPLETED TRIP</span><h2>Trip trail</h2></div><button type="button" class="trip-history-close" aria-label="Close trip trail">×</button></div><p class="trip-history-details"></p><p class="trip-history-message" role="status"></p><div class="trip-history-map" aria-label="Map of the completed trip"></div>';
  document.body.append(dialog);

  const details = dialog.querySelector('.trip-history-details');
  const message = dialog.querySelector('.trip-history-message');
  const mapElement = dialog.querySelector('.trip-history-map');
  mapElement.hidden = true;
  let map = null;
  let requestNumber = 0;

  dialog.querySelector('.trip-history-close').addEventListener('click', () => dialog.close());
  dialog.addEventListener('click', (event) => {
    if (event.target === dialog) dialog.close();
  });
  dialog.addEventListener('close', () => {
    requestNumber += 1;
    if (map) {
      map.remove();
      map = null;
    }
  });

  document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-trip-trail]');
    if (!button) return;
    const rideId = Number(button.dataset.tripTrail);
    if (!Number.isSafeInteger(rideId) || rideId < 1) return;
    const currentRequest = ++requestNumber;
    if (map) {
      map.remove();
      map = null;
    }
    mapElement.hidden = true;
    details.textContent = '';
    message.textContent = 'Loading trip trail…';
    if (!dialog.open) dialog.showModal();
    try {
      const url = new URL(trailUrl, window.location.href);
      url.searchParams.set('ride_request_id', String(rideId));
      const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
      const result = await response.json();
      if (currentRequest !== requestNumber) return;
      if (!response.ok || !result.ok) throw new Error(result.message || 'The trip trail could not be loaded.');
      details.textContent = `${result.origin} → ${result.destination} · ${Number(result.distance_km).toFixed(2)} km`;
      const segments = (result.segments || []).map((segment) => segment.filter((point) => Array.isArray(point) && point.length === 2 && point.every(Number.isFinite))).filter((segment) => segment.length);
      if (!segments.length) {
        message.textContent = 'No GPS trail was recorded for this trip.';
        return;
      }
      if (typeof L === 'undefined') throw new Error('The map could not load. Please check your connection.');
      message.textContent = '';
      mapElement.hidden = false;
      map = L.map(mapElement, { zoomControl: true });
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(map);
      const bounds = L.latLngBounds([]);
      for (const segment of segments) {
        L.polyline(segment, { color: '#467235', weight: 5, opacity: 0.9 }).addTo(map);
        segment.forEach((point) => bounds.extend(point));
      }
      L.circleMarker(segments[0][0], { radius: 7, color: '#fff', weight: 2, fillColor: '#ed683c', fillOpacity: 1 }).bindTooltip('Trip start').addTo(map);
      L.circleMarker(segments.at(-1).at(-1), { radius: 7, color: '#fff', weight: 2, fillColor: '#467235', fillOpacity: 1 }).bindTooltip('Trip end').addTo(map);
      if (bounds.isValid()) {
        if (bounds.getNorthEast().equals(bounds.getSouthWest())) map.setView(bounds.getCenter(), 16);
        else map.fitBounds(bounds.pad(0.15), { maxZoom: 17 });
      }
      window.setTimeout(() => map?.invalidateSize(), 50);
    } catch (error) {
      if (currentRequest === requestNumber) message.textContent = error.message || 'The trip trail could not be loaded.';
    }
  });
})();
