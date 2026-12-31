<?php
use Illuminate\Support\Facades\Schedule;
Schedule::command('jisshi:maintenance')->everyFiveMinutes()->withoutOverlapping();
