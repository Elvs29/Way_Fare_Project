<?php
if (!isset($profileUser, $token) || !array_key_exists('profilePhoto', get_defined_vars())) return;
$profileInitial = mb_strtoupper(mb_substr((string) $profileUser['name'], 0, 1));
?>
<dialog class="profile-dialog" id="account-profile-dialog" aria-labelledby="account-profile-title">
  <form method="dialog" class="profile-dialog-close"><button type="submit" aria-label="Close profile">&times;</button></form>
  <div class="profile-dialog-heading"><span class="section-tag">ACCOUNT DETAILS</span><h2 id="account-profile-title">Your profile</h2><p>Update your photo and contact details for your WayFare account.</p></div>
  <form id="account-profile-form" enctype="multipart/form-data">
    <input type="hidden" name="_token" value="<?= $token ?>">
    <div class="profile-photo-picker">
      <span class="profile-photo-preview" id="account-profile-preview"><?php if ($profilePhoto): ?><img src="<?= htmlspecialchars($profilePhoto, ENT_QUOTES, 'UTF-8') ?>" alt="Current profile photo"><?php else: ?><?= htmlspecialchars($profileInitial, ENT_QUOTES, 'UTF-8') ?><?php endif; ?></span>
      <label class="secondary-button" for="account-profile-photo">Change photo</label>
      <input id="account-profile-photo" name="profile_photo" type="file" accept="image/jpeg,image/png,image/webp" hidden>
      <small>JPG, PNG, or WEBP - up to 3 MB</small>
    </div>
    <div class="profile-form-grid">
      <label class="field-label">Full name<input class="portal-select" name="name" maxlength="120" required value="<?= htmlspecialchars((string) $profileUser['name'], ENT_QUOTES, 'UTF-8') ?>"></label>
      <label class="field-label">Email<input class="portal-select" type="email" name="email" maxlength="190" value="<?= htmlspecialchars((string) ($profileUser['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"></label>
      <label class="field-label">Mobile number<input class="portal-select" name="mobile" maxlength="16" required value="<?= htmlspecialchars((string) $profileUser['mobile'], ENT_QUOTES, 'UTF-8') ?>"></label>
      <label class="field-label">Barangay<input class="portal-select" name="barangay" list="account-profile-barangays" maxlength="100" value="<?= htmlspecialchars((string) ($profileUser['barangay'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"><datalist id="account-profile-barangays"><?php foreach (($data['barangays'] ?? []) as $barangayOption): ?><?php $barangayName = is_array($barangayOption) ? ($barangayOption['name'] ?? '') : $barangayOption; ?><option value="<?= htmlspecialchars((string) $barangayName, ENT_QUOTES, 'UTF-8') ?>"></option><?php endforeach; ?></datalist></label>
      <label class="field-label profile-field-wide">Street / address<input class="portal-select" name="address" maxlength="190" value="<?= htmlspecialchars((string) ($profileUser['address'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"></label>
    </div>
    <p class="profile-form-message" id="account-profile-message" aria-live="polite"></p>
    <button class="primary-button full-button" id="account-profile-save" type="submit">Save profile</button>
  </form>
</dialog>
