<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\Patient;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\FileStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Patient files (admission form, medical report, gallery), photos, and staff documents. */
class DocumentController extends Controller
{
    public function __construct(private AuditLogger $audit, private FileStore $files) {}

    public static function present(Document $d): array
    {
        return [
            'id' => $d->id, 'category' => $d->category, 'original_name' => $d->original_name, 'mime_type' => $d->mime_type,
            'size' => $d->size, 'is_image' => str_starts_with($d->mime_type, 'image/'), 'created_at' => $d->created_at?->toIso8601String(),
            'uploaded_by' => $d->uploader?->name, 'url' => ('/api/documents/' . $d->id),
        ];
    }

    // ---- Patient files ----

    public function patientIndex(int $id): JsonResponse
    {
        $patient = Patient::query()->findOrFail($id);

        return $this->ok($patient->documents()->with('uploader:id,name')->latest()->get()->map(fn ($d) => self::present($d)));
    }

    public function patientUpload(Request $request, int $id): JsonResponse
    {
        $patient = Patient::query()->findOrFail($id);
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(Document::PATIENT_CATEGORIES))],
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'files.*' => ['file', $request->input('category') === 'patient_gallery' ? FileStore::IMAGE_RULE : FileStore::DOCUMENT_RULE],
        ], ['files.*.mimes' => $request->input('category') === 'patient_gallery' ? 'Patient gallery takes photos only (JPG, PNG or WEBP).' : 'Upload PDF, Word, Excel or image (JPG, PNG, WEBP) files only.', 'files.*.max' => 'Each file must be 10 MB or smaller (photos 5 MB).', 'files.max' => 'Upload up to 10 files at a time.']);

        $saved = DB::transaction(fn () => collect($data['files'])->map(fn ($file) => $patient->documents()->create([
            'category' => $data['category'],
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'stored_path' => $this->files->put($file, 'patients/' . $patient->id),
            'mime_type' => $file->getMimeType() ?: 'application/octet-stream', 'size' => $file->getSize(),
            'uploaded_by' => $request->user()->id,
        ])));
        $this->audit->log('documents_uploaded', 'Uploaded ' . $saved->count() . ' file(s) (' . $data['category'] . ') for ' . $patient->patient_code, $patient);

        return $this->created($saved->map(fn ($d) => self::present($d->load('uploader:id,name'))), $saved->count() . ' file(s) uploaded.');
    }

    public function patientPhoto(int $id): StreamedResponse
    {
        $patient = Patient::query()->findOrFail($id);

        return $this->files->response($patient->photo_path, 'patient-' . $patient->patient_code . '-photo');
    }

    public function patientPhotoUpload(Request $request, int $id): JsonResponse
    {
        $patient = Patient::query()->findOrFail($id);
        $request->validate(['photo' => ['required', 'file', FileStore::IMAGE_RULE]], ['photo.mimes' => 'Upload a JPG, PNG or WEBP photo.', 'photo.max' => 'The photo must be 5 MB or smaller.']);
        $old = $patient->photo_path;
        $patient->update(['photo_path' => $this->files->put($request->file('photo'), 'patients/' . $patient->id)]);
        $this->files->delete($old);
        $this->audit->log('patient_photo_updated', 'Updated photo of ' . $patient->patient_code, $patient);

        return $this->ok(['photo_url' => ('/api/patients/' . $patient->id . '/photo') . '?v=' . time()], 'Photo saved.');
    }

    public function patientPhotoDelete(int $id): JsonResponse
    {
        $patient = Patient::query()->findOrFail($id);
        $this->files->delete($patient->photo_path);
        $patient->update(['photo_path' => null]);
        $this->audit->log('patient_photo_removed', 'Removed photo of ' . $patient->patient_code, $patient);

        return $this->ok(null, 'Photo removed.');
    }

    // ---- Staff files ----

    public function staffIndex(int $id): JsonResponse
    {
        $user = User::staff()->findOrFail($id);

        return $this->ok($user->documents()->with('uploader:id,name')->latest()->get()->map(fn ($d) => self::present($d)));
    }

    public function staffUpload(Request $request, int $id): JsonResponse
    {
        $user = User::staff()->findOrFail($id);
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(Document::STAFF_CATEGORIES))],
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'files.*' => ['file', FileStore::DOCUMENT_RULE],
        ], ['files.*.mimes' => 'Upload PDF, Word, Excel or image (JPG, PNG, WEBP) files only.', 'files.*.max' => 'Each file must be 10 MB or smaller.', 'files.max' => 'Upload up to 10 files at a time.']);
        $saved = DB::transaction(fn () => collect($data['files'])->map(fn ($file) => $user->documents()->create([
            'category' => $data['category'],
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'stored_path' => $this->files->put($file, 'staff/' . $user->id),
            'mime_type' => $file->getMimeType() ?: 'application/octet-stream', 'size' => $file->getSize(),
            'uploaded_by' => $request->user()->id,
        ])));
        $this->audit->log('staff_documents_uploaded', 'Uploaded ' . $saved->count() . ' document(s) for ' . $user->staff_code, $user);

        return $this->created($saved->map(fn ($d) => self::present($d->load('uploader:id,name'))), $saved->count() . ' file(s) uploaded.');
    }

    public function staffPhoto(Request $request, int $id): StreamedResponse
    {
        $user = User::staff()->findOrFail($id);

        return $this->files->response($user->photo_path, 'staff-' . $user->staff_code . '-photo');
    }

    public function staffPhotoUpload(Request $request, int $id): JsonResponse
    {
        $user = User::staff()->findOrFail($id);
        $request->validate(['photo' => ['required', 'file', FileStore::IMAGE_RULE]], ['photo.mimes' => 'Upload a JPG, PNG or WEBP photo.', 'photo.max' => 'The photo must be 5 MB or smaller.']);
        $old = $user->photo_path;
        $user->forceFill(['photo_path' => $this->files->put($request->file('photo'), 'staff/' . $user->id)])->save();
        $this->files->delete($old);
        $this->audit->log('staff_photo_updated', 'Updated photo of ' . $user->staff_code, $user);

        return $this->ok(['photo_url' => ('/api/staff/' . $user->id . '/photo') . '?v=' . time()], 'Photo saved.');
    }

    public function staffPhotoDelete(int $id): JsonResponse
    {
        $user = User::staff()->findOrFail($id);
        $this->files->delete($user->photo_path);
        $user->forceFill(['photo_path' => null])->save();

        return $this->ok(null, 'Photo removed.');
    }

    // ---- Any document: download / delete, permission depends on what it belongs to ----

    public function show(Request $request, int $id): StreamedResponse
    {
        $doc = $this->authorizedDocument($request, $id, false);

        return $this->files->response($doc->stored_path, $doc->original_name, $doc->mime_type);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $doc = $this->authorizedDocument($request, $id, true);
        $this->files->delete($doc->stored_path);
        $this->audit->log('document_deleted', 'Deleted file ' . $doc->original_name, $doc->documentable);
        $doc->delete();

        return $this->ok(null, 'File deleted.');
    }

    private function authorizedDocument(Request $request, int $id, bool $write): Document
    {
        $doc = Document::query()->findOrFail($id);
        $user = $request->user();
        $allowed = match ($doc->documentable_type) {
            Patient::class => $user->can($write ? 'patients.manage' : 'patients.view'),
            User::class => $user->can('staff.manage') || (! $write && $doc->documentable_id === $user->id),
            default => false,
        };
        abort_unless($allowed, 403, 'You do not have permission for this file.');

        return $doc;
    }
}
