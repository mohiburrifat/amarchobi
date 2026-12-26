@extends('layout')
@section('title', 'Privacy and fair use · '.config('app.name'))
@section('main')
<div class="page">
<h1>Privacy and fair use</h1>
<h2>Your photos</h2>
<p>Only someone with your page link can see them. They are deleted {{ config('amarchobi.keep_hours') }} hours after you add them, or straight away when you press Delete now. They are cleaned on this server and are not sent to another company.</p>
<h2>What is recorded about a visit</h2>
<p>Your IP address, the time, the page, the site you came from, and your browser and device type. The administrator uses this to see how the site is used and to stop abuse. Records are deleted after {{ config('amarchobi.keep_visits_days') }} days.</p>
@if (config('amarchobi.ip_lookup'))
<p>The IP address is sent once to ipwho.is to find the city and country. The result is approximate.</p>
@endif
<h2>Which photos to use</h2>
<p>Use photos you paid for or have permission to edit. Paying for a shoot does not always give you every right in the pictures, so check your agreement, and ask the studio for clean copies if you are unsure. Do not use this to pass off someone else’s work as your own.</p>
<p>Any photographer credit stored inside the file is kept.</p>
</div>
@endsection
