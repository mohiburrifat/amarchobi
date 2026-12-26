@extends('layout')
@section('title', 'Photos deleted · '.config('app.name'))
@section('main')
<div class="page"><h1>These photos have been deleted</h1>
<p>Photos stay here for {{ config('amarchobi.keep_hours') }} hours. After that they are removed from the server and cannot be brought back.</p>
<a class="btn main" href="{{ route('home') }}">Clean new photos</a></div>
@endsection
