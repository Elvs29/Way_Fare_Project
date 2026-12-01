(() => {
  const body = document.querySelector('#admin-booking-rows');
  if (!body) return;
  const endpoint = body.dataset.feedUrl;
  const count = document.querySelector('.booking-count');
  const updated = document.querySelector('#booking-feed-updated');
  const escape = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char]));
  const money = (value) => `\u20B1${Number(value).toFixed(2)}`;

  function render(bookings) {
    if (!bookings.length) {
      body.innerHTML = '<tr><td colspan="7" class="empty-row">No ride bookings yet. New passenger requests will appear here automatically.</td></tr>';
      return;
    }
    body.innerHTML = bookings.map((booking) => {
      const date = new Date(String(booking.created_at).replace(' ', 'T'));
      const when = new Intl.DateTimeFormat('en-PH', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }).format(date);
      const driver = booking.driver_name
        ? `<strong>${escape(booking.driver_name)}</strong><small>Body #${escape(booking.body_number || 'n/a')} · MTOP #${escape(booking.mtop_number || 'n/a')}</small>`
        : '<span class="muted-label">Unassigned</span>';
      const status = ['pending', 'accepted', 'declined', 'cancelled'].includes(booking.status) ? booking.status : 'pending';
      return `<tr><td>${escape(when)}</td><td><strong>${escape(booking.passenger_name)}</strong><small>${escape(booking.passenger_type)} · #${Number(booking.id)}</small></td><td>${driver}</td><td>${escape(booking.origin_name)} &rarr; ${escape(booking.destination_name)}<small>${escape(booking.route_code)} · ${Number(booking.distance_km).toFixed(2)} km</small></td><td>${escape(booking.passing_stops || 'Stops unavailable')}</td><td class="fare-cell">${money(booking.fare_amount)}</td><td><span class="ride-status status-${status}">${escape(status.charAt(0).toUpperCase() + status.slice(1))}</span></td></tr>`;
    }).join('');
  }

  async function refresh() {
    if (document.hidden) return;
    try {
      const response = await fetch(endpoint, { cache: 'no-store', credentials: 'same-origin', headers: { Accept: 'application/json' } });
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error('Booking feed is temporarily unavailable.');
      render(result.bookings || []);
      if (count) count.textContent = `${(result.bookings || []).length} shown`;
      if (updated) updated.textContent = `Updated ${new Intl.DateTimeFormat('en-PH', { hour: 'numeric', minute: '2-digit' }).format(new Date(result.updated_at))}`;
    } catch (_) {
      if (updated) updated.textContent = 'Live booking feed is temporarily unavailable.';
    }
  }

  window.setInterval(refresh, 20000);
})();
