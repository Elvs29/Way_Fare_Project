(() => {
  const config = window.WayFareDriverProfile || {};
  const dialog = document.querySelector('#driver-profile-dialog');
  const openButton = document.querySelector('#driver-profile-open');
  const form = document.querySelector('#driver-profile-form');
  if (!dialog || !openButton || !form) return;

  const message = document.querySelector('#profile-form-message');
  const saveButton = document.querySelector('#profile-save');
  const photoInput = document.querySelector('#profile-photo');
  const photoPreview = document.querySelector('#profile-photo-preview');
  const avatar = openButton.querySelector('.user-avatar');
  const escape = (value) => String(value ?? '').replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch]);

  openButton.addEventListener('click', () => {
    message.textContent = '';
    dialog.showModal();
    dialog.querySelector('input[name="name"]')?.focus();
  });

  photoInput?.addEventListener('change', () => {
    const file = photoInput.files?.[0];
    if (!file) return;
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 3 * 1024 * 1024) {
      photoInput.value = '';
      message.textContent = 'Choose a JPG, PNG, or WEBP image under 3 MB.';
      return;
    }
    const previewUrl = URL.createObjectURL(file);
    photoPreview.innerHTML = `<img src="${previewUrl}" alt="Selected profile photo">`;
  });

  form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (!config.url) return;
    saveButton.disabled = true;
    message.textContent = 'Saving profile...';
    try {
      const response = await fetch(config.url, {
        method: 'POST', credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-CSRF-Token': config.csrf || '' },
        body: new FormData(form),
      });
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.message || 'Profile could not be saved.');

      const user = result.user || {};
      const driver = result.driver || {};
      const fullName = user.name || '';
      openButton.querySelector('.header-user-info strong').textContent = fullName;
      openButton.querySelector('.header-user-info span').textContent = `${driver.toda_affiliation || 'TODA'} - Edit profile`;
      const welcomeName = fullName.trim().split(/\s+/)[0] || 'Driver';
      const welcome = document.querySelector('.driver-welcome h1');
      if (welcome) welcome.textContent = `Good day, ${welcomeName}.`;
      const idBadge = document.querySelector('.driver-id-badge');
      if (idBadge) {
        idBadge.querySelector('strong').textContent = `Body #${driver.body_number || '-'} - Panabo City`;
        idBadge.querySelector('small').textContent = `${result.verification_status === 'verified' ? 'MTOP verified' : 'Verification pending'} - MTOP ${driver.mtop_number || '-'} - ${driver.toda_affiliation || 'TODA'}`;
      }
      const bodyNumber = document.querySelector('.driver-body-top strong');
      if (bodyNumber) bodyNumber.textContent = `#${driver.body_number || '-'}`;
      if (result.profile_photo) {
        const imageUrl = `${result.profile_photo}?v=${Date.now()}`;
        photoPreview.innerHTML = `<img src="${escape(imageUrl)}" alt="Current profile photo">`;
        avatar.innerHTML = `<img src="${escape(imageUrl)}" alt="">`;
      } else if (!avatar.querySelector('img')) {
        avatar.textContent = fullName.slice(0, 1).toUpperCase();
      }
      const availability = document.querySelector('#driver-availability');
      if (result.verification_status !== 'verified') {
        availability.disabled = true;
        availability.classList.remove('is-online');
        availability.setAttribute('aria-pressed', 'false');
        availability.querySelector('span').textContent = 'Verification pending';
      }
      message.textContent = result.message || 'Profile updated.';
      window.setTimeout(() => dialog.close(), 1000);
    } catch (error) {
      message.textContent = error.message || 'Profile could not be saved.';
    } finally {
      saveButton.disabled = false;
    }
  });
})();
