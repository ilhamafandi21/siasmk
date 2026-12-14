<?php

use Illuminate\Support\Facades\Artisan;

Artisan::command('siasmk:about', function () {
    $this->info('SIASMK API foundation');
})->purpose('Display SIASMK application information');
