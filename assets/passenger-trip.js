(() => {
  const config = window.WayFareTrip || {};
  const node = document.querySelector('#trip-live-map');
  const action = document.querySelector('#trip-action');
  const typeSelect = document.querySelector('#trip-passenger-type');
  if (!node || !action) return;

  const center = [7.3081, 125.6842];
  const bounds = [[7.15, 125.50], [7.45, 125.85]];
  let map = null;
  if (window.L) {
    map = L.map(node, { scrollWheelZoom: true }).setView(center, 14);
    map.setMaxBounds(bounds); map.setMinZoom(11);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(map);
    map.zoomControl.setPosition('topright');
    L.control.scale({ imperial: false, position: 'bottomleft' }).addTo(map);
  }
  const status = document.querySelector('#trip-map-status');
  const securityNotice = document.querySelector('#gps-security-notice');
  const badge = document.querySelector('#trip-state-badge');
  const summary = document.querySelector('#trip-completion-summary');
  const dialog = document.querySelector('#boarding-dialog');
  const money = (n) => `\u20B1${Number(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
  const cleanPlaceLabel = (value) => {
    const parts = String(value || '').replace(/\u00e2\u20ac\u00a2|\u00c2\u00b7|\u00b7|[•]/gu, ',').replace(/\//g, ',')
      .replace(/[\uFFFD]/g, '').split(',').map(part => part.replace(/\s+/g, ' ').trim()).filter(Boolean);
    return [...new Map(parts.map(part => [part.toLocaleLowerCase('en'), part])).values()].join(', ');
  };
  const haversine = (a, b) => {
    const rad = d => d * Math.PI / 180;
    const v = Math.sin(rad(b[0] - a[0]) / 2) ** 2 + Math.cos(rad(a[0])) * Math.cos(rad(b[0])) * Math.sin(rad(b[1] - a[1]) / 2) ** 2;
    return 6371 * 2 * Math.atan2(Math.sqrt(v), Math.sqrt(1 - v));
  };
  const valid = ([lat, lng]) => lat >= bounds[0][0] && lat <= bounds[1][0] && lng >= bounds[0][1] && lng <= bounds[1][1];
  let marker = null, startMarker = null, driverMarker = null, driverExpiryTimer = null, locateMarker = null, locateAccuracyCircle = null, liveAccuracyCircle = null, trace = map ? L.polyline([], { color: '#ed683c', weight: 6, opacity: .96, lineCap: 'round', lineJoin: 'round' }).addTo(map) : null;
  let points = [], trailSegments = [], km = 0, watchId = null, elapsedId = null, syncQueue = Promise.resolve(), pendingSync = null, syncTimer = null, syncInFlight = false, lastSyncAt = 0;
  let startedAt = null, activeId = null, pendingId = null, saving = false, stopping = false, lastPosition = null, lastAcceptedAt = 0, lastAcceptedAccuracy = 0, displayedPoint = null, displayedAt = 0, needsFreshGpsBaseline = false, locationLookup = 0, lastLabelLookupAt = 0, lastLabelLookupPoint = null;
  const elapsed = document.querySelector('#trip-elapsed'), distance = document.querySelector('#trip-distance'), fare = document.querySelector('#trip-live-fare');
  const initial = window.WayFareData?.initialPassengerRequests || [];
  const bootTrip = window.ACTIVE_TRIP || window.WayFareData?.activeTrip || initial.find(r => ['in_transit', 'active', 'awaiting_payment'].includes(r.status));
  const active = ['in_transit', 'active'].includes(bootTrip?.status) ? bootTrip : null;
  const awaiting = bootTrip?.status === 'awaiting_payment' ? bootTrip : null;

  function geolocationMessage(error) {
    if (error?.code === 1) return 'Safari blocked location access. Tap aA in the address bar → Website Settings → Location → Allow. Also make sure iPhone Settings → Privacy & Security → Location Services is on. Return here and tap Confirm again.';
    if (error?.code === 2) return 'Your phone cannot get a GPS fix yet. Move near a window or outdoors and try again.';
    if (error?.code === 3) return 'GPS is taking too long to respond. Keep location services on and try again.';
    return 'Location is unavailable. Check your phone location settings and try again.';
  }
  function acquireAccuratePosition(targetAccuracy = 35, waitMs = 8000) {
    return new Promise((resolve, reject) => {
      if (!navigator.geolocation) { reject({ code: 2 }); return; }
      let best = null, watcher = null, settled = false;
      const finish = (position, error = null) => {
        if (settled) return;
        settled = true;
        clearTimeout(timer);
        if (watcher !== null) navigator.geolocation.clearWatch(watcher);
        if (position) resolve(position); else reject(error || { code: 2 });
      };
      const timer = window.setTimeout(() => best ? finish(best) : finish(null, { code: 3 }), waitMs);
      watcher = navigator.geolocation.watchPosition(position => {
        if (!best || Number(position.coords.accuracy) < Number(best.coords.accuracy)) best = position;
        if (Number(position.coords.accuracy) <= targetAccuracy) finish(position);
      }, error => best ? finish(best) : finish(null, error), {
        enableHighAccuracy: true,
        maximumAge: 0,
        timeout: waitMs + 2000
      });
    });
  }
  async function nearestPlaceLabel(point) {
    if (!config.locationsUrl) return null;
    try {
      const url = new URL(config.locationsUrl, window.location.href);
      url.searchParams.set('lat', point[0]);
      url.searchParams.set('lng', point[1]);
      const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
      const result = await response.json();
      return response.ok && result.success ? result.location : null;
    } catch (_) { return null; }
  }
  map?.on('click', async (event) => {
    const point = [event.latlng.lat, event.latlng.lng];
    const place = await nearestPlaceLabel(point);
    const label = place?.label
      ? `Near ${escapeHtml(cleanPlaceLabel(place.label))} · approximately ${Number(place.distance_m || 0)} m from the reference`
      : `GPS ${point[0].toFixed(5)}, ${point[1].toFixed(5)}`;
    L.popup().setLatLng(point).setContent(`<strong>Map location</strong><br>${label}`).openOn(map);
  });
  function showGpsMessage(message, error = false) {
    if (status) status.textContent = message;
    if (securityNotice && error) securityNotice.textContent = message;
  }

  if (securityNotice && !window.isSecureContext) {
    securityNotice.hidden = false;
    securityNotice.textContent = 'Phone GPS needs a secure HTTPS page. Open WayFare using your Cloudflare Tunnel or ngrok HTTPS link.';
  }

  function quote(distanceKm) {
    const m = config.matrix || {};
    const base = Number(m.base_fare || 15), baseKm = Number(m.base_distance_km || 3), rate = Number(m.succeeding_rate || 2);
    const units = Math.ceil(Math.max(0, distanceKm - baseKm) - .000001);
    const regularFare = base + units * rate;
    const discount = typeSelect.value === 'regular' ? 0 : Math.max(0, base - Number(m.discounted_base_fare ?? base * .8));
    return Math.max(0, regularFare - discount);
  }
  function updateTelemetry() {
    if (startedAt) { const sec = Math.floor((Date.now() - startedAt) / 1000); elapsed.textContent = `${String(Math.floor(sec / 60)).padStart(2, '0')}:${String(sec % 60).padStart(2, '0')}`; }
    distance.textContent = `${km.toFixed(2)} km`; fare.textContent = money(quote(km));
  }
  function stopSensors() {
    if (watchId !== null && navigator.geolocation) navigator.geolocation.clearWatch(watchId);
    if (elapsedId !== null) clearInterval(elapsedId);
    watchId = elapsedId = null;
    if (syncTimer !== null) clearTimeout(syncTimer);
    syncTimer = null; pendingSync = null;
  }
  function sendPendingSync() {
    if (syncTimer !== null) clearTimeout(syncTimer);
    syncTimer = null;
    if (syncInFlight) return syncQueue;
    const item = pendingSync; pendingSync = null;
    if (!item || activeId !== item.rideId) return Promise.resolve();
    lastSyncAt = Date.now();
    syncInFlight = true;
    syncQueue = syncQueue.catch(() => {}).then(async () => {
      if (activeId !== item.rideId || stopping) return;
      const response = await fetch(config.syncUrl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': config.csrf }, body: JSON.stringify({ ride_request_id: item.rideId, latitude: item.point[0], longitude: item.point[1], rebase_location: item.rebase }) });
      const result = await response.json();
      if (!response.ok || !(result.success || result.ok)) throw new Error(result.message || 'Location update paused.');
      if (activeId === item.rideId && !stopping) { km = Math.max(km, Number(result.total_km)); updateTelemetry(); }
    }).finally(() => {
      syncInFlight = false;
      if (pendingSync && activeId === pendingSync.rideId && !stopping && syncTimer === null) {
        const delay = pendingSync.rebase ? 0 : Math.max(0, 1000 - (Date.now() - lastSyncAt));
        syncTimer = setTimeout(() => sendPendingSync().catch(() => {
          if (activeId && !stopping) status.textContent = 'Location sync is temporarily unavailable. Tracking continues on this device.';
        }), delay);
      }
    });
    return syncQueue;
  }
  function syncPosition(point, rebase = false) {
    if (!activeId) return Promise.resolve();
    pendingSync = { rideId: activeId, point, rebase };
    const wait = rebase ? 0 : Math.max(0, 1000 - (Date.now() - lastSyncAt));
    if (wait === 0) return sendPendingSync();
    if (syncTimer === null) syncTimer = setTimeout(() => {
      sendPendingSync().catch(() => {
        if (activeId && !stopping) status.textContent = 'Location sync is temporarily unavailable. Tracking continues on this device.';
      });
    }, wait);
    return Promise.resolve();
  }
  async function resolveLocalLabel(point, force = false) {
    if (!config.locationsUrl) return;
    const now = Date.now();
    if (!force && lastLabelLookupPoint && now - lastLabelLookupAt < 10000 && haversine(lastLabelLookupPoint, point) < .1) return;
    const lookup = ++locationLookup;
    lastLabelLookupAt = now; lastLabelLookupPoint = point;
    try {
      const url = new URL(config.locationsUrl, window.location.href);
      url.searchParams.set('lat', point[0]); url.searchParams.set('lng', point[1]);
      const response = await fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
      const result = await response.json();
      if (lookup === locationLookup && response.ok && result.success && result.location) {
        const target = document.querySelector('#trip-place-label');
        if (target) target.textContent = `Near ${cleanPlaceLabel(result.location.label)} (about ${Number(result.location.distance_m || 0)} m from an approximate map reference)`;
      }
    } catch (_) { /* Keep the last known label when the directory is briefly unavailable. */ }
  }
  function updateLiveAccuracy(point, accuracy) {
    if (!map || !Number.isFinite(accuracy) || accuracy <= 0) return;
    const radius = accuracy;
    if (!liveAccuracyCircle) liveAccuracyCircle = L.circle(point, { radius, color: '#467235', weight: 1, opacity: .35, fillColor: '#467235', fillOpacity: .06, interactive: false }).addTo(map);
    else liveAccuracyCircle.setLatLng(point).setRadius(radius);
  }
  function trailKey(rideId) { return `wayfare-trip-trail-${rideId}`; }
  function saveTrail() {
    if (!activeId) return;
    try { sessionStorage.setItem(trailKey(activeId), JSON.stringify(trailSegments)); } catch (_) { /* Continue without reload persistence when storage is unavailable. */ }
  }
  function restoreTrail(rideId) {
    try {
      const saved = JSON.parse(sessionStorage.getItem(trailKey(rideId)) || '[]');
      if (Array.isArray(saved) && saved.length <= 100 && saved.every(segment => Array.isArray(segment) && segment.length <= 3000 && segment.every(valid))) return saved;
    } catch (_) { /* A damaged or unavailable cache must not interrupt tracking. */ }
    return [];
  }
  function recordTrailPoint(point, newSegment = false) {
    if (newSegment || !trailSegments.length) trailSegments.push([point]);
    else trailSegments.at(-1).push(point);
    trace?.setLatLngs(trailSegments);
    if (map && !startMarker) startMarker = L.circleMarker(trailSegments[0][0], { radius: 6, color: '#fff', weight: 2, fillColor: '#ed683c', fillOpacity: 1 }).bindTooltip('Trip start').addTo(map);
    saveTrail();
  }
  function showObservedPosition(point, accuracy, observedAt = Date.now()) {
    if (!map) return;
    if (!displayedPoint || observedAt <= displayedAt || observedAt - displayedAt > 15000) {
      displayedPoint = point;
    } else {
      const movementMeters = haversine(displayedPoint, point) * 1000;
      const gain = Math.max(.25, Math.min(1, movementMeters / Math.max(accuracy, 5)));
      displayedPoint = [
        displayedPoint[0] + (point[0] - displayedPoint[0]) * gain,
        displayedPoint[1] + (point[1] - displayedPoint[1]) * gain
      ];
    }
    displayedAt = observedAt;
    if (!marker) {
      marker = L.circleMarker(displayedPoint, { radius: 9, color: '#fff', weight: 3, fillColor: '#467235', fillOpacity: 1 }).addTo(map);
      map.setView(displayedPoint, 16);
    } else {
      marker.setLatLng(displayedPoint);
      const center = map.getCenter();
      const followThresholdKm = Math.max(.008, Math.min(.02, accuracy / 2000));
      if (haversine([center.lat, center.lng], displayedPoint) >= followThresholdKm) map.panTo(displayedPoint, { animate: true });
    }
    marker.bindTooltip(`Smoothed phone position (about ${Math.round(accuracy)} m GPS accuracy)`);
    updateLiveAccuracy(point, accuracy);
  }
  function showDriverPosition(ride) {
    if (!map) return;
    if (driverExpiryTimer !== null) clearTimeout(driverExpiryTimer);
    driverExpiryTimer = null;
    const latitude = ride?.driver_latitude === null || ride?.driver_latitude === undefined ? NaN : Number(ride.driver_latitude);
    const longitude = ride?.driver_longitude === null || ride?.driver_longitude === undefined ? NaN : Number(ride.driver_longitude);
    if (!Number.isFinite(latitude) || !Number.isFinite(longitude) || !valid([latitude, longitude])) {
      if (driverMarker) map.removeLayer(driverMarker);
      driverMarker = null;
      return;
    }
    const point = [latitude, longitude];
    if (!driverMarker) driverMarker = L.circleMarker(point, { radius: 9, color: '#fff', weight: 3, fillColor: '#283f24', fillOpacity: 1 }).addTo(map);
    else driverMarker.setLatLng(point);
    driverMarker.bindTooltip('Assigned driver (recent phone location)');
    driverExpiryTimer = setTimeout(() => showDriverPosition(null), 45000);
  }
  function addPoint(point, acceptedAt = Date.now()) {
    if (!valid(point)) { status.textContent = 'Location must remain inside Panabo City. Tracking paused.'; return; }
    const previous = points.at(-1);
    if (!previous) {
      points.push(point);
      recordTrailPoint(point, true);
    } else {
      const segment = haversine(previous, point); if (segment < .003) return;
      points.push(point); km += segment;
      recordTrailPoint(point);
    }
    lastPosition = point; lastAcceptedAt = acceptedAt || Date.now(); updateTelemetry(); resolveLocalLabel(point);
    status.textContent = 'Your live trip location is being recorded.';
    syncPosition(point).catch(() => {
      if (activeId && !stopping) status.textContent = 'Location sync is temporarily unavailable. Tracking continues and the latest point will be sent when you stop.';
    });
  }
  function startSensors() {
    if (elapsedId === null) elapsedId = setInterval(updateTelemetry, 1000);
    if (navigator.geolocation && watchId === null) {
      watchId = navigator.geolocation.watchPosition(p => {
        const point = [p.coords.latitude, p.coords.longitude];
        const accuracy = Number(p.coords.accuracy);
        const observedAt = Number(p.timestamp);
        if (!Number.isFinite(observedAt) || observedAt > Date.now() + 5000 || Date.now() - observedAt > 15000) {
          status.textContent = 'Waiting for a fresh phone location update.';
          return;
        }
        if (!valid(point)) { status.textContent = 'Location must remain inside Panabo City. Tracking paused.'; return; }
        if (!Number.isFinite(accuracy) || accuracy <= 0 || accuracy > 100) { status.textContent = 'Phone location is too uncertain to display. Waiting for a better fix.'; return; }
        if (accuracy > 35) {
          showObservedPosition(point, accuracy, observedAt);
          status.textContent = `Phone position is approximate (about ${Math.round(accuracy)} m accuracy). Distance waits for a better fix.`;
          return;
        }
        if (needsFreshGpsBaseline) {
          needsFreshGpsBaseline = false;
          points = [point]; lastPosition = point; lastAcceptedAt = observedAt; lastAcceptedAccuracy = accuracy;
          recordTrailPoint(point, true);
          showObservedPosition(point, accuracy, observedAt); updateTelemetry(); resolveLocalLabel(point, true); syncPosition(point, true).catch(() => {});
          status.textContent = `GPS fixed (about ${Math.round(accuracy)} m accuracy). Following your live location.`;
          return;
        }
        if (points.length) {
          const deltaMeters = haversine(points.at(-1), point) * 1000;
          const deltaSeconds = (observedAt - lastAcceptedAt) / 1000;
          const movementThreshold = Math.max(8, Math.min(25, Math.hypot(accuracy, lastAcceptedAccuracy) * .6));
          if (deltaMeters < movementThreshold) {
            showObservedPosition(point, accuracy, observedAt);
            status.textContent = `Phone position updated (about ${Math.round(accuracy)} m accuracy). Distance waits for confirmed movement.`;
            return;
          }
          if (deltaSeconds <= 0 || (deltaMeters / deltaSeconds) * 3.6 > 65) {
            status.textContent = 'A GPS jump was filtered. Waiting for the next accurate reading.';
            return;
          }
          if ((deltaMeters / deltaSeconds) * 3.6 < 1.5) {
            showObservedPosition(point, accuracy, observedAt);
            status.textContent = 'GPS is steady. Waiting for confirmed movement before adding distance.';
            return;
          }
          const reportedSpeed = p.coords.speed;
          if (reportedSpeed !== null && Number.isFinite(Number(reportedSpeed)) && Number(reportedSpeed) < .5 && deltaMeters < Math.max(accuracy, lastAcceptedAccuracy) * 2) {
            showObservedPosition(point, accuracy, observedAt);
            status.textContent = 'Phone position updated. Stationary GPS drift was excluded from distance.';
            return;
          }
          lastAcceptedAccuracy = accuracy; showObservedPosition(point, accuracy, observedAt);
          addPoint(point, observedAt);
        } else { lastAcceptedAccuracy = accuracy; showObservedPosition(point, accuracy, observedAt); addPoint(point, observedAt); }
      }, error => showGpsMessage(geolocationMessage(error), true), { enableHighAccuracy: true, maximumAge: 0, timeout: 15000 });
      status.textContent = 'Waiting for your Panabo location. Allow browser location access to draw your path.';
    } else status.textContent = 'Trip is active, but this browser does not support location tracking.';
  }
  function setActive(ride, resumed = false) {
    activeId = Number(ride.id ?? ride.ride_request_id); if (!activeId) return; pendingId = null; config.activeBookingId = activeId;
    typeSelect.value = ride.fare_type === 'regular' ? 'regular' : 'discounted'; typeSelect.disabled = true;
    km = Number(ride.total_km || 0); startedAt = ride.started_at ? new Date(String(ride.started_at).replace(' ', 'T')).getTime() : Date.now();
    points = []; trailSegments = restoreTrail(activeId); lastAcceptedAt = 0; displayedPoint = null; displayedAt = 0; needsFreshGpsBaseline = !ride.fresh_start_fix; lastAcceptedAccuracy = Number(ride.gps_accuracy || 0); trace?.setLatLngs(trailSegments); if (marker && map) map.removeLayer(marker); marker = null;
    if (startMarker && map) map.removeLayer(startMarker); startMarker = null;
    if (map && trailSegments.length) startMarker = L.circleMarker(trailSegments[0][0], { radius: 6, color: '#fff', weight: 2, fillColor: '#ed683c', fillOpacity: 1 }).bindTooltip('Trip start').addTo(map);
    if (liveAccuracyCircle && map) map.removeLayer(liveAccuracyCircle); liveAccuracyCircle = null; lastSyncAt = 0; pendingSync = null;
    if (locateMarker && map) map.removeLayer(locateMarker); locateMarker = null;
    if (locateAccuracyCircle && map) map.removeLayer(locateAccuracyCircle); locateAccuracyCircle = null;
    const point = Number.isFinite(Number(ride.trip_current_lat)) && ride.trip_current_lat !== null && Number.isFinite(Number(ride.trip_current_lng)) && ride.trip_current_lng !== null
      ? [Number(ride.trip_current_lat), Number(ride.trip_current_lng)]
      : Number.isFinite(Number(ride.start_lat)) && ride.start_lat !== null && Number.isFinite(Number(ride.start_lng)) && ride.start_lng !== null
        ? [Number(ride.start_lat), Number(ride.start_lng)] : null;
    lastAcceptedAt = Date.now();
    // Never display a made-up city-center position. Wait for the phone GPS fix
    // when this ride was started without location permission.
    points = point ? [point] : []; lastPosition = point;
    if (map && point) {
      marker = L.circleMarker(point, { radius: 9, color: '#fff', weight: 3, fillColor: '#467235', fillOpacity: 1 }).addTo(map);
      marker.bindTooltip('Waiting for a fresh phone GPS fix'); map.setView(point, 16);
    }
    if (ride.fresh_start_fix && point && !trailSegments.length) recordTrailPoint(point, true);
    updateTelemetry();
    action.hidden = false; action.disabled = false; action.dataset.mode = 'stop'; action.textContent = 'Stop Trip'; action.classList.add('is-trip-active');
    badge.classList.add('is-tracking'); badge.querySelector('span').textContent = 'Tracking';
    document.querySelector('#trip-card-title').textContent = 'Your trip is in progress';
    document.querySelector('#active-trip-banner').hidden = false;
    document.querySelector('#active-trip-banner').textContent = `Active trip in progress - Body #${ride.trip_body_number || ride.body_number || '-'}${ride.trip_reference ? ` | ${ride.trip_reference}` : ''}`;
    const placeLabel = document.querySelector('#trip-place-label');
    if (placeLabel && ride.start_location_label) placeLabel.textContent = `Pickup reference: ${cleanPlaceLabel(ride.start_location_label)}. Live location updates follow your phone GPS.`;
    status.textContent = !map ? 'Map is unavailable, but this trip is active and Stop Trip remains available.' : point ? (resumed ? 'Active trip restored. Tracking has resumed; Stop Trip is available below.' : 'Trip started. Your distance and fare update as you move.') : 'Trip started. Allow location access to show your position and measure distance; no location is being guessed.';
    updateTelemetry(); startSensors();
  }
  function showAwaiting(ride) {
    pendingId = Number(ride.id ?? ride.ride_request_id) || pendingId; activeId = null; stopping = false; stopSensors(); typeSelect.disabled = true;
    marker?.setStyle({ fillColor: '#ed683c' });
    marker?.bindTooltip('Trip end');
    showDriverPosition(null);
    km = Number(ride.total_km ?? ride.distance_km ?? 0);
    distance.textContent = `${km.toFixed(2)} km`;
    fare.textContent = money(ride.total_fare ?? ride.fare_amount ?? 0);
    const durationSeconds = Number(ride.elapsed_seconds) || (ride.started_at && ride.ended_at
      ? Math.max(0, Math.floor((new Date(String(ride.ended_at).replace(' ', 'T')) - new Date(String(ride.started_at).replace(' ', 'T'))) / 1000)) : 0);
    elapsed.textContent = ride.elapsed_label || `${String(Math.floor(durationSeconds / 60)).padStart(2, '0')}:${String(durationSeconds % 60).padStart(2, '0')}`;
    summary.hidden = false; document.querySelector('#trip-summary-heading').textContent = 'WAITING FOR DRIVER CASH CONFIRMATION';
    document.querySelector('#trip-final-fare').textContent = money(ride.total_fare ?? ride.fare_amount ?? 0);
    document.querySelector('#trip-final-details').textContent = `Body #${ride.trip_body_number || ride.body_number || '-'} | ${km.toFixed(2)} km | ${ride.fare_type === 'regular' ? 'Regular' : 'Student / Senior / PWD (20% discount)'}`;
    const breakdown = ride.breakdown || ride;
    const discount = breakdown.discount_amount ?? (breakdown.discount_rate ? Math.max(0, Number(breakdown.base_fare || 0) * Number(breakdown.discount_rate) / 100) : 0);
    document.querySelector('#trip-final-breakdown').textContent = `Base ${money(breakdown.base_fare ?? breakdown.base_fare_applied)} + succeeding distance ${money(breakdown.succeeding_amount)} - discount ${money(discount)} = ${money(ride.total_fare ?? ride.fare_amount ?? 0)} cash fare.`;
    document.querySelector('#trip-card-title').textContent = 'Trip ended'; status.textContent = 'Waiting for your driver to confirm cash payment.';
    const placeLabel = document.querySelector('#trip-place-label');
    if (placeLabel) placeLabel.textContent = `Pickup: ${cleanPlaceLabel(ride.start_location_label || 'Panabo pickup')} | Destination: ${cleanPlaceLabel(ride.end_location_label || 'Destination reference unavailable')} (approximate)`;
    action.hidden = true;
    const nextTripButton = document.querySelector('#trip-new');
    nextTripButton.hidden = false; nextTripButton.disabled = true; nextTripButton.textContent = 'Available after payment confirmation';
    document.querySelector('#active-trip-banner').hidden = false; document.querySelector('#active-trip-banner').textContent = `Trip ended - Body #${ride.trip_body_number || ride.body_number || '-'} | waiting for cash confirmation.`;
  }
  function showCompleted(ride) {
    resetReady();
    document.querySelector('#trip-card-title').textContent = 'Trip completed';
    status.textContent = 'Cash payment confirmed and this trip was added to your fare history.';
    document.querySelector('#trip-summary-heading').textContent = 'TRIP COMPLETED & LOGGED';
    document.querySelector('#trip-final-fare').textContent = money(ride.total_fare ?? ride.fare_amount ?? 0);
    document.querySelector('#trip-final-details').textContent = `Body #${ride.trip_body_number || ride.body_number || '-'} | ${Number(ride.total_km ?? ride.distance_km ?? 0).toFixed(2)} km | ${ride.fare_type === 'regular' ? 'Regular' : 'Student / Senior / PWD (20% discount)'}`;
    document.querySelector('#trip-final-breakdown').textContent = `${cleanPlaceLabel(ride.start_location_label || ride.origin_name || 'Panabo pickup')} to ${cleanPlaceLabel(ride.end_location_label || ride.destination_name || 'Panabo stop')}`;
    const nextTripButton = document.querySelector('#trip-new');
    nextTripButton.hidden = false; nextTripButton.disabled = false; nextTripButton.textContent = 'Start another trip';
    summary.hidden = false; action.hidden = true;
    document.querySelector('#trip-place-label').textContent = `Pickup: ${cleanPlaceLabel(ride.start_location_label || ride.origin_name || 'Panabo pickup')} | Destination: ${cleanPlaceLabel(ride.end_location_label || ride.destination_name || 'Panabo stop')}`;
    document.querySelector('#active-trip-banner').hidden = true;
    document.querySelector('#passenger-trip-tracker')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }
  async function beginTrip() {
    if (!window.isSecureContext) {
      if (securityNotice) securityNotice.hidden = false;
      showGpsMessage('Open WayFare through its HTTPS tunnel link to use phone GPS.', true);
      return;
    }
    const error = document.querySelector('#boarding-error'); error.textContent = '';
    document.querySelector('#boarding-rate-type').value = typeSelect.value;
    dialog.showModal(); document.querySelector('#boarding-body-number').focus();
  }
  async function confirmBoarding() {
    const button = document.querySelector('#boarding-confirm'), error = document.querySelector('#boarding-error');
    const number = document.querySelector('#boarding-body-number').value.trim();
    if (!number) { error.textContent = 'Enter the tricycle body / MTOP number.'; return; }
    if (!window.isSecureContext) {
      const message = 'Phone GPS needs HTTPS. Open WayFare through the Cloudflare Tunnel or ngrok HTTPS link.';
      error.textContent = message; showGpsMessage(message, true); return;
    }
    button.disabled = true; button.textContent = 'Finding your location…'; error.textContent = '';
    try {
      let coords = null, gpsIssue = null, gpsAccuracy = 0;
      try {
        const position = await acquireAccuratePosition();
        const candidate = [position.coords.latitude, position.coords.longitude];
        if (!valid(candidate)) throw new Error('Your GPS fix is outside Panabo City. Move to your actual location in Panabo and retry, or start boarding and enable location afterward.');
        const reportedAccuracy = Number(position.coords.accuracy);
        if (!Number.isFinite(reportedAccuracy) || reportedAccuracy > 35) throw new Error(Number.isFinite(reportedAccuracy)
          ? `GPS accuracy is about ${Math.round(reportedAccuracy)} m. Boarding can continue, but distance tracking will wait for a more accurate fix.`
          : 'Your phone did not return GPS accuracy. Boarding can continue while WayFare waits for a valid location fix.');
        coords = candidate; gpsAccuracy = reportedAccuracy;
      } catch (gpsError) {
        // Boarding should not fail solely because GPS permission is denied or
        // temporarily unavailable. Start the ride with null coordinates and
        // let the live watcher begin from the first real fix.
        gpsIssue = gpsError?.message || geolocationMessage(gpsError);
      }
      const response = await fetch(config.startUrl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': config.csrf }, body: JSON.stringify({ body_number: number, fare_type: document.querySelector('#boarding-rate-type').value, start_lat: coords?.[0] ?? null, start_lng: coords?.[1] ?? null }) });
      const result = await response.json();
      if (!response.ok || !result.ok) {
        if (result.active_trip) {
          dialog.close();
          if (['in_transit', 'active'].includes(result.active_trip.status)) setActive(result.active_trip, true);
          else if (result.active_trip.status === 'awaiting_payment') showAwaiting(result.active_trip);
          return;
        }
        if (response.status === 409 && /already have an active trip/i.test(result.message || '')) {
          dialog.close(); await refreshBookings();
          if (activeId || pendingId) return;
        }
        throw new Error(result.message || 'That tricycle could not be verified.');
      }
      dialog.close(); lastPosition = coords;
      setActive({ ...result.ride, start_lat: coords?.[0] ?? null, start_lng: coords?.[1] ?? null, trip_current_lat: coords?.[0] ?? null, trip_current_lng: coords?.[1] ?? null, fresh_start_fix: Boolean(coords), gps_accuracy: gpsAccuracy });
      window.WayFareTrip.activeBookingId = activeId;
      if (gpsIssue) showGpsMessage(`Ride started. ${gpsIssue} Enable location access to begin distance tracking.`, true);
    } catch (e) {
      const message = e?.code ? geolocationMessage(e) : (e.message || 'Unable to start this trip.');
      error.textContent = message; showGpsMessage(message, Boolean(e?.code));
    }
    finally { button.disabled = false; button.textContent = 'Confirm number & start trip'; }
  }
  async function finishTrip() {
    if (saving || !activeId) return; saving = true; stopping = true; action.disabled = true; stopSensors();
    try {
      const finalPoint = lastPosition;
      const payload = { ride_request_id: activeId, total_km: km };
      if (finalPoint) { payload.latitude = finalPoint[0]; payload.longitude = finalPoint[1]; }
      const response = await fetch(config.saveUrl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': config.csrf }, body: JSON.stringify(payload) });
      const result = await response.json(); if (!response.ok || !(result.success || result.ok)) throw new Error(result.message || 'Trip could not be stopped.');
      showAwaiting({ ...result.record, breakdown: result.breakdown, elapsed_label: result.elapsed_label, ended_at: new Date().toISOString(), total_fare: result.breakdown.total_fare, total_km: result.record.distance_km, trip_body_number: result.record.body_number, fare_type: result.record.fare_type });
      window.WayFareTrip.activeBookingId = null;
      refreshBookings();
    } catch (e) { stopping = false; action.disabled = false; status.textContent = e.message || 'Could not stop trip. Try again.'; startSensors(); }
    finally { saving = false; }
  }
  function resetReady() {
    const previousRideId = activeId || pendingId;
    if (previousRideId) { try { sessionStorage.removeItem(trailKey(previousRideId)); } catch (_) { /* Storage may be unavailable. */ } }
    stopSensors(); activeId = null; pendingId = null; stopping = false; config.activeBookingId = null; km = 0; startedAt = null; points = []; lastPosition = null; lastAcceptedAt = 0; displayedPoint = null; displayedAt = 0;
    trailSegments = []; if (startMarker && map) map.removeLayer(startMarker); startMarker = null;
    showDriverPosition(null);
    trace?.setLatLngs([]); if (marker && map) map.removeLayer(marker); marker = null;
    summary.hidden = true; document.querySelector('#trip-new').hidden = true; document.querySelector('#active-trip-banner').hidden = true;
    document.querySelector('#trip-card-title').textContent = 'Ready when you are';
    status.textContent = 'Enter the tricycle body number to begin tracking your trip.';
    action.hidden = false; action.disabled = false; action.dataset.mode = 'start'; action.textContent = 'Start Trip'; action.classList.remove('is-trip-active');
    badge.classList.remove('is-tracking', 'is-saved'); badge.querySelector('span').textContent = 'Ready';
    typeSelect.disabled = false; elapsed.textContent = '00:00'; distance.textContent = '0.00 km'; lastAcceptedAccuracy = 0; updateTelemetry();
  }
  async function refreshBookings() {
    try {
      const historyUrl = new URL(config.requestsUrl, window.location.href);
      historyUrl.searchParams.set('period', config.period || 'day');
      const response = await fetch(historyUrl, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
      const result = await response.json(); if (!response.ok || !result.ok) return;
      const activeRide = (result.requests || []).find(r => ['in_transit', 'active'].includes(r.status));
      const pending = (result.requests || []).find(r => r.status === 'awaiting_payment');
      const justCompleted = pendingId && (result.requests || []).find(r => Number(r.id) === pendingId && r.status === 'completed');
      if (activeRide && Number(activeRide.id) !== activeId) setActive(activeRide, true);
      else if (pending && Number(pending.id) !== pendingId) showAwaiting(pending);
      else if (justCompleted) showCompleted(justCompleted);
      showDriverPosition(activeRide || null);
      if (!activeId && !pendingId) {
        for (const p of ['day', 'week', 'month']) {
          const s = result.summary?.[p]; if (!s) continue;
          const total = document.querySelector(`[data-summary-total="${p}"]`), trips = document.querySelector(`[data-summary-trips="${p}"]`), dist = document.querySelector(`[data-summary-distance="${p}"]`), miniTotal = document.querySelector(`[data-mini-expense="${p}"]`);
          if (total) total.textContent = Number(s.total).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
          if (miniTotal) miniTotal.textContent = Number(s.total).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
          if (trips) trips.textContent = s.trips; if (dist) dist.textContent = Number(s.distance_km).toFixed(2);
        }
        const tbody = document.querySelector('#fare-history-rows');
        if (tbody) tbody.innerHTML = (result.history || []).map(r => `<tr><td>${new Date(String(r.created_at).replace(' ', 'T')).toLocaleString('en-PH')}</td><td>${escapeHtml(r.body_number || '-')}</td><td>${r.fare_type === 'regular' ? 'Regular' : '20% Discount'}</td><td>${escapeHtml(r.trip_origin || 'Panabo pickup')} &rarr; ${escapeHtml(r.trip_destination || 'Panabo stop')}</td><td>${Number(r.distance_km).toFixed(2)} km</td><td class="fare-cell">${money(r.fare_amount)}</td><td><button type="button" class="trail-view-button" data-trip-trail="${Number(r.ride_request_id)}">View trail</button></td></tr>`).join('') || '<tr><td colspan="7" class="empty-row">No completed trips yet.</td></tr>';
      }
    } catch (_) { /* Keep the last good portal state during brief disconnects. */ }
  }
  async function refreshFareMatrix() {
    if (!config.matrixUrl) return;
    try {
      const response = await fetch(config.matrixUrl, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
      const result = await response.json();
      if (response.ok && result.ok && result.matrix) { config.matrix = result.matrix; updateTelemetry(); }
    } catch (_) { /* Keep the last valid matrix during a brief connection loss. */ }
  }
  function escapeHtml(s) { const d = document.createElement('div'); d.textContent = String(s ?? ''); return d.innerHTML; }

  action.addEventListener('click', () => action.dataset.mode === 'stop' ? finishTrip() : beginTrip());
  document.querySelector('#boarding-confirm').addEventListener('click', confirmBoarding);
  typeSelect.addEventListener('change', updateTelemetry);
  const locateButton = document.querySelector('#trip-locate');
  const locationFeedback = document.querySelector('#trip-location-feedback');
  function showLocationFeedback(message, error = false) {
    if (locationFeedback) {
      locationFeedback.textContent = message;
      locationFeedback.classList.toggle('is-error', error);
      locationFeedback.classList.add('is-visible');
    }
    if (status) status.textContent = message;
  }
  locateButton?.addEventListener('click', () => {
    if (!map) { showLocationFeedback('Map is unavailable right now.', true); return; }
    if (!navigator.geolocation) { showLocationFeedback('Location is not supported by this browser.', true); return; }
    locateButton.disabled = true;
    locateButton.textContent = 'Finding you…';
    acquireAccuratePosition(20, 15000).then(async position => {
      locateButton.disabled = false;
      locateButton.textContent = 'Locate me';
      const c = [position.coords.latitude, position.coords.longitude];
      if (!valid(c)) { showLocationFeedback('Your location is outside the Panabo City map area.', true); return; }
      const reportedAccuracy = Number(position.coords.accuracy);
      const accuracy = Math.max(5, Number.isFinite(reportedAccuracy) && reportedAccuracy > 0 ? reportedAccuracy : 100);
      const ownLocationIcon = L.divIcon({
        className: 'wayfare-location-icon',
        html: '<span class="wayfare-location-dot"><i></i><b>You</b></span>',
        iconSize: [34, 42],
        iconAnchor: [17, 21]
      });
      let currentMarker;
      if (activeId) {
        if (!marker) marker = L.circleMarker(c, { radius: 9, color: '#fff', weight: 3, fillColor: '#467235', fillOpacity: 1 }).addTo(map);
        currentMarker = marker;
        currentMarker.setLatLng(c).bindTooltip('Your live position');
      } else {
        if (!locateMarker) locateMarker = L.marker(c, { icon: ownLocationIcon, zIndexOffset: 1200, keyboard: true, title: 'Your current location' }).addTo(map);
        else locateMarker.setLatLng(c).setIcon(ownLocationIcon);
        currentMarker = locateMarker;
      }
      if (locateAccuracyCircle) locateAccuracyCircle.setLatLng(c).setRadius(Math.min(accuracy, 500));
      else locateAccuracyCircle = L.circle(c, { radius: Math.min(accuracy, 500), color: '#1776b8', weight: 1, opacity: .65, fillColor: '#1776b8', fillOpacity: .08, interactive: false }).addTo(map);
      if (activeId) {
        // A manual fresh fix can recover an active trip after the user grants
        // location permission in iOS/Android settings without restarting it.
        showObservedPosition(c, accuracy);
        if (accuracy <= 35) {
          points = [c]; lastPosition = c; lastAcceptedAt = Date.now(); lastAcceptedAccuracy = accuracy;
          needsFreshGpsBaseline = false; recordTrailPoint(c, true);
          syncPosition(c, true).catch(() => {});
          if (watchId !== null) navigator.geolocation.clearWatch(watchId);
          watchId = null; startSensors();
        }
      }
      const place = await nearestPlaceLabel(c);
      const placeText = place?.label ? ` Near ${escapeHtml(cleanPlaceLabel(place.label))}; nearest map reference is about ${Number(place.distance_m || 0)} m away.` : '';
      const accuracyText = `GPS accuracy is about ${Math.round(accuracy)} m.`;
      currentMarker.bindPopup(`<strong>Your current location</strong><br>${accuracyText}${placeText}`).openPopup();
      map.flyTo(c, Math.max(map.getZoom(), accuracy <= 30 ? 17 : accuracy <= 80 ? 16 : 15), { duration: 0.65 });
      showLocationFeedback(`You are here. ${accuracyText}${placeText}`);
    }).catch(error => {
      locateButton.disabled = false;
      locateButton.textContent = 'Locate me';
      showLocationFeedback(geolocationMessage(error), true);
    });
  });
  document.querySelector('#trip-new')?.addEventListener('click', () => {
    if (pendingId) return;
    resetReady();
    document.querySelector('#passenger-trip-tracker')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
  });
  map?.invalidateSize();
  if (active) setActive(active, true); else if (awaiting) showAwaiting(awaiting);
  showDriverPosition(initial.find(r => ['in_transit', 'active'].includes(r.status)) || null);
  refreshBookings(); window.setInterval(refreshBookings, 2500); window.setInterval(refreshFareMatrix, 12000);
})();
