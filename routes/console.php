<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('amarchobi:tidy')->everyTenMinutes()->withoutOverlapping();
