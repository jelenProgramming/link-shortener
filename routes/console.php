<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('clicks:prune')->daily();
