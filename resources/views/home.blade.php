@extends('layout')
@section('title', config('app.name').' · Remove the studio logo from your photos')
@section('about', 'Paste a folder link or add your photos. The studio logo is found and removed. No account needed.')
@section('nav')<a class="quiet" href="{{ route('about') }}">About</a>@endsection
@section('main')
<div class="hero">
  <div>
    <h1>Take the studio’s logo off photos you paid for</h1>
    <p class="lead">Add the pictures from your wedding or event, or paste the folder link. The app finds the logo and repaints what is behind it. No account needed.</p>

    <form class="panel" id="form" data-store="{{ route('batch.store') }}" data-limits="{{ json_encode($limits) }}" novalidate>
      <div id="body">
        <div class="tabs" role="tablist" aria-label="How to add photos">
          <button type="button" role="tab" data-mode="upload" aria-selected="true" aria-controls="pane-upload">Photos or folder</button>
          <button type="button" role="tab" data-mode="link" aria-selected="false" aria-controls="pane-link" tabindex="-1">Paste a link</button>
        </div>

        <div class="pane" id="pane-upload" role="tabpanel">
          <div class="drop" id="drop">
            <button type="button" class="btn" data-pick="photos">Choose photos</button>
            <button type="button" class="btn" data-pick="folder">Choose a folder</button>
            <p class="hint"><span class="folder-note">Or drop them here. </span>JPG, PNG, WebP or ZIP{{ $limits['count'] ? ', up to '.$limits['count'].' photos' : ', as many as you like' }}</p>
          </div>
          <div class="drop picked" id="picked" hidden>
            <strong id="count" aria-live="polite"></strong>
            <span><button type="button" class="btn plain" data-pick="more">Add more</button><button type="button" class="btn plain" id="clear">Clear</button></span>
          </div>
          <input class="sr" id="photos" type="file" multiple accept="image/jpeg,image/png,image/webp,.zip" tabindex="-1" aria-label="Choose photos">
          <input class="sr" id="more" type="file" multiple accept="image/jpeg,image/png,image/webp,.zip" tabindex="-1" aria-label="Add more photos">
          <input class="sr" id="folder" type="file" webkitdirectory multiple tabindex="-1" aria-label="Choose a folder">
        </div>

        <div class="pane" id="pane-link" role="tabpanel" hidden>
          <label class="sr" for="links">Folder link or photo links</label>
          <textarea id="links" placeholder="https://drive.google.com/drive/folders/…" inputmode="url" autocapitalize="off" autocomplete="off" spellcheck="false"></textarea>
          <p class="hint">Google Drive, Google Photos or Dropbox folder, or links to photos, one per line. Sharing must be set to anyone with the link</p>
        </div>

        <label class="tick"><input type="checkbox" id="rights"><span>I paid for these photos, or have permission to edit them</span></label>
        <button class="btn main go" id="go">Remove the logo</button>
      </div>
      <div class="sending" id="sending" hidden>
        <strong style="font-weight:500">Keep this page open</strong>
        <div class="bar"><i></i></div>
        <p class="hint" id="sent" aria-live="polite"></p>
      </div>
      <p class="error" id="error" role="alert" hidden></p>
    </form>
  </div>

  <figure class="print" id="demo">
    <div class="compare">
      <img src="{{ asset('img/demo-after.jpg') }}" alt="A dahlia with no logo" width="1280" height="854">
      <div class="old" data-box='{"x":0.635,"y":0.8,"w":0.345,"h":0.135}'><img src="{{ asset('img/demo-before.jpg') }}" alt="The same dahlia with a studio logo in the corner" width="1280" height="854"></div>
      <div class="rule"></div>
      <input type="range" min="0" max="100" value="50" aria-label="Move the line between the cleaned photo and the original">
    </div>
    <figcaption>Drag the line across the logo. This app cleaned the left side</figcaption>
  </figure>
</div>

<section class="facts">
  <div><h2>Send the whole folder</h2><p>The logo is the one thing that repeats while the pictures change. With four or more different photos the app can tell it apart from everything else.</p></div>
  <div><h2>Only have one or two</h2><p>The app marks what looks like a logo and asks you first. You can also drag a box around it yourself, with a finger or a mouse.</p></div>
  <div><h2>What it leaves alone</h2><p>Photos covered edge to edge in watermarks. Those are unpaid proofs or stock pictures, and the studio has to release them.</p></div>
</section>

<section class="maker">
  <span>Made by <a href="https://mrrifat.me" rel="noopener">Mohibur Rahman Rifat</a>, who works on image processing</span>
  <a href="{{ route('about') }}">Why this app exists</a>
</section>
@endsection
@section('credit')
<span>Dahlia photo by <a href="https://www.flickr.com/photos/vultilion/6056698931/" rel="noopener">vultilion</a>, <a href="https://creativecommons.org/licenses/by/2.0/" rel="noopener">CC BY 2.0</a>, made-up logo added</span>
@endsection
@section('scripts')<script type="module" src="{{ asset('js/home.js') }}?v={{ filemtime(public_path('js/home.js')) }}"></script>@endsection
