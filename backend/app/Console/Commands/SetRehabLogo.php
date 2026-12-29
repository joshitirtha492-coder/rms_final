<?php

namespace App\Console\Commands;

use App\Models\Rehab;
use App\Support\CurrentRehab;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Platform owner tool: set a rehab's logo from a file on the server (PNG, JPG, WEBP or a trusted SVG).
 * Example: php artisan rehab:set-logo ATR resources/branding/attariya-arc-logo.svg
 * (Rehab admins upload raster logos in Settings; SVG is only accepted here because it can carry scripts.)
 */
class SetRehabLogo extends Command
{
    protected $signature = 'rehab:set-logo {code : Rehab code, e.g. ATR} {file : Path to the logo file}';
    protected $description = 'Set a rehab logo from a trusted file on the server';

    public function handle(CurrentRehab $current): int
    {
        $rehab = Rehab::query()->where('code', strtoupper($this->argument('code')))->first();
        $file = $this->argument('file');
        $file = is_file($file) ? $file : base_path($file);
        if (! $rehab || ! is_file($file)) {
            $this->error($rehab ? 'File not found.' : 'No rehab with that code.');

            return self::FAILURE;
        }
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if (! in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'svg'], true) || filesize($file) > 5 * 1024 * 1024) {
            $this->error('Use a PNG, JPG, WEBP or SVG file up to 5 MB.');

            return self::FAILURE;
        }
        $contents = file_get_contents($file);
        if ($ext === 'svg' && preg_match('/<script|on\w+\s*=|javascript:|<foreignObject/i', $contents)) {
            $this->error('This SVG contains scripts or event handlers and was refused.');

            return self::FAILURE;
        }
        $path = 'rehabs/' . $rehab->id . '/branding/' . Str::random(40) . '.' . $ext;
        Storage::disk('local')->put($path, $contents);
        if ($rehab->logo_path && str_starts_with($rehab->logo_path, 'rehabs/' . $rehab->id . '/')) {
            Storage::disk('local')->delete($rehab->logo_path);
        }
        $rehab->update(['logo_path' => $path]);
        $this->info("Logo set for {$rehab->name}.");

        return self::SUCCESS;
    }
}
