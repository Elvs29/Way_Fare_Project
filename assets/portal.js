(() => {
  const data = window.WayFareData || { routes: [], matrix: null, csrf: '' };
  const role = document.body.dataset.role;
  const form = document.querySelector(role === 'passenger' ? '#fare-calculator' : '#driver-fare-calculator');
  if (!form) return;
  const matrixUrl = form.dataset.matrixUrl;
  const passenger = role === 'passenger';
  const routeSelect = document.querySelector(passenger ? '#route-select' : '#driver-route');
  const originSelect = document.querySelector(passenger ? '#origin-select' : '#driver-origin');
  const destinationSelect = document.querySelector(passenger ? '#destination-select' : '#driver-destination');
  const typeSelect = document.querySelector(passenger ? '#passenger-type' : '#driver-passenger-type');
  const saveButton = document.querySelector(passenger ? '#save-fare' : '#log-driver-trip');
  const requestButton = passenger ? document.querySelector('#request-ride') : null;
  let current = null;
  let toastTimer;

  const money = (number) => `\u20B1${Number(number).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
  const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char]));
  const toast = (message, error = false) => {
    const node = document.querySelector('#portal-toast');
    node.textContent = message;
    node.classList.toggle('toast-error', error);
    node.classList.add('visible');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => node.classList.remove('visible'), 2800);
  };
  const routeById = (id) => data.routes.find((route) => String(route.id) === String(id));
  const selectedRoute = () => routeById(routeSelect.value);
  const selectedPoint = (select, route) => route?.points.find((point) => String(point.id) === String(select.value));
  const fareQuote = (distance, type) => {
    const base = Number(data.matrix?.base_fare || 0);
    const rate = Number(data.matrix?.succeeding_rate || 0);
    const baseKm = Number(data.matrix?.base_distance_km || 0);
    const units = Math.ceil(Math.max(0, distance - baseKm) - 0.000001);
    const succeeding = Math.round(units * rate * 100) / 100;
    const discountRate = type === 'regular' ? 0 : Number(data.matrix?.discount_rate || 0);
    const discountedBase = Number(data.matrix?.discounted_base_fare ?? (base * (1 - discountRate / 100)));
    const discount = type === 'regular' ? 0 : Math.max(0, Math.round((base - discountedBase) * 100) / 100);
    return { units, succeeding, discount, discountRate, fare: Math.max(0, Math.round((base + succeeding - discount) * 100) / 100) };
  };

  function renderRouteOptions() {
    routeSelect.innerHTML = '<option value="">Choose an active validated route</option>' + data.routes.map((route) => `<option value="${route.id}">${escapeHtml(route.name)} (${escapeHtml(route.origin)} to ${escapeHtml(route.destination)})</option>`).join('');
    routeSelect.disabled = !data.routes.length;
  }

  function renderPointOptions() {
    const route = selectedRoute();
    const oldOrigin = originSelect.value;
    const oldDestination = destinationSelect.value;
    const points = route?.points || [];
    const selectablePoints = points.filter((point) => point.selectable !== false && point.km !== null);
    const html = '<option value="">Choose a point</option>' + selectablePoints.map((point) => `<option value="${point.id}">${escapeHtml(point.name)} - ${Number(point.km).toFixed(2)} km</option>`).join('');
    originSelect.innerHTML = html;
    destinationSelect.innerHTML = html;
    originSelect.disabled = selectablePoints.length < 2;
    destinationSelect.disabled = selectablePoints.length < 2;
    if (selectablePoints.some((point) => String(point.id) === oldOrigin)) originSelect.value = oldOrigin;
    if (selectablePoints.some((point) => String(point.id) === oldDestination)) destinationSelect.value = oldDestination;
    calculate();
  }

  let tripMap = null;
  let routeLine = null;
  let routeMarkers = null;
  let ownLocationMarker = null;
  let driverLocationMarker = null;
  let driverMap = null;
  let driverMarker = null;
  let driverWatchId = null;
  let driverRefreshInterval = null;
  let driverLocationDenied = false;
  let driverLocationActive = false;
  // Approximate Panabo barangay/landmark centers for the visual preview; the fare uses the database route distance.
  const stopCoordinates = new Map([
    ['gredu', [7.308055, 125.674119]],
    ['cagangohan', [7.2846503, 125.6814703]],
    ['panabo public market', [7.30624, 125.68382]],
    ['new pandan', [7.3097, 125.688]],
    ['davao del norte state college (dnsc)', [7.3135539, 125.6711263]],
    ['san francisco', [7.3068, 125.6803]],
    ['san vicente', [7.3088, 125.7003]],
  ]);
  const normalizeStop = (value) => String(value || '').trim().toLocaleLowerCase('en');

  function initTripMap() {
    const status = document.querySelector('#map-status');
    if (!passenger || !document.querySelector('#booking-map')) return;
    if (!window.L) {
      if (status) status.textContent = 'Map library could not load. Check your internet connection.';
      return;
    }
    tripMap = window.L.map('booking-map', { scrollWheelZoom: false, zoomControl: true }).setView([7.3014, 125.6809], 14);
    tripMap.setMaxBounds([[7.15, 125.50], [7.45, 125.85]]);
    tripMap.setMinZoom(11);
    window.L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
    }).addTo(tripMap);
    routeMarkers = window.L.layerGroup().addTo(tripMap);
    window.setTimeout(() => tripMap?.invalidateSize(), 100);
  }

  function initDriverMap() {
    if (passenger || !document.querySelector('#driver-live-map') || !window.L) return;
    driverMap = window.L.map('driver-live-map', { scrollWheelZoom: true, zoomControl: true }).setView([7.3081, 125.6842], 14);
    driverMap.setMaxBounds([[7.15, 125.50], [7.45, 125.85]]);
    driverMap.setMinZoom(11);
    window.L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(driverMap);
    window.L.control.scale({ imperial: false }).addTo(driverMap);
    window.setTimeout(() => driverMap?.invalidateSize(), 150);
  }

  function publishDriverLocation(position) {
    if (!driverLocationActive) return;
    const latitude = position.coords.latitude;
    const longitude = position.coords.longitude;
    const accuracy = Number(position.coords.accuracy);
    const label = document.querySelector('#driver-location-status');
    if (!Number.isFinite(accuracy) || accuracy <= 0 || accuracy > 100 || Date.now() - position.timestamp > 15000) {
      if (label) label.textContent = 'Waiting for a fresh, usable phone location before sharing.';
      return;
    }
    if (latitude < 7.15 || latitude > 7.45 || longitude < 125.50 || longitude > 125.85) {
      if (label) label.textContent = 'Location is outside the Panabo service area; sharing paused.';
      return;
    }
    const point = [latitude, longitude];
    if (driverMap && window.L) {
      if (!driverMarker) driverMarker = window.L.circleMarker(point, { radius: 9, color: '#ffffff', weight: 3, fillColor: '#467235', fillOpacity: 1 }).addTo(driverMap);
      else driverMarker.setLatLng(point);
      driverMarker.bindTooltip('Your live location');
      driverMap.panTo(point, { animate: true, duration: .5 });
    }
    if (label) label.textContent = `Sharing location for this active trip (about ${Math.round(accuracy)} m accuracy).`;
    const payload = new URLSearchParams({ action: 'location', latitude: String(latitude), longitude: String(longitude), _token: document.body.dataset.csrf || data.csrf });
    fetch(document.body.dataset.apiUrl || rideUrl, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'X-CSRF-Token': data.csrf }, body: payload.toString(), credentials: 'same-origin' })
      .then((response) => { if (!response.ok && label) label.textContent = 'Location sharing is unavailable. Checking again shortly.'; })
      .catch(() => { if (label) label.textContent = 'Location sharing is unavailable. Checking again shortly.'; });
  }

  function startDriverLocation() {
    if (passenger || driverWatchId !== null || driverLocationDenied) return;
    if (navigator.geolocation) {
      driverLocationActive = true;
      const onError = (error) => {
        const label = document.querySelector('#driver-location-status');
        if (label) label.textContent = error.code === 1 ? 'Allow location access, then reload to share your real position.' : 'Waiting for a fresh phone GPS fix.';
        if (error.code === 1) {
          driverLocationActive = false;
          driverLocationDenied = true;
          if (driverWatchId !== null) navigator.geolocation.clearWatch(driverWatchId);
          driverWatchId = null;
          if (driverRefreshInterval !== null) window.clearInterval(driverRefreshInterval);
          driverRefreshInterval = null;
        }
      };
      driverWatchId = navigator.geolocation.watchPosition(publishDriverLocation, onError, { enableHighAccuracy: true, maximumAge: 0, timeout: 15000 });
      driverRefreshInterval = window.setInterval(() => {
        navigator.geolocation.getCurrentPosition(publishDriverLocation, onError, { enableHighAccuracy: true, maximumAge: 5000, timeout: 10000 });
      }, 15000);
    } else {
      const label = document.querySelector('#driver-location-status');
      if (label) label.textContent = 'This browser cannot share phone location.';
    }
  }

  function stopDriverLocation() {
    driverLocationActive = false;
    driverLocationDenied = false;
    if (driverWatchId !== null && navigator.geolocation) navigator.geolocation.clearWatch(driverWatchId);
    if (driverRefreshInterval !== null) window.clearInterval(driverRefreshInterval);
    driverWatchId = null;
    driverRefreshInterval = null;
    const label = document.querySelector('#driver-location-status');
    if (label) label.textContent = 'Location sharing is paused outside an active assigned trip.';
  }

  function updateTripMap(route, origin, destination) {
    if (!passenger || !tripMap || !window.L) return;
    const status = document.querySelector('#map-status');
    const previewKey = route && origin && destination ? `${route.id}:${origin.id}:${destination.id}` : '';
    if (previewKey && tripMap._wayfareRouteRequestId === previewKey && routeLine) return;
    tripMap._wayfareRouteRequestId = previewKey;
    routeMarkers.clearLayers();
    if (routeLine) { tripMap.removeLayer(routeLine); routeLine = null; }
    if (!route || !origin || !destination) {
      if (status) status.textContent = 'Choose your pick-up and drop-off to preview the route.';
      tripMap.setView([7.3014, 125.6809], 14);
      return;
    }
    const start = route.points.findIndex((point) => String(point.id) === String(origin.id));
    const end = route.points.findIndex((point) => String(point.id) === String(destination.id));
    const points = start >= 0 && end > start ? route.points.slice(start, end + 1) : [origin, destination];
    const mapped = points.map((point) => ({ point, coords: stopCoordinates.get(normalizeStop(point.name)) })).filter((item) => item.coords);
    if (mapped.length >= 2) {
      const latlngs = mapped.map((item) => item.coords);
      routeLine = window.L.polyline(latlngs, { color: '#467235', weight: 5, opacity: 0.86, lineCap: 'round', lineJoin: 'round' }).addTo(tripMap);
      const routeRequestId = previewKey;
      tripMap._wayfareRouteRequestId = routeRequestId;
      const coordinates = latlngs.map(([lat, lng]) => `${lng},${lat}`).join(';');
      fetch(`https://router.project-osrm.org/route/v1/driving/${coordinates}?overview=full&geometries=geojson&steps=false`)
        .then((response) => response.ok ? response.json() : null)
        .then((result) => {
          const geometry = result?.routes?.[0]?.geometry?.coordinates;
          if (!geometry?.length || tripMap?._wayfareRouteRequestId !== routeRequestId) return;
          const roadPath = geometry.map(([lng, lat]) => [lat, lng]);
          routeLine?.setLatLngs(roadPath);
          tripMap.fitBounds(routeLine.getBounds(), { padding: [36, 36], maxZoom: 16 });
          const roadKm = result.routes[0].distance / 1000;
          const minutes = Math.max(1, Math.round(result.routes[0].duration / 60));
          if (status) status.textContent = `Road preview: ${roadKm.toFixed(1)} km, about ${minutes} min. Fare uses WayFare's active tariff.`;
        }).catch(() => {});
      mapped.forEach((item, index) => {
        const startOrEnd = index === 0 || index === mapped.length - 1;
        const marker = window.L.circleMarker(item.coords, { radius: startOrEnd ? 9 : 6, color: '#283f24', weight: 2, fillColor: index === 0 ? '#467235' : (startOrEnd ? '#ffbf00' : '#ffffff'), fillOpacity: 1 });
        marker.bindTooltip(`${index === 0 ? 'Pick-up' : (startOrEnd ? 'Drop-off' : 'Passing point')}: ${item.point.name}`, { direction: 'top' }).addTo(routeMarkers);
      });
      tripMap.fitBounds(routeLine.getBounds(), { padding: [36, 36], maxZoom: 15 });
      if (status) status.textContent = `${origin.name} to ${destination.name} - ${mapped.length} mapped route stops`;
    } else {
      if (status) status.textContent = 'Map locations are not configured for these route stops yet.';
      tripMap.setView([7.3014, 125.6809], 14);
    }
  }

  function initRouteSearch() {
    const searchForm = document.querySelector('#route-search-form');
    const originInput = document.querySelector('#search-origin');
    const destinationInput = document.querySelector('#search-destination');
    const results = document.querySelector('#route-search-results');
    const stopList = document.querySelector('#panabo-booking-stops');
    const matchCount = document.querySelector('#matching-route-count');
    if (!passenger || !searchForm || !originInput || !destinationInput || !results) return;
    initTripMap();
    const stops = new Map();
    data.routes.forEach((route) => route.points.forEach((point) => {
      if (point.selectable !== false && point.km !== null && Number.isFinite(Number(point.km))) stops.set(point.name, point.name);
    }));
    (data.barangays || []).forEach((name) => stops.set(name, name));
    const options = [...stops.keys()].sort((a, b) => a.localeCompare(b, 'en'));
    if (stopList) stopList.innerHTML = options.map((name) => `<option value="${escapeHtml(name)}"></option>`).join('');
    tripMap?.on('click', (event) => {
      const nearest = options.map((name) => ({ name, coords: stopCoordinates.get(normalizeStop(name)) })).filter((item) => item.coords)
        .map((item) => ({ ...item, distance: tripMap.distance(event.latlng, item.coords) })).sort((a, b) => a.distance - b.distance)[0];
      if (!nearest || nearest.distance > 1200) return;
      destinationInput.value = nearest.name;
      if (originInput.value) findRoutes();
      toast(`Drop-off selected: ${nearest.name}`);
    });
    document.querySelector('#locate-passenger')?.addEventListener('click', () => {
      if (!navigator.geolocation) { toast('Location is not available in this browser.', true); return; }
      navigator.geolocation.getCurrentPosition((position) => {
        const coords = [position.coords.latitude, position.coords.longitude];
        if (coords[0] < 7.15 || coords[0] > 7.45 || coords[1] < 125.50 || coords[1] > 125.85) {
          toast('Current location is outside the Panabo service area.', true);
          return;
        }
        if (!ownLocationMarker) ownLocationMarker = window.L.circleMarker(coords, { radius: 8, color: '#fff', weight: 3, fillColor: '#2464a4', fillOpacity: 1 }).addTo(tripMap);
        else ownLocationMarker.setLatLng(coords);
        ownLocationMarker.bindTooltip('Your current location');
        tripMap.setView(coords, 16);
      }, () => toast('Allow location access to use your current position.', true), { enableHighAccuracy: true, timeout: 10000, maximumAge: 30000 });
    });
    let matches = [];
    const selectMatch = (match) => {
      routeSelect.innerHTML = matches.map((item) => `<option value="${Number(item.route.id)}">${escapeHtml(item.route.name)}</option>`).join('');
      routeSelect.value = String(match.route.id);
      renderPointOptions();
      originSelect.value = String(match.origin.id);
      destinationSelect.value = String(match.destination.id);
      calculate();
      results.querySelectorAll('.route-use-button').forEach((button) => {
        const active = button.dataset.routeId === String(match.route.id) && button.dataset.originId === String(match.origin.id) && button.dataset.destinationId === String(match.destination.id);
        button.textContent = active ? 'Selected route' : 'Choose route';
        button.classList.toggle('is-selected', active);
      });
    };

    const findRoutes = () => {
      const originName = originInput.value;
      const destinationName = destinationInput.value;
      if (!originName || !destinationName) return;
      if (!data.matrix) {
        results.innerHTML = '<p class="search-empty">The fare matrix is not available yet. Please try again after an administrator activates it.</p>';
        return;
      }
      matches = [];
      data.routes.forEach((route) => {
        const origins = route.points.map((point, index) => ({ point, index })).filter(({ point }) => normalizeStop(point.name) === normalizeStop(originName) && point.selectable !== false && point.km !== null);
        const destinations = route.points.map((point, index) => ({ point, index })).filter(({ point }) => normalizeStop(point.name) === normalizeStop(destinationName) && point.selectable !== false && point.km !== null);
        origins.forEach(({ point: origin, index: from }) => destinations.forEach(({ point: destination, index: to }) => {
          if (to <= from) return;
          const distance = Math.round((Number(destination.km) - Number(origin.km)) * 100) / 100;
          if (distance > 0) matches.push({ route, origin, destination, from, to, distance, points: route.points.slice(from, to + 1) });
        }));
      });
      if (!matches.length) {
        results.innerHTML = '<p class="search-empty">No active validated route connects these stops in that direction. Try another pair.</p>';
        if (matchCount) matchCount.textContent = 'No route found';
        routeSelect.innerHTML = '<option value="">Choose route</option>';
        originSelect.innerHTML = '<option value="">Choose pickup</option>';
        destinationSelect.innerHTML = '<option value="">Choose drop-off</option>';
        calculate();
        return;
      }
      const type = typeSelect.value;
      results.innerHTML = matches.map((match) => {
        const quote = fareQuote(match.distance, type);
        const passing = match.points.map((point) => `${escapeHtml(point.name)} <small>${point.km === null ? 'distance not supplied' : `${Number(point.km).toFixed(2)} km`}</small>`).join('<span class="search-route-arrow" aria-hidden="true">&#8594;</span>');
        return `<article class="route-match"><div class="route-match-heading"><div><strong>${escapeHtml(match.route.name)}</strong><span>${escapeHtml(match.route.code || '')} - ${match.distance.toFixed(2)} km</span></div><strong class="route-match-fare">${money(quote.fare)}</strong></div><div class="route-match-points">${passing}</div><div class="route-match-footer"><span>${type === 'regular' ? 'Regular fare' : `${escapeHtml(type)} discounted fare`}</span><button class="text-button route-use-button" type="button" data-route-id="${Number(match.route.id)}" data-origin-id="${Number(match.origin.id)}" data-destination-id="${Number(match.destination.id)}">Choose route</button></div></article>`;
      }).join('');
      if (matchCount) matchCount.textContent = `${matches.length} route${matches.length === 1 ? '' : 's'} found`;
      selectMatch(matches[0]);
    };

    searchForm.addEventListener('submit', (event) => { event.preventDefault(); findRoutes(); });
    [originInput, destinationInput].forEach((input) => {
      input.addEventListener('input', () => {
        const selected = input === originInput ? selectedPoint(originSelect, selectedRoute()) : selectedPoint(destinationSelect, selectedRoute());
        if (!selected || normalizeStop(input.value) !== normalizeStop(selected.name)) {
          current = null;
          if (saveButton) saveButton.disabled = true;
          if (requestButton) requestButton.disabled = true;
          const fare = document.querySelector('#result-fare');
          if (fare) fare.textContent = '\u20B1\u2014';
          updateTripMap(null, null, null);
        }
      });
      input.addEventListener('change', () => {
        if (options.some((name) => normalizeStop(name) === normalizeStop(input.value)) && originInput.value && destinationInput.value) findRoutes();
      });
    });
    typeSelect.addEventListener('change', () => { calculate(); if (originInput.value && destinationInput.value) findRoutes(); });

    results.addEventListener('click', (event) => {
      const button = event.target.closest('.route-use-button');
      if (!button) return;
      const match = matches.find((item) => String(item.route.id) === button.dataset.routeId && String(item.origin.id) === button.dataset.originId && String(item.destination.id) === button.dataset.destinationId);
      if (match) selectMatch(match);
    });
  }

  function calculate() {
    const route = selectedRoute();
    const origin = selectedPoint(originSelect, route);
    const destination = selectedPoint(destinationSelect, route);
    if (passenger) updateTripMap(route, origin, destination);
    current = null;
    if (saveButton) saveButton.disabled = true;
    if (requestButton) requestButton.disabled = true;
    const orderedOrigin = route?.points.findIndex((point) => point.id === origin?.id) ?? -1;
    const orderedDestination = route?.points.findIndex((point) => point.id === destination?.id) ?? -1;
    if (!route || !origin || !destination || orderedOrigin < 0 || orderedDestination <= orderedOrigin) {
      if (passenger) {
        const fare = document.querySelector('#result-fare');
        if (fare) fare.textContent = '\u20B1\u2014';
        const breakdown = document.querySelector('#fare-breakdown');
        if (breakdown) breakdown.textContent = orderedDestination >= 0 && orderedDestination <= orderedOrigin ? 'Choose a destination after your origin.' : 'Choose an origin and destination to calculate.';
        const timeline = document.querySelector('#passing-timeline');
        if (timeline) timeline.innerHTML = '<li class="timeline-placeholder">Your selected route points will appear here.</li>';
        const distance = document.querySelector('#result-distance');
        if (distance) distance.textContent = 'Select route stops';
      } else {
        if (document.querySelector('#driver-result-route')) document.querySelector('#driver-result-route').textContent = 'Choose a route and stops';
        if (document.querySelector('#driver-result-fare')) document.querySelector('#driver-result-fare').textContent = '\u20B1\u2014';
        const breakdown = document.querySelector('#driver-result-breakdown');
        if (breakdown) breakdown.textContent = 'Choose a route and stops to see the official fare.';
      }
      return;
    }
    if (!data.matrix) return;
    const distance = Math.round((Number(destination.km) - Number(origin.km)) * 100) / 100;
    const rate = Number(data.matrix.succeeding_rate);
    const baseDistance = Number(data.matrix.base_distance_km);
    const baseFare = Number(data.matrix.base_fare);
    const units = Math.ceil(Math.max(0, distance - baseDistance) - 0.000001);
    const succeeding = Math.round(units * rate * 100) / 100;
    const regularFare = Math.round((baseFare + succeeding) * 100) / 100;
    const type = typeSelect.value;
    const discountRate = type === 'regular' ? 0 : Number(data.matrix.discount_rate || 0);
    const discountedBase = Number(data.matrix.discounted_base_fare ?? (baseFare * (1 - discountRate / 100)));
    const discount = type === 'regular' ? 0 : Math.max(0, Math.round((baseFare - discountedBase) * 100) / 100);
    const fare = Math.max(0, Math.round((regularFare - discount) * 100) / 100);
    current = { route, origin, destination, distance, regularFare, succeeding, discountRate, discount, fare, type };
    const formula = `${money(baseFare)} base + ${units} succeeding km x ${money(rate)}${discountRate ? ` - ${discountRate}% (${money(discount)})` : ''} = ${money(fare)}`;
    if (passenger) {
      document.querySelector('#result-fare').textContent = money(fare);
      document.querySelector('#result-distance').textContent = `${distance.toFixed(2)} km`;
      document.querySelector('#fare-breakdown').textContent = formula;
      document.querySelector('#timeline-distance').textContent = `${distance.toFixed(2)} km`;
      const start = orderedOrigin;
      const end = orderedDestination;
      document.querySelector('#passing-timeline').innerHTML = route.points.slice(start, end + 1).map((point, index, points) => `<li class="${index === 0 || index === points.length - 1 ? 'is-selected-end' : ''}">${escapeHtml(point.name)} <small>${point.km === null ? 'Passing point \u00b7 km not supplied' : `${Number(point.km).toFixed(2)} km`}</small></li>`).join('');
    } else {
      document.querySelector('#driver-result-route').textContent = `${origin.name} \u2192 ${destination.name} - ${route.name}`;
      document.querySelector('#driver-result-fare').textContent = money(fare);
      const breakdown = document.querySelector('#driver-result-breakdown');
      if (breakdown) breakdown.textContent = `${money(baseFare)} base (first ${Number(data.matrix.base_distance_km).toFixed(2)} km) + ${units} succeeding km x ${money(rate)}${discountRate ? ` - ${discountRate}% discount (${money(discount)})` : ''} = ${money(fare)}`;
    }
    saveButton.disabled = false;
    if (requestButton) requestButton.disabled = false;
  }

  function appendPassengerRecord(record) {
    const tbody = document.querySelector('#fare-history-rows');
    if (!tbody) return;
    const row = document.createElement('tr');
    const created = new Date(record.created_at.replace(' ', 'T'));
    const when = new Intl.DateTimeFormat('en-PH', { month: 'short', day: 'numeric', year: 'numeric', hour: 'numeric', minute: '2-digit' }).format(created);
    row.innerHTML = `<td>${escapeHtml(when)}</td><td>${escapeHtml(record.body_number || '-')}</td><td>${record.fare_type === 'regular' ? 'Regular' : '20% Discount'}</td><td>${escapeHtml(record.origin_name)} \u2192 ${escapeHtml(record.destination_name)}</td><td>${Number(record.distance_km).toFixed(2)} km</td><td class="fare-cell">${money(record.fare_amount)}</td><td>${Number.isSafeInteger(Number(record.id)) && Number(record.id) > 0 ? `<button type="button" class="trail-view-button" data-trip-trail="${Number(record.id)}">View trail</button>` : '—'}</td>`;
    const empty = tbody.querySelector('.empty-row');
    if (empty) tbody.replaceChildren(row); else tbody.prepend(row);
  }

  function appendDriverRecord(record) {
    const tbody = document.querySelector('#driver-trip-rows');
    if (!tbody) return;
    const row = document.createElement('tr');
    const created = new Date(record.created_at.replace(' ', 'T'));
    row.innerHTML = `<td>${escapeHtml(new Intl.DateTimeFormat('en-PH', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }).format(created))}</td><td>${escapeHtml(record.route_name)}</td><td>${escapeHtml(record.origin_name)} \u2192 ${escapeHtml(record.destination_name)}</td><td>${Number(record.distance_km).toFixed(2)} km</td><td>${escapeHtml(record.passenger_type)}</td><td class="fare-cell">${money(record.fare_amount)}</td><td>${Number.isSafeInteger(Number(record.id)) && Number(record.id) > 0 ? `<button type="button" class="trail-view-button" data-trip-trail="${Number(record.id)}">View trail</button>` : '—'}</td>`;
    const empty = tbody.querySelector('.empty-row');
    if (empty) tbody.replaceChildren(row); else tbody.prepend(row);
    const total = document.querySelector('.trip-log-total strong');
    if (total) total.textContent = money((Number(total.textContent.replace(/[^0-9.]/g, '')) || 0) + Number(record.fare_amount));
    const count = document.querySelector('.trip-log-total span');
    if (count) count.textContent = count.textContent.replace(/\d+ logged trips/, (match) => `${parseInt(match, 10) + 1} logged trips`);
  }

  function updatePortalSummary(summary, ownerRole) {
    if (!summary) return;
    for (const period of ['day', 'week', 'month']) {
      const row = summary[period];
      if (!row) continue;
      const total = document.querySelector(`[data-summary-total="${period}"]`);
      const trips = document.querySelector(`[data-summary-trips="${period}"]`);
      const distance = document.querySelector(`[data-summary-distance="${period}"]`);
      if (ownerRole === 'passenger' && total) total.textContent = Number(row.total).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      if (ownerRole === 'passenger' && trips) trips.textContent = row.trips;
      if (ownerRole === 'passenger' && distance) distance.textContent = Number(row.distance_km).toFixed(2);
      if (ownerRole === 'driver') {
        const fareNode = document.querySelector(`[data-driver-fare="${period}"]`);
        const tripsNode = document.querySelector(`[data-driver-trips="${period}"]`);
        const distanceNode = document.querySelector(`[data-driver-distance="${period}"]`);
        if (fareNode) fareNode.textContent = money(row.total);
        if (tripsNode) tripsNode.textContent = row.trips;
        if (distanceNode) distanceNode.textContent = `${Number(row.distance_km).toFixed(2)} km`;
      }
    }
  }

  async function saveLog() {
    if (!current) return;
    saveButton.disabled = true;
    const payload = new URLSearchParams({
      route_id: String(current.route.id), origin_point_id: String(current.origin.id),
      destination_point_id: String(current.destination.id), passenger_type: current.type,
    });
    try {
      const response = await fetch(form.dataset.saveUrl, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'X-CSRF-Token': form.dataset.csrf }, body: payload.toString(), credentials: 'same-origin' });
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.message || 'The fare log could not be saved.');
      if (passenger) {
        appendPassengerRecord(result.record);
        for (const period of ['day', 'week', 'month']) {
          const amount = document.querySelector(`[data-summary-total="${period}"]`);
          const trips = document.querySelector(`[data-summary-trips="${period}"]`);
          if (amount) amount.textContent = Number(result.summary[period].total).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
          if (trips) trips.textContent = result.summary[period].trips;
        }
      } else appendDriverRecord(result.record);
      toast('Fare trip saved to your personal log.');
    } catch (error) {
      toast(error.message || 'The fare log could not be saved.', true);
    } finally {
      saveButton.disabled = false;
    }
  }

  const statusLabels = { pending: 'Waiting for a driver', accepted: 'Driver accepted', arrived: 'Driver at pickup', in_progress: 'Trip in progress', in_transit: 'Passenger onboard - tracking', awaiting_payment: 'Waiting for cash confirmation', completed: 'Trip completed and logged', declined: 'Declined by driver', cancelled: 'Cancelled' };
  const formatWhen = (value) => new Intl.DateTimeFormat('en-PH', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }).format(new Date(String(value).replace(' ', 'T')));
  const rideUrl = form.dataset.rideUrl;
  const bookUrl = form.dataset.bookUrl || rideUrl;
  const completedRideIds = new Set((data.initialPassengerRequests || []).filter((request) => request.status === 'completed').map((request) => String(request.id)));
  const completedDriverRideIds = new Set((data.initialRideQueues?.mine || []).filter((request) => request.status === 'completed').map((request) => String(request.id)));

  function renderPassengerRequests(requests, summary = null) {
    const list = document.querySelector('#passenger-ride-list');
    if (!list) return;
    const activeBooking = requests.find((request) => ['accepted', 'arrived', 'in_progress', 'in_transit'].includes(request.status));
    if (window.WayFareTrip) {
      window.WayFareTrip.currentBookingId = activeBooking ? Number(activeBooking.id) : null;
      window.WayFareTrip.currentBookingStatus = activeBooking?.status || null;
      window.WayFareTrip.activeBookingId = activeBooking?.status === 'in_transit' ? Number(activeBooking.id) : null;
    }
    document.dispatchEvent(new CustomEvent('wayfare:passenger-booking', { detail: { activeBookingId: activeBooking?.status === 'in_transit' ? Number(activeBooking.id) : null, status: activeBooking?.status || null } }));
    updatePortalSummary(summary, 'passenger');
    const awaitingPayment = requests.find((request) => request.status === 'awaiting_payment');
    if (awaitingPayment) window.WayFareTrip?.showAwaitingPayment?.(awaitingPayment);
    if (!requests.length) { list.innerHTML = '<p class="empty-row">No ride requests yet. Choose your trip above.</p>'; return; }
    const newlyCompleted = requests.find((request) => request.status === 'completed' && !completedRideIds.has(String(request.id)));
    if (newlyCompleted) {
      completedRideIds.add(String(newlyCompleted.id));
      appendPassengerRecord({ id: newlyCompleted.id, created_at: newlyCompleted.payment_confirmed_at || newlyCompleted.ended_at || newlyCompleted.created_at, body_number: newlyCompleted.trip_body_number || newlyCompleted.body_number, fare_type: newlyCompleted.fare_type, origin_name: newlyCompleted.origin_name, destination_name: newlyCompleted.destination_name, distance_km: newlyCompleted.total_km || newlyCompleted.distance_km, fare_amount: newlyCompleted.total_fare || newlyCompleted.fare_amount });
      toast('Trip completed and added to your fare history.');
      const waitingTitle = document.querySelector('#trip-summary-heading');
      if (waitingTitle && Number(window.WayFareTrip?.awaitingPaymentId) === Number(newlyCompleted.id)) {
        waitingTitle.textContent = 'TRIP COMPLETED & LOGGED';
        document.querySelector('#trip-new')?.removeAttribute('hidden');
        document.querySelector('#trip-map-status').textContent = 'Your driver confirmed the cash fare. The trip is now in your history.';
      }
    }
    list.innerHTML = requests.map((request) => {
      const assigned = ['accepted','arrived','in_progress','awaiting_payment','completed'].includes(request.status)
        ? `<div class="ride-driver-detail"><strong>${escapeHtml(request.driver_name || 'Assigned driver')}</strong><span>Body #${escapeHtml(request.body_number || 'n/a')} - ${escapeHtml(request.toda_affiliation || 'TODA')}</span></div>` : '';
      const cancel = request.status === 'pending' ? `<button class="text-button text-danger ride-action" data-ride-action="cancel" data-request-id="${Number(request.id)}">Cancel request</button>` : '';
      return `<article class="ride-request-item"><div class="ride-request-main"><div><strong>${escapeHtml(request.origin_name)} &rarr; ${escapeHtml(request.destination_name)}</strong><span>${escapeHtml(request.route_name)} - ${formatWhen(request.created_at)}</span></div><span class="ride-status status-${escapeHtml(request.status)}">${escapeHtml(statusLabels[request.status] || request.status)}</span></div><div class="ride-request-meta"><span>${Number(request.total_km || request.distance_km).toFixed(2)} km - ${escapeHtml(request.passenger_type)}</span><strong>${money(request.total_fare || request.fare_amount)}</strong></div>${assigned}${cancel ? `<div class="ride-request-actions">${cancel}</div>` : ''}</article>`;
    }).join('');
    const active = requests.find((request) => ['accepted','arrived','in_progress','in_transit'].includes(request.status));
    if (active) {
      const route = routeById(active.route_id);
      const origin = route?.points.find((point) => String(point.id) === String(active.origin_point_id));
      const destination = route?.points.find((point) => String(point.id) === String(active.destination_point_id));
      if (route && origin && destination) updateTripMap(route, origin, destination);
      if (active.driver_latitude && tripMap && window.L) {
        const latlng = [Number(active.driver_latitude), Number(active.driver_longitude)];
        if (!driverLocationMarker) driverLocationMarker = window.L.circleMarker(latlng, { radius: 8, color: '#fff', weight: 2, fillColor: '#283f24', fillOpacity: 1 }).addTo(tripMap);
        else driverLocationMarker.setLatLng(latlng);
        driverLocationMarker.bindTooltip(`Driver - Body #${active.body_number || 'n/a'}`);
      } else if (driverLocationMarker) {
        tripMap.removeLayer(driverLocationMarker);
        driverLocationMarker = null;
      }
    } else if (driverLocationMarker && tripMap) {
      tripMap.removeLayer(driverLocationMarker);
      driverLocationMarker = null;
    }
  }

  function renderDriverRequests(queues, summary = null) {
    const list = document.querySelector('#driver-ride-list');
    if (!list) return;
    updatePortalSummary(summary, 'driver');
    const available = queues.available || [];
    const mine = queues.mine || [];
    const newlyCompleted = mine.find((request) => request.status === 'completed' && !completedDriverRideIds.has(String(request.id)));
    if (newlyCompleted) {
      completedDriverRideIds.add(String(newlyCompleted.id));
      appendDriverRecord({ id: newlyCompleted.id, created_at: newlyCompleted.payment_confirmed_at || newlyCompleted.ended_at || newlyCompleted.created_at, route_name: newlyCompleted.route_name, origin_name: newlyCompleted.origin_name, destination_name: newlyCompleted.destination_name, distance_km: newlyCompleted.total_km || newlyCompleted.distance_km, passenger_type: newlyCompleted.passenger_type, fare_amount: newlyCompleted.total_fare || newlyCompleted.fare_amount });
      toast('Trip completed and added to your daily earnings log.');
    }
    const openCards = available.map((request) => `<article class="ride-request-item"><div class="ride-request-main"><div><strong>${escapeHtml(request.origin_name)} &rarr; ${escapeHtml(request.destination_name)}</strong><span>${escapeHtml(request.route_name)} - ${formatWhen(request.created_at)}</span></div><span class="ride-status status-pending">New request</span></div><div class="ride-request-meta"><span>${escapeHtml(request.passenger_name)} - ${escapeHtml(request.barangay || 'Panabo City')} - ${Number(request.distance_km).toFixed(2)} km</span><strong>${money(request.fare_amount)}</strong></div><div class="ride-request-actions"><button class="primary-button ride-action" data-ride-action="accept" data-request-id="${Number(request.id)}">Accept ride</button><button class="text-button text-danger ride-action" data-ride-action="decline" data-request-id="${Number(request.id)}">Decline</button></div></article>`).join('');
    const mineCards = mine.map((request) => {
      const next = { accepted: ['arrived', 'Arrived at pickup'], arrived: ['start', 'Start trip'] }[request.status];
      const actions = next ? `<div class="ride-request-actions"><button class="primary-button ride-action" data-ride-action="progress" data-step="${next[0]}" data-request-id="${Number(request.id)}">${next[1]}</button></div>` : '';
      const inProgress = request.status === 'in_progress' ? '<div class="ride-driver-detail"><strong>Passenger trip is active</strong><span>Waiting for the passenger to stop tracking at drop-off.</span></div>' : '';
      const finalDistance = request.total_km || request.distance_km;
      const finalFare = request.total_fare || request.fare_amount;
      return `<article class="ride-request-item"><div class="ride-request-main"><div><strong>${escapeHtml(request.origin_name)} &rarr; ${escapeHtml(request.destination_name)}</strong><span>${escapeHtml(request.route_name)} - ${formatWhen(request.created_at)}</span></div><span class="ride-status status-${escapeHtml(request.status)}">${escapeHtml(statusLabels[request.status] || request.status)}</span></div><div class="ride-request-meta"><span>${escapeHtml(request.passenger_name)} - ${Number(finalDistance).toFixed(2)} km</span><strong>${money(finalFare)}</strong></div><div class="ride-driver-detail"><strong>Official cash fare: ${money(finalFare)}</strong><span>${request.status === 'completed' ? 'Cash confirmed and trip logged' : 'Fare shown for cash collection'}</span></div>${inProgress}${actions}</article>`;
    }).join('');
    list.innerHTML = `${openCards ? `<h3 class="ride-list-label">Available requests</h3>${openCards}` : ''}${mineCards ? `<h3 class="ride-list-label">Your responses</h3>${mineCards}` : ''}${!openCards && !mineCards ? '<p class="empty-row">No ride requests right now. New requests appear here automatically.</p>' : ''}`;
    const active = mine.find((request) => ['accepted', 'arrived', 'in_progress', 'in_transit'].includes(request.status));
    const activelyDriving = mine.some((request) => ['in_progress', 'in_transit'].includes(request.status));
    if (activelyDriving && document.querySelector('#driver-availability')?.getAttribute('aria-pressed') === 'true') startDriverLocation();
    else stopDriverLocation();
    if (active && driverMap && window.L) {
      const route = routeById(active.route_id);
      const start = route?.points.find((point) => String(point.id) === String(active.origin_point_id));
      const end = route?.points.find((point) => String(point.id) === String(active.destination_point_id));
      const a = start && stopCoordinates.get(normalizeStop(start.name));
      const b = end && stopCoordinates.get(normalizeStop(end.name));
      if (a && b) {
        const routeRequestId = `${active.route_id}:${active.origin_point_id}:${active.destination_point_id}`;
        if (driverMap._wayfareRouteRequestId !== routeRequestId) {
          if (routeLine) routeLine.remove();
          routeLine = window.L.polyline([a, b], { color: '#467235', weight: 5 }).addTo(driverMap);
          driverMap.fitBounds(routeLine.getBounds(), { padding: [28, 28] });
          driverMap._wayfareRouteRequestId = routeRequestId;
          fetch(`https://router.project-osrm.org/route/v1/driving/${a[1]},${a[0]};${b[1]},${b[0]}?overview=full&geometries=geojson&steps=false`)
            .then((response) => response.ok ? response.json() : null)
            .then((result) => {
              const geometry = result?.routes?.[0]?.geometry?.coordinates;
              if (!geometry?.length || driverMap?._wayfareRouteRequestId !== routeRequestId) return;
              routeLine?.setLatLngs(geometry.map(([lng, lat]) => [lat, lng]));
            }).catch(() => {});
        }
      }
    }
  }

  function renderAvailableDrivers(drivers) {
    if (!passenger || !tripMap || !window.L) return;
    const layer = tripMap._wayfareNearbyMarkers || window.L.layerGroup().addTo(tripMap);
    tripMap._wayfareNearbyMarkers = layer;
    layer.clearLayers();
    drivers.forEach((driver) => {
      const lat = Number(driver.latitude), lng = Number(driver.longitude);
      if (!Number.isFinite(lat) || !Number.isFinite(lng)) return;
      window.L.circleMarker([lat, lng], { radius: 7, color: '#fff', weight: 2, fillColor: '#467235', fillOpacity: 1 })
        .bindTooltip(`Available tricycle - Body #${escapeHtml(driver.body_number)} - ${escapeHtml(driver.toda_affiliation)}`)
        .addTo(layer);
    });
  }

  async function loadRideRequests() {
    if (!rideUrl) return;
    try {
      const response = await fetch(rideUrl, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      const result = await response.json();
      if (!response.ok || !result.ok) return;
      if (passenger) { renderPassengerRequests(result.requests || [], result.summary || null); renderAvailableDrivers(result.available_drivers || []); } else renderDriverRequests(result.requests || {}, result.summary || null);
    } catch (_) { /* Keep the current list visible if the network briefly drops. */ }
  }

  const cashPanel = passenger ? null : document.querySelector('#driver-cash-notification');
  let cashSuccessTimer = null;
  let knownBoardedIds = null;
  async function pollActivePassengers() {
    if (passenger || !document.querySelector('#driver-active-passengers')) return;
    const availability = document.querySelector('#driver-availability');
    if (availability?.getAttribute('aria-pressed') !== 'true') return;
    try {
      const response = await fetch(document.body.dataset.activePassengersUrl, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      const result = await response.json();
      if (!response.ok || !result.ok) return;
      const passengers = result.passengers || [];
      if (passengers.length) startDriverLocation(); else stopDriverLocation();
      const ids = new Set(passengers.map((person) => String(person.ride_request_id)));
      if (knownBoardedIds !== null) {
        const arrivals = passengers.filter((person) => !knownBoardedIds.has(String(person.ride_request_id)));
        if (arrivals.length) toast(`${arrivals.length > 1 ? `${arrivals.length} new passengers` : 'New passenger'} boarded ${document.querySelector('.driver-id-badge strong')?.textContent || 'your tricycle'}.`);
      }
      knownBoardedIds = ids;
      const list = document.querySelector('#driver-active-passengers');
      list.innerHTML = passengers.length ? passengers.map((person, index) => `<article class="boarded-passenger-row"><div class="boarded-passenger-index">${index + 1}</div><div class="boarded-passenger-main"><strong>${escapeHtml(person.passenger_name)} - ${escapeHtml(person.fare_label)}</strong><em class="onboard-live-status">Passenger boarded - trip active</em><small>${escapeHtml(person.trip_reference || `TRP-${person.ride_request_id}`)} - ${escapeHtml(person.origin_name)} to ${escapeHtml(person.destination_name)}</small><div class="boarded-passenger-metrics"><span>${Number(person.total_km).toFixed(2)} km</span><strong>${money(person.total_fare)}</strong></div><button class="secondary-button onboard-end-button" type="button" data-end-passenger-trip="${Number(person.ride_request_id)}">Stop / End Ride</button></div></article>`).join('') : '<p class="empty-row">No passengers are currently boarded.</p>';
    } catch (_) { /* The driver board stays on its last successful update. */ }
  }
  async function confirmCashPayment(rideId, button) {
    if (!button) return;
    button.disabled = true;
    try {
      const response = await fetch(document.body.dataset.confirmPaymentUrl, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': data.csrf },
        body: JSON.stringify({ ride_request_id: Number(rideId) }),
      });
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.message || 'Cash confirmation could not be saved.');
      completedDriverRideIds.add(String(rideId));
      appendDriverRecord(result.record);
      updatePortalSummary(result.summary, 'driver');
      if (cashPanel) {
        cashPanel.innerHTML = '<div class="cash-notice-success"><strong>Trip Completed &amp; Logged</strong><span>Cash confirmation is recorded in both trip histories.</span></div>';
        cashPanel.hidden = false;
        clearTimeout(cashSuccessTimer);
        cashSuccessTimer = window.setTimeout(() => { if (cashPanel) cashPanel.hidden = true; }, 5000);
      }
      toast(result.message || 'Trip completed and logged.');
      loadRideRequests();
    } catch (error) {
      button.disabled = false;
      toast(error.message || 'Cash confirmation could not be saved.', true);
    }
  }

  async function endPassengerTrip(rideId, button) {
    button.disabled = true;
    try {
      const response = await fetch(document.body.dataset.endTripUrl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': data.csrf }, body: JSON.stringify({ ride_request_id: Number(rideId) }) });
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.message || 'Ride could not be ended.');
      toast('Trip ended. Collect the regulated cash fare and confirm it below.');
      await pollDriverNotifications(); await pollActivePassengers();
    } catch (error) { button.disabled = false; toast(error.message || 'Ride could not be ended.', true); }
  }

  async function pollDriverNotifications() {
    if (passenger || !cashPanel) return;
    const availability = document.querySelector('#driver-availability');
    const hasActiveTrip = (data.initialRideQueues?.mine || []).some((ride) => ['in_progress', 'in_transit', 'awaiting_payment'].includes(ride.status));
    if (availability?.getAttribute('aria-pressed') !== 'true' && !hasActiveTrip) return;
    try {
      const response = await fetch(document.body.dataset.driverNotificationsUrl, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      const result = await response.json();
      if (!response.ok || !result.ok) return;
      const notice = result.notifications?.[0];
      if (!notice) {
        if (cashPanel.querySelector('[data-cash-confirm]')) cashPanel.hidden = true;
        return;
      }
      clearTimeout(cashSuccessTimer);
      const discounted = notice.passenger_type !== 'regular';
      const discount = Number(notice.discount_amount || 0);
      cashPanel.innerHTML = `<div class="cash-notice-content"><div class="cash-notice-heading"><span class="cash-notice-dot"></span><div><strong>Trip ended - collect ${money(notice.total_fare)} cash</strong><span>${escapeHtml(notice.passenger_name)} - ${discounted ? '20% discounted' : 'regular'} fare</span></div></div><p>${escapeHtml(notice.origin_name)} to ${escapeHtml(notice.destination_name)} - ${Number(notice.total_km).toFixed(2)} km</p><div class="cash-notice-breakdown">Base fare ${money(notice.base_fare_applied)} + succeeding distance ${money(notice.succeeding_amount)}${discounted ? ` - discount ${money(discount)}` : ''}</div><strong class="cash-notice-total">${money(notice.total_fare)} <small>cash to collect</small></strong><button class="primary-button full-button" type="button" data-cash-confirm="${Number(notice.ride_request_id)}">Confirm cash payment received</button></div>`;
      cashPanel.hidden = false;
    } catch (_) { /* A brief connection issue should not interrupt an active ride. */ }
  }

  document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-cash-confirm]');
    if (button) confirmCashPayment(button.dataset.cashConfirm, button);
    const endButton = event.target.closest('[data-end-passenger-trip]');
    if (endButton) endPassengerTrip(endButton.dataset.endPassengerTrip, endButton);
  });
  document.querySelector('#driver-availability')?.addEventListener('click', () => {
    if (document.querySelector('#driver-availability')?.getAttribute('aria-pressed') !== 'true') knownBoardedIds = null;
    window.setTimeout(pollActivePassengers, 100);
  });

  async function refreshFareMatrix() {
    if (!matrixUrl) return;
    try {
      const response = await fetch(matrixUrl, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      const result = await response.json();
      if (!response.ok || !result.ok || !result.matrix) return;
      if (String(result.matrix.id) === String(data.matrix?.id)) return;
      data.matrix = result.matrix;
      const regularBase = Number(data.matrix.base_fare);
      const discountedBase = Number(data.matrix.discounted_base_fare ?? (regularBase * (1 - Number(data.matrix.discount_rate || 0) / 100)));
      typeSelect.querySelector('[value="student"]')?.replaceChildren(`Student - ${money(discountedBase)} base fare`);
      typeSelect.querySelector('[value="senior"]')?.replaceChildren(`Senior - ${money(discountedBase)} base fare`);
      typeSelect.querySelector('[value="pwd"]')?.replaceChildren(`PWD - ${money(discountedBase)} base fare`);
      document.querySelectorAll('.directory-item[data-route-id]').forEach((card) => {
        const route = routeById(card.dataset.routeId);
        if (!route) return;
        const units = Math.ceil(Math.max(0, Number(route.distance) - Number(data.matrix.base_distance_km)) - 0.000001);
        const regular = Number(data.matrix.base_fare) + units * Number(data.matrix.succeeding_rate);
        const discount = Math.max(0, Number(data.matrix.base_fare) - Number(data.matrix.discounted_base_fare ?? (Number(data.matrix.base_fare) * (1 - Number(data.matrix.discount_rate || 0) / 100))));
        const discounted = Math.max(0, Math.round((regular - discount) * 100) / 100);
        const label = card.querySelector('[data-route-fares]');
        if (label) label.textContent = `Regular ${money(regular)} - Student / senior / PWD ${money(discounted)}`;
      });
      if (!document.querySelector(passenger ? '#result-fare' : '#driver-result-fare')) {
        window.location.reload();
        return;
      }
      calculate();
      if (passenger && document.querySelector('#search-origin')?.value && document.querySelector('#search-destination')?.value) document.querySelector('#route-search-form')?.requestSubmit();
    } catch (_) { /* Keep the current fare display if the refresh request briefly fails. */ }
  }

  async function postRideAction(action, requestId = 0) {
    const payload = new URLSearchParams({ action, _token: form.dataset.csrf });
    if (action === 'create') {
      if (!current) return;
      payload.set('route_id', String(current.route.id));
      payload.set('origin_point_id', String(current.origin.id));
      payload.set('destination_point_id', String(current.destination.id));
      payload.set('passenger_type', current.type);
    } else {
      payload.set('request_id', String(requestId));
      if (action === 'respond') payload.set('decision', requestButton ? 'accept' : '');
      if (action === 'progress') payload.set('step', String(requestId));
    }
    if (action === 'availability') payload.set('is_online', requestId ? '1' : '0');
    const response = await fetch(action === 'create' ? bookUrl : rideUrl, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'X-CSRF-Token': form.dataset.csrf, Accept: 'application/json' }, body: payload.toString(), credentials: 'same-origin' });
    const result = await response.json();
    if (!response.ok || !result.ok) throw new Error(result.message || 'Ride request action failed.');
    if (passenger) renderPassengerRequests(result.requests || []); else renderDriverRequests(result.requests || {});
    return result;
  }

  async function toggleDriverAvailability() {
    const button = document.querySelector('#driver-availability');
    if (!button) return;
    const nextOnline = button.getAttribute('aria-pressed') !== 'true';
    button.disabled = true;
    try {
      await postRideAction('availability', nextOnline ? 1 : 0);
      button.setAttribute('aria-pressed', nextOnline ? 'true' : 'false');
      button.classList.toggle('is-online', nextOnline);
      button.querySelector('span').textContent = nextOnline ? 'Online' : 'Go online';
      if (nextOnline) loadRideRequests(); else stopDriverLocation();
      toast(nextOnline ? 'You are online and can receive Panabo ride requests.' : 'You are offline. New requests are paused.');
    } catch (error) { toast(error.message || 'Availability could not be changed.', true); }
    finally { button.disabled = false; }
  }

  async function createRideRequest() {
    if (!current || !requestButton) return;
    requestButton.disabled = true;
    try {
      const result = await postRideAction('create');
      toast(result.message || 'Ride request sent.');
    } catch (error) {
      toast(error.message || 'Ride request could not be sent.', true);
    } finally {
      requestButton.disabled = !current;
    }
  }

  document.querySelectorAll('.mobile-bottom-nav .nav-item').forEach((link) => link.addEventListener('click', () => {
    if (!passenger) return;
    const historyView = link.getAttribute('href')?.includes('passenger-ride-requests') || link.getAttribute('href')?.includes('fare-history');
    document.body.classList.toggle('view-history', Boolean(historyView));
    if (!historyView) window.setTimeout(() => tripMap?.invalidateSize(), 120);
  }));

  document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-ride-action]');
    if (!button) return;
    const action = button.dataset.rideAction;
    button.disabled = true;
    try {
      if (action === 'cancel') {
        const result = await postRideAction('cancel', button.dataset.requestId);
        toast(result.message);
      } else {
        const payload = new URLSearchParams({ action: action === 'progress' ? 'progress' : 'respond', decision: action, request_id: button.dataset.requestId, step: button.dataset.step || '', _token: form.dataset.csrf });
        const response = await fetch(rideUrl, { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8', 'X-CSRF-Token': form.dataset.csrf, Accept: 'application/json' }, body: payload.toString(), credentials: 'same-origin' });
        const result = await response.json();
        if (!response.ok || !result.ok) throw new Error(result.message || 'Response could not be saved.');
        renderDriverRequests(result.requests || {});
        toast(result.message);
      }
    } catch (error) {
      toast(error.message || 'Ride request action failed.', true);
      loadRideRequests();
    }
  });

  routeSelect.addEventListener('change', renderPointOptions);
  originSelect.addEventListener('change', calculate);
  destinationSelect.addEventListener('change', calculate);
  typeSelect.addEventListener('change', calculate);
  initRouteSearch();
  initDriverMap();
  document.querySelector('#driver-availability')?.addEventListener('click', toggleDriverAvailability);
  saveButton?.addEventListener('click', saveLog);
  requestButton?.addEventListener('click', createRideRequest);
  renderRouteOptions();
  renderPointOptions();
  if (document.querySelector('#driver-ride-list') || document.querySelector('#passenger-ride-list')) {
    loadRideRequests();
    window.setInterval(loadRideRequests, 3000);
  }
  if (!passenger) {
    pollDriverNotifications();
    window.setInterval(pollDriverNotifications, 2500);
    pollActivePassengers();
    window.setInterval(pollActivePassengers, 2000);
  }
  window.setInterval(refreshFareMatrix, 12000);
})();
