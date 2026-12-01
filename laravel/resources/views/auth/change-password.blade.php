@extends('layouts.wayfare')
@section('title', 'Change password · WayFare')
@section('content')
<section class="mx-auto max-w-lg rounded-2xl border bg-white p-7 shadow-sm"><h1 class="text-2xl font-bold">Set a new password</h1><p class="mt-2 text-sm text-gray-600">Change your system-issued first-login password to continue.</p>@if($errors->any())<p role="alert" class="mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-800">{{ $errors->first() }}</p>@endif
<form class="mt-5 space-y-4" method="post" action="{{ route('password.update') }}">@csrf<label class="block text-sm font-semibold">Current password<input class="mt-2 w-full rounded-lg border p-3" type="password" name="current_password" required></label><label class="block text-sm font-semibold">New password<input class="mt-2 w-full rounded-lg border p-3" type="password" name="password" minlength="8" required></label><label class="block text-sm font-semibold">Confirm new password<input class="mt-2 w-full rounded-lg border p-3" type="password" name="password_confirmation" minlength="8" required></label><button class="w-full rounded-lg bg-wayfare-gold p-3 font-bold">Update password</button></form></section>
@endsection
