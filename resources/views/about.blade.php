@extends('layout')
@section('title', 'About · '.config('app.name'))
@section('about', 'Why AmarChobi exists, how it finds a studio logo, and who built it.')
@section('nav')<a class="quiet" href="{{ route('home') }}">Clean photos</a>@endsection
@section('main')
<div class="page">
<h1>About {{ config('app.name') }}</h1>
<p class="lead">You pay a studio for your wedding or event photos, and every picture comes back with their logo stamped in the corner. Asking the studio for clean copies is often the quickest way to fix that, and it does not always work. Editing a thousand files by hand is not an option either.</p>

<h2>Why it exists</h2>
<p>{{ config('app.name') }} takes the whole folder at once instead of one photo at a time. A studio stamps the same logo in the same place on every picture, so across a set the logo is the one thing that repeats while the photographs change. That is what the app looks for, and that is all it touches.</p>
<p>It runs on your own computer or server. Visitors need no account, photos are never sent to another company, and everything is deleted after {{ config('amarchobi.keep_hours') }} hours.</p>

<h2>How it finds the logo</h2>
<p>The app takes the median of the edges across the set. The pictures cancel out and the logo is what remains. Every photo is then checked for that logo before it is touched, and portrait shots and crops are searched for it at other sizes.</p>
<p>Where there are too few photos to compare, or where the app is unsure, it marks what it found and asks you first. You can also drag a box around the logo yourself, with a finger or a mouse, and the same area can be applied to every similar photo in the set.</p>
<p>Only the marked pixels are repainted. Files keep their size, color profile and metadata, including any photographer credit.</p>

<h2>Who made it</h2>
<p>Mohibur Rahman Rifat, a Computer Science and Engineering graduate who builds web and desktop software and publishes research on deep learning for medical image analysis. {{ config('app.name') }} uses the same kind of image processing, pointed at a smaller problem.</p>
<dl class="rows">
  <div><dt>Role</dt><dd>Technologist, entrepreneur and researcher</dd></div>
  <div><dt>Portfolio</dt><dd><a href="https://mrrifat.me" rel="noopener">mrrifat.me</a></dd></div>
  <div><dt>Code</dt><dd><a href="https://github.com/mohiburrifat" rel="noopener">github.com/mohiburrifat</a></dd></div>
  <div><dt>Email</dt><dd><a href="mailto:mrrifat964@gmail.com">mrrifat964@gmail.com</a></dd></div>
</dl>

<h2>What it is built with</h2>
<p>Laravel and MySQL for the site, and a small Python engine for the image work. The logo is repainted with <a href="https://github.com/Picsart-AI-Research/MI-GAN" rel="noopener">MI-GAN</a> by Picsart AI Research, and the lettering is found with text detection from <a href="https://github.com/PaddlePaddle/PaddleOCR" rel="noopener">PaddleOCR</a>. Version {{ config('amarchobi.version') }}.</p>

<a class="btn main" href="{{ route('home') }}">Clean your photos</a>
</div>
@endsection
