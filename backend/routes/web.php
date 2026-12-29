<?php

use Illuminate\Support\Facades\Route;

// Production: serve the built Vue app (frontend `npm run build` writes to public/app). Dev uses Vite on :5173.
Route::get('/{any?}', function () {
    $index = public_path('app/index.html');
    abort_unless(is_file($index), 404, 'Frontend not built. Run `npm run build` in the frontend folder.');

    return response()->file($index, ['Cache-Control' => 'no-cache']);
})->where('any', '^(?!api|sanctum|up).*$');
