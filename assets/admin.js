(() => {
  const createDetails = document.querySelector('#create-account-details');
  const role = document.querySelector('#new-user-role');
  const driverFields = document.querySelector('#new-driver-fields');
  const updateDriverFields = () => {
    const driver = role?.value === 'driver';
    if (driverFields) driverFields.hidden = !driver;
    driverFields?.querySelectorAll('input').forEach((input) => { input.required = driver; });
  };
  role?.addEventListener('change', updateDriverFields);
  updateDriverFields();

  document.querySelector('#new-account-button')?.addEventListener('click', () => {
    createDetails.open = true;
    createDetails.scrollIntoView({ behavior: 'smooth', block: 'center' });
  });

  const routeSearch = document.querySelector('#route-search');
  routeSearch?.addEventListener('input', () => {
    const query = routeSearch.value.trim().toLocaleLowerCase();
    document.querySelectorAll('.admin-route-row').forEach((row) => {
      row.hidden = query !== '' && !row.dataset.routeSearch.includes(query);
    });
  });

  const baseFare = document.querySelector('#matrix-base-fare');
  const baseDistance = document.querySelector('#matrix-base-distance');
  const succeedingRate = document.querySelector('#matrix-succeeding-rate');
  const discountRate = document.querySelector('#matrix-discount-rate');
  const regularPreview = document.querySelector('#regular-base-preview');
  const discountedPreview = document.querySelector('#discounted-base-preview');
  const money = (value) => `\u20B1${Number(value).toFixed(2)}`;
  const updateFarePreview = () => {
    if (!baseFare || !discountRate || !regularPreview || !discountedPreview) return;
    const regular = Number(baseFare.value) || 0;
    const discount = Math.min(100, Math.max(0, Number(discountRate.value) || 0));
    regularPreview.textContent = money(regular);
    discountedPreview.textContent = money(regular * (1 - discount / 100));
  };
  [baseFare, baseDistance, succeedingRate, discountRate].forEach((input) => input?.addEventListener('input', updateFarePreview));
  updateFarePreview();

  document.querySelectorAll('.sidebar-link').forEach((link) => link.addEventListener('click', () => {
    document.querySelectorAll('.sidebar-link').forEach((item) => item.classList.toggle('is-current', item === link));
  }));

  document.querySelectorAll('.inline-edit').forEach((details) => {
    details.addEventListener('toggle', () => {
      if (details.open) details.querySelector('input[name="name"]')?.focus();
    });
  });
})();
