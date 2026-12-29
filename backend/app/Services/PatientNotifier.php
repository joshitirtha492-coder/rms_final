<?php

namespace App\Services;

use App\Mail\SimpleMail;
use App\Models\Admission;
use App\Models\Patient;
use App\Models\User;
use App\Support\CurrentRehab;

/**
 * Emails every active staff member of the rehab when a patient is registered (as in the original system).
 * Improvement: the email carries only identifying details and a link, not the medical history,
 * so sensitive data does not sit in mailboxes. Sent after the response, so registration stays fast.
 */
class PatientNotifier
{
    public function __construct(private CurrentRehab $current) {}

    public function registered(Patient $patient): void
    {
        $rehab = $this->current->require();
        $patientId = $patient->id;
        dispatch(function () use ($rehab, $patientId) {
            app(CurrentRehab::class)->runAs($rehab, function () use ($rehab, $patientId) {
                $patient = Patient::query()->with('currentAdmission.assignedStaff:id,name')->find($patientId);
                if (! $patient) {
                    return;
                }
                $a = $patient->currentAdmission;
                $lines = [
                    'A new patient has been registered at ' . $rehab->name . '.',
                    'Patient code: ' . $patient->patient_code,
                    'Name: ' . $patient->full_name,
                    'Admission date: ' . ($a?->admission_date?->format('Y-m-d') ?? '—'),
                    'Programme: ' . ($a ? (Admission::PROGRAM_LABELS[$a->program] ?? $a->program) : '—'),
                    'Category: ' . ($a ? (Admission::CATEGORY_LABELS[$a->category] ?? $a->category) : '—'),
                    'Assigned staff: ' . ($a?->assignedStaff?->name ?? 'Unassigned'),
                ];
                $url = rtrim((string) config('app.frontend_url'), '/') . '/patients/' . $patient->id;
                $mailer = app(RehabMailer::class);
                foreach (User::staff()->where('is_active', true)->where('notify_new_patient', true)->pluck('email') as $email) {
                    $mailer->send('patient_registered', $email, new SimpleMail(
                        'New patient registered: ' . $patient->patient_code, 'New patient registered', $lines, 'Open patient profile', $url, $rehab->name
                    ));
                }
            });
        })->afterResponse();
    }
}
