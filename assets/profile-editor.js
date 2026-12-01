(() => {
  const config = window.WayFareProfile || {};
  const dialog = document.querySelector('#account-profile-dialog');
  const trigger = document.querySelector('#account-profile-open');
  const form = document.querySelector('#account-profile-form');
  if (!dialog || !trigger || !form) return;

  const message = document.querySelector('#account-profile-message');
  const saveButton = document.querySelector('#account-profile-save');
  const photoInput = document.querySelector('#account-profile-photo');
  const preview = document.querySelector('#account-profile-preview');
  const avatar = trigger.querySelector('.user-avatar, .admin-shield');
  const escape = value => String(value ?? '').replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);

  trigger.addEventListener('click', () => { message.textContent = ''; dialog.showModal(); form.querySelector('[name="name"]')?.focus(); });
  photoInput?.addEventListener('change', () => {
    const file = photoInput.files?.[0];
    if (!file) return;
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 3 * 1024 * 1024) {
      photoInput.value = ''; message.textContent = 'Choose a JPG, PNG, or WEBP image under 3 MB.'; return;
    }
    preview.innerHTML = `<img src="${URL.createObjectURL(file)}" alt="Selected profile photo">`;
  });

  form.addEventListener('submit', async event => {
    event.preventDefault();
    saveButton.disabled = true; message.textContent = 'Saving profile...';
    try {
      const response = await fetch(config.url, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-Token': config.csrf || '' }, body: new FormData(form) });
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.message || 'Profile could not be saved.');
      const user = result.user || {};
      const name = user.name || '';
      const meta = document.querySelector('#account-profile-meta');
      const nameNode = document.querySelector('#account-profile-name');
      if (nameNode) nameNode.textContent = name;
      if (meta) meta.textContent = config.role === 'admin' ? 'System administrator - Edit profile' : `${user.barangay || 'Panabo City'} - Passenger · Edit profile`;
      if (config.role === 'passenger') {
        const greeting = document.querySelector('.portal-welcome h1');
        if (greeting) greeting.textContent = `Good day, ${name.trim().split(/\s+/)[0] || 'Passenger'}.`;
      }
      if (result.profile_photo) {
        const image = `${result.profile_photo}?v=${Date.now()}`;
        preview.innerHTML = `<img src="${escape(image)}" alt="Current profile photo">`;
        avatar.innerHTML = `<img src="${escape(image)}" alt="">`;
      } else if (avatar && !avatar.querySelector('img')) avatar.textContent = name.slice(0, 1).toUpperCase();
      message.textContent = result.message || 'Profile updated.';
      window.setTimeout(() => dialog.close(), 800);
    } catch (error) {
      message.textContent = error.message || 'Profile could not be saved.';
    } finally { saveButton.disabled = false; }
  });
})();
