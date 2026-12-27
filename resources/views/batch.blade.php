@extends('layout')
@section('title', 'Your photos · '.config('app.name'))
@section('nav')<a class="quiet" href="{{ route('home') }}">Clean more photos</a>@endsection
@section('main')
<div id="set" data-base="{{ route('batch.show', $batch) }}" data-app="{{ config('app.name') }}">
  <div class="head">
    <h1 id="title" aria-live="polite"></h1>
    <p id="sub"></p>
    <div class="bar" id="bar" hidden><i></i></div>
    <div class="acts">
      <a class="btn main" id="all" href="{{ route('batch.download', $batch) }}" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v11m0 0 4.5-4.5M12 15l-4.5-4.5M5 20h14"/></svg><span></span></a>
      <a class="btn main" id="again" href="{{ route('home') }}" hidden>Try again</a>
      <button class="btn" id="copy">Copy page link</button>
      <button class="btn plain" id="delete" hidden>Delete now</button>
    </div>
    <p class="error" id="error" role="alert" hidden></p>
  </div>
  <div id="groups"></div>
</div>

<dialog class="viewer" id="viewer" aria-label="Photo">
  <div class="vtop">
    <button class="icon" id="close" aria-label="Close"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
    <span class="name" id="vname"></span>
    <button class="icon" id="prev" aria-label="Previous photo"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="m14 6-6 6 6 6"/></svg></button>
    <button class="icon" id="next" aria-label="Next photo"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="m10 6 6 6-6 6"/></svg></button>
  </div>
  <div class="stage" id="stage"></div>
  <div class="vfoot">
    <p class="error" id="verror" role="alert" hidden></p>
    <div class="panes" id="look">
      <p id="vsub"></p>
      <div class="row">
        <button class="btn red" id="yes">Yes, remove it</button>
        <a class="btn main" id="save">Download</a>
        <button class="btn" id="choose"></button>
      </div>
    </div>
    <div class="panes" id="mark" hidden>
      <p id="marked" aria-live="polite"></p>
      <div class="row opts">
        <label class="tick"><input type="checkbox" id="same"><span id="samecount"></span></label>
        <label class="tick"><input type="checkbox" id="whole"><span>Repaint everything inside the area</span></label>
      </div>
      <div class="row">
        <button class="btn" id="cancel">Cancel</button>
        <button class="btn" id="undo">Undo</button>
        <button class="btn red" id="remove">Remove</button>
      </div>
      <p class="aside">Drag a corner to resize, drag the middle to move. Up to six areas on one photo</p>
    </div>
  </div>
</dialog>
<script type="application/json" id="state">{!! json_encode($state, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
@endsection
@section('scripts')<script type="module" src="{{ asset('js/batch.js') }}?v={{ filemtime(public_path('js/batch.js')) }}"></script>@endsection
