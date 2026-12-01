@extends('layouts.wayfare')
@section('title', 'Sign in · WayFare')
@section('content')
<section class="mx-auto grid max-w-4xl overflow-hidden rounded-2xl border border-[#e5e9e1] bg-white shadow-sm md:grid-cols-2">
  <aside class="hidden flex-col justify-center bg-[#f1f3eb] p-10 md:flex"><p class="text-xs font-bold tracking-[.18em] text-wayfare-green">LOCAL RIDES. CLEAR FARES.</p><h1 class="mt-5 text-4xl font-extrabold leading-tight">Fair rides,<br>made simpler.</h1><p class="mt-4 max-w-sm leading-7 text-[#63705f]">Check Panabo tricycle routes and compute official regulated fares upfront—no guesswork, no haggling.</p><img class="mt-8 w-full object-contain" src="{{ asset('WayFare logo.png') }}" alt="WayFare Panabo City tricycle, body number 0792, and one fare coin"></aside>
  <div class="p-6 sm:p-10"><p class="text-xs font-bold tracking-[.15em] text-wayfare-green">WELCOME TO WAYFARE</p><h2 class="mt-3 text-3xl font-bold">Good to see you.</h2><p class="mt-2 text-sm text-gray-500">Sign in to your Panabo account.</p>
    @if($errors->any())<div role="alert" class="mt-5 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800">{{ $errors->first() }}</div>@endif
    <form class="mt-7 space-y-4" action="{{ route('login.store') }}" method="post">@csrf
      <label class="block text-sm font-semibold">Continue as<select class="mt-2 w-full rounded-lg border p-3" name="role" required><option value="passenger">Passenger</option><option value="driver">Driver</option><option value="admin">Admin</option></select></label>
      <label class="block text-sm font-semibold">Email or mobile number<input class="mt-2 w-full rounded-lg border p-3" name="identity" value="{{ old('identity') }}" autocomplete="username" required></label>
      <label class="block text-sm font-semibold">Password<input class="mt-2 w-full rounded-lg border p-3" type="password" name="password" autocomplete="current-password" required></label>
      <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="remember" value="1">Remember me</label>
      <button class="w-full rounded-lg bg-wayfare-gold px-4 py-3 font-bold hover:brightness-95">Sign in</button>
    </form><p class="mt-5 text-sm text-gray-600">New to WayFare? <a class="font-semibold text-wayfare-green underline" href="{{ route('register') }}">Register</a></p>
  </div>
</section>
@endsection
