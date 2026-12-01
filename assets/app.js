(() => {
  const barangayInput = document.getElementById('barangay');
  const addressInput = document.getElementById('address');
  const placeList = document.getElementById('panabo-place-options');
  const locationDirectory = window.WayFareLocationDirectory;
  if (barangayInput && addressInput && placeList && locationDirectory?.url) {
    let directoryRequest = 0;
    const populateLocations = async () => {
      const current = ++directoryRequest;
      placeList.replaceChildren();
      if (!barangayInput.value.trim()) return;
      try {
        const url = new URL(locationDirectory.url, window.location.href);
        url.searchParams.set('barangay', barangayInput.value.trim());
        const response = await fetch(url, { cache: 'force-cache', headers: { Accept: 'application/json' } });
        const result = await response.json();
        if (!response.ok || !result.success || current !== directoryRequest) return;
        const labels = new Set();
        (result.locations || []).forEach((place) => {
          const label = `${place.street_or_landmark} / ${place.purok_or_subdivision}`;
          if (labels.has(label)) return;
          labels.add(label);
          const option = document.createElement('option');
          option.value = label;
          placeList.append(option);
        });
      } catch (_) { /* Keep the form usable if the local reference request is unavailable. */ }
    };
    barangayInput.addEventListener('change', populateLocations);
    barangayInput.addEventListener('input', populateLocations);
    if (barangayInput.value) populateLocations();
  }

  const loginTab = document.getElementById('login-tab');
  const registerTab = document.getElementById('register-tab');
  const loginView = document.getElementById('login-view');
  const registerView = document.getElementById('register-view');
  const switcher = document.querySelector('.view-switch');
  const title = document.getElementById('form-title');
  const subtitle = document.getElementById('form-subtitle');

  function showView(view) {
    const registering = view === 'register';
    loginView.hidden = registering;
    registerView.hidden = !registering;
    loginView.classList.toggle('is-current', !registering);
    registerView.classList.toggle('is-current', registering);
    loginTab.classList.toggle('is-active', !registering);
    registerTab.classList.toggle('is-active', registering);
    loginTab.setAttribute('aria-selected', String(!registering));
    registerTab.setAttribute('aria-selected', String(registering));
    switcher.classList.toggle('is-register', registering);
    title.textContent = registering ? 'Get started with WayFare.' : 'Good to see you.';
    subtitle.textContent = registering ? 'Create your account for easier local rides.' : 'Sign in to continue to your account.';
    if (location.hash === '#register') history.replaceState(null, '', location.pathname + location.search);
  }

  loginTab.addEventListener('click', () => showView('login'));
  registerTab.addEventListener('click', () => showView('register'));
  if (location.hash === '#register' || new URLSearchParams(location.search).get('view') === 'register') showView('register');

  document.querySelectorAll('[data-login-role]').forEach((button) => {
    button.addEventListener('click', () => {
      document.querySelectorAll('[data-login-role]').forEach((item) => {
        const selected = item === button;
        item.classList.toggle('is-selected', selected);
        item.setAttribute('aria-pressed', String(selected));
      });
      document.getElementById('login-role').value = button.dataset.loginRole;
    });
  });

  const driverFields = document.getElementById('driver-fields');
  const driverInputs = driverFields.querySelectorAll('input');
  const adminFields = document.getElementById('admin-fields');
  const adminInputs = adminFields.querySelectorAll('input');
  document.querySelectorAll('[data-register-role]').forEach((button) => {
    button.addEventListener('click', () => {
      const driver = button.dataset.registerRole === 'driver';
      const admin = button.dataset.registerRole === 'admin';
      document.querySelectorAll('[data-register-role]').forEach((item) => {
        const selected = item === button;
        item.classList.toggle('is-selected', selected);
        item.setAttribute('aria-pressed', String(selected));
      });
      document.getElementById('register-role').value = button.dataset.registerRole;
      driverFields.hidden = !driver;
      driverInputs.forEach((input) => { input.required = driver; });
      adminFields.hidden = !admin;
      adminInputs.forEach((input) => { input.required = admin; });
    });
  });
  document.querySelector(`[data-register-role="${document.getElementById('register-role').value}"]`)?.click();

  document.querySelectorAll('[data-toggle-password]').forEach((button) => {
    button.addEventListener('click', () => {
      const input = document.getElementById(button.dataset.togglePassword);
      const show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      button.classList.toggle('is-visible', show);
      button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    });
  });

  document.querySelectorAll('.input-wrap input, .input-wrap select').forEach((input) => {
    const group = input.closest('.field-group');
    const error = group?.querySelector('.field-error');
    const validate = () => {
      if (!input.willValidate || !input.required && !input.value) {
        input.closest('.input-wrap').classList.remove('is-invalid', 'is-valid');
        if (error) error.textContent = '';
        return input.checkValidity();
      }
      const valid = input.checkValidity();
      const wrap = input.closest('.input-wrap');
      wrap.classList.toggle('is-invalid', !valid);
      wrap.classList.toggle('is-valid', valid && Boolean(input.value));
      if (error) {
        error.textContent = valid ? '' : input.validity.valueMissing ? 'This field is required.' : input.validity.typeMismatch ? 'Enter a valid email address.' : input.validity.patternMismatch ? 'Use 09XXXXXXXXX or +639XXXXXXXXX.' : input.validity.tooShort ? `Use at least ${input.minLength} characters.` : 'Please check this value.';
      }
      return valid;
    };
    input.addEventListener('blur', validate);
    input.addEventListener('input', () => { if (input.closest('.input-wrap').classList.contains('is-invalid')) validate(); });
    input.addEventListener('change', validate);
  });

  document.querySelectorAll('form.auth-form').forEach((form) => {
    form.addEventListener('submit', (event) => {
      let valid = true;
      form.querySelectorAll('input:not([type="hidden"]), select').forEach((input) => {
        if (input.type === 'checkbox' && !input.required) return;
        if (input.required || input.value) {
          if (!input.checkValidity()) {
            valid = false;
            input.dispatchEvent(new Event(input.tagName === 'SELECT' ? 'change' : 'blur'));
          }
        }
      });
      if (!valid) {
        event.preventDefault();
        form.querySelector(':invalid')?.focus();
      }
    });
  });

  document.querySelectorAll('.input-wrap').forEach((wrap) => {
    if (wrap.querySelector('.input-icon')) wrap.classList.add('has-icon');
  });
})();
