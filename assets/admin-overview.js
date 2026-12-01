(() => {
  const canvas = document.querySelector('#live-booking-chart');
  const status = document.querySelector('#chart-updated');
  const endpoint = window.WayFareOverview?.activityUrl;
  if (!canvas || !status || !endpoint) return;
  if (!window.Chart) {
    status.textContent = 'The booking chart could not load. Check your internet connection and refresh.';
    return;
  }

  const chart = new Chart(canvas, {
    type: 'line',
    data: {
      labels: [],
      datasets: [{
        label: 'Ride bookings and completed GPS trips',
        data: [],
        borderColor: 'rgb(70, 114, 53)',
        backgroundColor: 'rgba(255, 191, 0, 0.15)',
        pointBackgroundColor: 'rgb(255, 191, 0)',
        pointBorderColor: 'rgb(40, 63, 36)',
        pointRadius: 3,
        pointHoverRadius: 5,
        borderWidth: 2.5,
        tension: 0.28,
        fill: true,
      }],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      animation: false,
      interaction: { intersect: false, mode: 'index' },
      plugins: {
        legend: { display: false },
        tooltip: { callbacks: { label: (context) => ` ${context.parsed.y} trip or booking event${context.parsed.y === 1 ? '' : 's'}` } },
      },
      scales: {
        x: { grid: { display: false }, ticks: { maxTicksLimit: 10, color: '#7c857a' } },
        y: { beginAtZero: true, ticks: { precision: 0, stepSize: 1, color: '#7c857a' }, grid: { color: '#e7ebe4' } },
      },
    },
  });

  async function refresh() {
    try {
      const response = await fetch(endpoint, { cache: 'no-store', credentials: 'same-origin', headers: { Accept: 'application/json' } });
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error('Unable to retrieve current trip activity.');
      chart.data.labels = result.labels;
      chart.data.datasets[0].data = result.counts;
      chart.update('none');
      const updated = new Date(result.updated_at);
      status.textContent = `Today · trip and booking activity · updated ${new Intl.DateTimeFormat('en-PH', { hour: 'numeric', minute: '2-digit' }).format(updated)}`;
    } catch (_) {
      status.textContent = 'Live trip activity is temporarily unavailable.';
    }
  }

  refresh();
  window.setInterval(refresh, 30000);
})();
