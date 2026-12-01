@extends('layouts.wayfare')
@section('title', 'Register · WayFare')
@section('content')
<section class="mx-auto max-w-2xl rounded-2xl border border-[#e5e9e1] bg-white p-6 shadow-sm sm:p-9"><p class="text-xs font-bold tracking-[.15em] text-wayfare-green">LOCAL RIDES. CLEAR FARES.</p><h1 class="mt-3 text-3xl font-bold">Register for WayFare</h1><p class="mt-2 text-sm text-gray-600">Admin registration requires the current password of an active Admin.</p>
  @if($errors->any())<div role="alert" class="mt-5 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">{{ $errors->first() }}</div>@endif
  <form class="mt-6 grid gap-4 sm:grid-cols-2" action="{{ route('register.store') }}" method="post" id="register-form">@csrf
    <label class="text-sm font-semibold">Register as<select name="role" id="role" class="mt-2 w-full rounded-lg border p-3"><option value="passenger">Passenger</option><option value="driver">Driver</option><option value="admin">Admin</option></select></label>
    <label class="text-sm font-semibold">Full name<input name="name" value="{{ old('name') }}" required class="mt-2 w-full rounded-lg border p-3"></label>
    <label class="text-sm font-semibold">Mobile number<input name="mobile" value="{{ old('mobile') }}" placeholder="09XX XXX XXXX" required class="mt-2 w-full rounded-lg border p-3"></label>
    <label class="text-sm font-semibold">Email (optional)<input type="email" name="email" value="{{ old('email') }}" class="mt-2 w-full rounded-lg border p-3"></label>
    <label class="text-sm font-semibold">Barangay<input name="barangay" list="barangays" value="{{ old('barangay') }}" required class="mt-2 w-full rounded-lg border p-3"><datalist id="barangays">@foreach(require base_path('database/panabo_barangays.php') as $barangay)<option value="{{ $barangay }}">@endforeach</datalist></label>
    <label class="text-sm font-semibold">Street / purok (optional)<input name="address" value="{{ old('address') }}" class="mt-2 w-full rounded-lg border p-3"></label>
    <div id="driver-fields" class="hidden grid gap-4 sm:col-span-2 sm:grid-cols-2">
      <label class="text-sm font-semibold">Tricycle body number<input name="body_number" placeholder="0792" class="mt-2 w-full rounded-lg border p-3"></label><label class="text-sm font-semibold">MTOP number<input name="mtop_number" class="mt-2 w-full rounded-lg border p-3"></label>
      <label class="text-sm font-semibold">TODA affiliation<input name="toda_affiliation" class="mt-2 w-full rounded-lg border p-3"></label><label class="text-sm font-semibold">Plate number<input name="plate_number" class="mt-2 w-full rounded-lg border p-3"></label><label class="text-sm font-semibold">License number<input name="license_number" class="mt-2 w-full rounded-lg border p-3"></label>
    </div>
    <label id="admin-auth-field" class="hidden text-sm font-semibold sm:col-span-2">Current password of an active Admin<input type="password" name="admin_authorization" autocomplete="current-password" class="mt-2 w-full rounded-lg border p-3"></label>
    <label class="text-sm font-semibold sm:col-span-2">Password (at least 8 characters)<input type="password" name="password" minlength="8" autocomplete="new-password" required class="mt-2 w-full rounded-lg border p-3"></label>
    <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" name="terms" value="1" required>I agree to WayFare's service and privacy terms.</label>
    <button class="rounded-lg bg-wayfare-gold px-4 py-3 font-bold sm:col-span-2">Create account</button>
  </form><p class="mt-5 text-sm text-gray-600">Already registered? <a class="font-semibold text-wayfare-green underline" href="{{ route('login') }}">Sign in</a></p>
</section>
<script>const role=document.querySelector('#role'),fields=document.querySelector('#driver-fields'),adminAuth=document.querySelector('#admin-auth-field');function sync(){const driver=role.value==='driver',admin=role.value==='admin';fields.classList.toggle('hidden',!driver);fields.querySelectorAll('input').forEach(i=>i.required=driver);adminAuth.classList.toggle('hidden',!admin);adminAuth.querySelector('input').required=admin}role.addEventListener('change',sync);sync();</script>
@endsection
