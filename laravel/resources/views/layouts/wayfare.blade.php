<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>@yield('title', 'WayFare · Panabo City')</title>
  <script>tailwind={config:{theme:{extend:{colors:{wayfare:{gold:'rgb(255 191 0)',cream:'rgb(255 247 141)',green:'rgb(70 114 53)',evergreen:'rgb(40 63 36)'}}}}}};</script>
  <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-[#f5f6f2] text-wayfare-evergreen antialiased">
  <header class="flex items-center justify-between border-b border-[#e4e8df] bg-white px-5 py-4 md:px-10">
    <a href="/" class="flex items-center gap-3 font-bold"><span class="grid h-10 w-10 place-items-center rounded-xl bg-wayfare-gold text-xl">W</span><span>WayFare<small class="block text-[10px] tracking-[.18em] text-wayfare-green">PANABO CITY</small></span></a>
    @auth
      <div class="flex items-center gap-3"><span class="hidden text-sm sm:inline">{{ auth()->user()->name }}</span><form method="post" action="{{ route('logout') }}">@csrf<button class="rounded-lg border px-3 py-2 text-sm" type="submit">Log out</button></form></div>
    @endauth
  </header>
  <main class="mx-auto w-full max-w-6xl px-4 py-7 md:px-8">@yield('content')</main>
</body>
</html>
