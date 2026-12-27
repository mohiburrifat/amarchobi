<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="#f2f3f1">
<title>@yield('title', config('app.name'))</title>
@hasSection('about')<meta name="description" content="@yield('about')">@endif
<link rel="icon" href="{{ asset('img/icon.svg') }}" type="image/svg+xml">
<link rel="preload" href="{{ asset('fonts/figtree.woff2') }}" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
</head>
<body class="@yield('body')">
<div class="wrap top">
  <a class="brand" href="{{ route('home') }}">{{ config('app.name') }}</a>
  @yield('nav')
</div>
<main class="wrap">@yield('main')</main>
@hasSection('nofooter')@else
<footer><div class="wrap">
  <span>Photos are deleted after {{ config('amarchobi.keep_hours') }} hours</span>
  <a href="{{ route('about') }}">About</a>
  <a href="{{ route('privacy') }}">Privacy and fair use</a>
  @yield('credit')
</div></footer>
@endif
@yield('scripts')
</body>
</html>
