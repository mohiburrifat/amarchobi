@extends('layout')
@section('title', $ip.' · '.config('app.name'))
@section('body', 'admin')
@section('nofooter', '1')
@section('nav')<nav><a class="quiet" href="{{ route('admin.visitors') }}">All visitors</a></nav>@endsection
@section('main')
<div class="head"><h1>{{ $ip }}</h1></div>
<div class="block"><dl class="about" style="margin:0">
  <dt>Place</dt><dd>{{ $place?->label() ?? 'Not known' }}</dd>
  <dt>Network</dt><dd>{{ $place?->network ?? 'Not known' }}</dd>
  <dt>First visit</dt><dd>{{ $visits->last()->created_at->format('j F Y, H:i') }}</dd>
  <dt>Last visit</dt><dd>{{ $visits->first()->created_at->format('j F Y, H:i') }}</dd>
</dl></div>
@if ($batches->isNotEmpty())
<div class="filters"><h2>Photo sets</h2></div>
<div class="tablewrap"><table>
  <thead><tr><th>Started</th><th>Added by</th><th>Photos</th><th>Cleaned</th><th>State</th></tr></thead>
  <tbody>@foreach ($batches as $b)
  <tr><td>{{ $b->created_at->format('j M, H:i') }}</td><td>{{ $b->source === 'link' ? 'Link' : 'Upload' }}</td><td>{{ $b->photos_count }}</td><td>{{ $b->cleaned_count }}</td>
  <td>{{ $b->files_deleted_at ? 'Deleted' : ['queued' => 'Waiting', 'working' => 'Working', 'done' => 'Done', 'failed' => 'Failed'][$b->status] }}@if ($b->error)<small>{{ $b->error }}</small>@endif</td></tr>
  @endforeach</tbody>
</table></div>
@endif
<div class="filters"><h2>Visits</h2></div>
<div class="tablewrap"><table>
  <thead><tr><th>Time</th><th>Page</th><th>Device</th><th>Came from</th><th>User agent</th></tr></thead>
  <tbody>@foreach ($visits as $v)
  <tr><td>{{ $v->created_at->format('j M, H:i:s') }}</td><td>{{ $v->path === '/' ? 'Home' : ($v->path === '/b/…' ? 'Photo set' : $v->path) }}</td><td>{{ $v->device }}<small>{{ $v->browser }}, {{ $v->system }}</small></td><td class="long">{{ $v->referrer }}</td><td class="long"><small>{{ $v->user_agent }}</small></td></tr>
  @endforeach</tbody>
</table></div>
@endsection
