@extends('layout')
@section('title', 'Admin · '.config('app.name'))
@section('nofooter', '1')
@section('main')
<form class="login" method="post" action="{{ route('admin.enter') }}">
  @csrf
  <h1>Admin</h1>
  <label>Email<input class="field" type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus></label>
  <label>Password<input class="field" type="password" name="password" autocomplete="current-password" required></label>
  @error('email')<p class="error" role="alert">{{ $message }}</p>@enderror
  <button class="btn main">Log in</button>
</form>
@endsection
