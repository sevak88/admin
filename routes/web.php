<?php

use Illuminate\Support\Facades\Route;
use Sevak88\Admin\Http\Controllers\AppController;
use Sevak88\Admin\Http\Controllers\PluginAssetController;

Route::get('plugins/{type}/{name}', PluginAssetController::class)
    ->whereIn('type', ['scripts', 'styles'])
    ->name('plugins.asset');

Route::get('{any?}', AppController::class)
    ->where('any', '^(?!api(/|$)).*$')
    ->name('app');
