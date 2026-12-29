<?php

namespace App\Services;

use App\Support\CurrentRehab;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Private file storage, one folder per rehab (storage/app/private/rehabs/{id}/...). Files are never public:
 * they are served only through permission-checked API routes, with random stored names.
 */
class FileStore
{
    public const IMAGE_RULE = 'mimes:jpg,jpeg,png,webp|max:5120';
    public const DOCUMENT_RULE = 'mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx|max:10240';

    public function __construct(private CurrentRehab $current) {}

    public function put(UploadedFile $file, string $folder): string
    {
        $ext = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'bin');
        $dir = 'rehabs/' . $this->current->require()->id . '/' . trim($folder, '/');

        return Storage::disk('local')->putFileAs($dir, $file, Str::random(40) . '.' . $ext);
    }

    public function delete(?string $path): void
    {
        if ($path && $this->owns($path)) {
            Storage::disk('local')->delete($path);
        }
    }

    public function deleteFolder(string $folder): void
    {
        Storage::disk('local')->deleteDirectory('rehabs/' . $this->current->require()->id . '/' . trim($folder, '/'));
    }

    public function response(?string $path, string $downloadName, ?string $mime = null): StreamedResponse
    {
        abort_unless($path && $this->owns($path) && Storage::disk('local')->exists($path), 404, 'File not found.');
        $mime = $mime ?: (Storage::disk('local')->mimeType($path) ?: 'application/octet-stream');
        $inline = in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/svg+xml', 'application/pdf'], true);

        return Storage::disk('local')->response($path, $downloadName, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'",
        ], $inline ? 'inline' : 'attachment');
    }

    /** A stored path must belong to the current rehab's folder. */
    private function owns(string $path): bool
    {
        $rehabId = $this->current->id();

        return $rehabId !== null && str_starts_with($path, 'rehabs/' . $rehabId . '/') && ! str_contains($path, '..');
    }
}
