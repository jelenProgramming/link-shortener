<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('clicks:prune')->daily(); // click rows older than 90 days get deleted every night
