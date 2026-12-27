@extends('layout')
@section('title', 'Visitors · '.config('app.name'))
@section('body', 'admin')
@section('nofooter', '1')
@section('nav')<nav><form method="post" action="{{ route('admin.leave') }}">@csrf<button class="btn plain">Log out</button></form></nav>@endsection
@section('main')
@if ($stuck)
<p class="notice" role="alert">Photos have been waiting since {{ $stuck->updated_at->format('H:i') }}. The worker is not running. Start it with start.bat or <code>php artisan queue:work</code></p>
@endif
<h1 class="sr">Visitors</h1>
<dl class="stats">
  <div class="stat"><dt>Visitors today</dt><dd><b>{{ number_format($today) }}</b><span>{{ number_format($yesterday) }} all day yesterday</span></dd></div>
  <div class="stat"><dt>Sets started</dt><dd><b>{{ number_format($sets) }}</b><span>last 7 days</span></dd></div>
  <div class="stat"><dt>Photos cleaned</dt><dd><b>{{ number_format($cleaned) }}</b><span>last 7 days</span></dd></div>
  <div class="stat"><dt>Originals on disk</dt><dd><b>{{ App\Services\Bytes::say($stored) }}</b><span>deleted after {{ config('amarchobi.keep_hours') }} hours</span></dd></div>
</dl>
<div class="two">
  <section class="block"><h2>Visitors per day</h2>
    @php $max = max(1, $chart->max('n')); @endphp
    <div class="days">
      @foreach ($chart as $d)
      <div class="{{ $loop->last ? 'now' : '' }}" title="{{ $d['day']->format('j F') }}: {{ $d['n'] }}">{{ $d['n'] ?: '' }}<i style="height:{{ round($d['n'] / $max * 100) }}%"></i>{{ $d['day']->format('j') }}</div>
      @endforeach
    </div>
  </section>
  <section class="block"><h2>Places, last 14 days</h2>
    <ul class="rank">
      @forelse ($places as $p)<li><span>{{ collect([$p->city, $p->country])->filter()->implode(', ') ?: 'Unknown' }}</span><span>{{ $p->n }}</span></li>
      @empty<li>{{ config('amarchobi.ip_lookup') ? 'Places appear after the first visit from outside your network' : 'Place lookup is off in .env' }}</li>@endforelse
    </ul>
  </section>
</div>

<form class="filters" method="get">
  <h2>Visits</h2>
  <input class="field" type="search" name="q" value="{{ request('q') }}" placeholder="IP, place or browser" aria-label="Search visits">
  <select class="field" name="device" aria-label="Device">
    <option value="">All devices</option>
    @foreach (['Phone', 'Tablet', 'Computer', 'Bot'] as $d)<option @selected(request('device') === $d)>{{ $d }}</option>@endforeach
  </select>
  <button class="btn">Search</button>
  <a class="btn" href="{{ route('admin.export', request()->only('q', 'device')) }}">Export CSV</a>
</form>
<div class="tablewrap"><table class="stack">
  <thead><tr><th>IP address</th><th>Time</th><th>Place</th><th>Device</th><th>Page</th><th>Came from</th></tr></thead>
  <tbody>
  @forelse ($visits as $v)
  <tr>
    <td><a href="{{ route('admin.address', ['ip' => $v->ip]) }}">{{ $v->ip }}</a></td>
    <td>{{ $v->created_at->isToday() ? $v->created_at->format('H:i') : $v->created_at->format('j M, H:i') }}</td>
    <td>{{ $v->place?->label() ?? (App\Services\SafeHttp::isPublic($v->ip) ? 'Not looked up' : 'Local network') }}@if ($v->place?->network)<small>{{ $v->place->network }}</small>@endif</td>
    <td>{{ $v->device }}<small>{{ $v->browser }}, {{ $v->system }}</small></td>
    <td>{{ $v->path === '/' ? 'Home' : ($v->has_batch || $v->path === '/b/…' ? 'Photo set' : $v->path) }}</td>
    <td class="long">{{ $v->referrer ? Str::limit(parse_url($v->referrer, PHP_URL_HOST), 60) : '' }}</td>
  </tr>
  @empty
  <tr><td class="empty" colspan="6">No visits match</td></tr>
  @endforelse
  </tbody>
</table></div>
<div class="pages">
  @if ($visits->previousPageUrl())<a class="btn" href="{{ $visits->previousPageUrl() }}">Newer</a>@else<span></span>@endif
  @if ($visits->hasMorePages())<a class="btn" href="{{ $visits->nextPageUrl() }}">Older</a>@endif
</div>
@endsection
