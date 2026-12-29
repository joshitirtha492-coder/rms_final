<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AttendanceReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AttendanceController extends Controller
{
    public function index(): JsonResponse
    {
        $rows = AttendanceReport::query()
            ->with('creator:id,name')
            ->orderByDesc('report_date')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        return $this->ok($rows);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'report_date' => ['required', 'date'],
            'staff_count' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'in_house_count' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'out_house_count' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'day_care_volunteer_count' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'family_visit_count' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'total_family_count' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'custom_items' => ['nullable', 'array'],
            'custom_items.*.label' => ['required_with:custom_items', 'string', 'max:100'],
            'custom_items.*.count' => ['required_with:custom_items', 'integer', 'min:0', 'max:9999'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $exists = AttendanceReport::query()
            ->whereDate('report_date', $data['report_date'])
            ->exists();
        if ($exists) {
            return response()->json([
                'message' => 'Attendance for this date already exists. Please click Edit in the logbook to update it.',
                'errors' => ['report_date' => ['Attendance for this date already exists. Use Edit in the logbook.']],
            ], 422);
        }

        $custom = collect($data['custom_items'] ?? [])
            ->filter(fn ($i) => trim((string) ($i['label'] ?? '')) !== '')
            ->values()
            ->all();

        $total = (int) ($data['staff_count'] ?? 0)
            + (int) ($data['in_house_count'] ?? 0)
            + (int) ($data['out_house_count'] ?? 0)
            + (int) ($data['day_care_volunteer_count'] ?? 0)
            + (int) ($data['family_visit_count'] ?? 0)
            + (int) ($data['total_family_count'] ?? 0)
            + collect($custom)->sum(fn ($i) => (int) ($i['count'] ?? 0));

        $report = AttendanceReport::create([
            'report_date' => $data['report_date'],
            'staff_count' => (int) ($data['staff_count'] ?? 0),
            'in_house_count' => (int) ($data['in_house_count'] ?? 0),
            'out_house_count' => (int) ($data['out_house_count'] ?? 0),
            'day_care_volunteer_count' => (int) ($data['day_care_volunteer_count'] ?? 0),
            'family_visit_count' => (int) ($data['family_visit_count'] ?? 0),
            'total_family_count' => (int) ($data['total_family_count'] ?? 0),
            'custom_items' => $custom,
            'grand_total' => $total,
            'notes' => $data['notes'] ?? null,
            'created_by' => $request->user()->id,
        ]);

        return $this->created($report->load('creator:id,name'), 'Attendance report saved.');
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        abort_unless($user && ($user->is_platform_admin || $user->can('roles.manage') || $user->can('staff.manage')), 403, 'Only admins can edit attendance reports.');
        $report = AttendanceReport::query()->findOrFail($id);
        $data = $request->validate([
            'report_date' => ['required', 'date'],
            'staff_count' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'in_house_count' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'out_house_count' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'day_care_volunteer_count' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'family_visit_count' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'total_family_count' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'custom_items' => ['nullable', 'array'],
            'custom_items.*.label' => ['required_with:custom_items', 'string', 'max:100'],
            'custom_items.*.count' => ['required_with:custom_items', 'integer', 'min:0', 'max:9999'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $duplicate = AttendanceReport::query()
            ->whereDate('report_date', $data['report_date'])
            ->where('id', '!=', $report->id)
            ->exists();
        if ($duplicate) {
            return response()->json([
                'message' => 'Another attendance report already exists for this date.',
                'errors' => ['report_date' => ['Another report already exists for this date.']],
            ], 422);
        }

        $custom = collect($data['custom_items'] ?? [])
            ->filter(fn ($i) => trim((string) ($i['label'] ?? '')) !== '')
            ->values()
            ->all();

        $total = (int) ($data['staff_count'] ?? 0)
            + (int) ($data['in_house_count'] ?? 0)
            + (int) ($data['out_house_count'] ?? 0)
            + (int) ($data['day_care_volunteer_count'] ?? 0)
            + (int) ($data['family_visit_count'] ?? 0)
            + (int) ($data['total_family_count'] ?? 0)
            + collect($custom)->sum(fn ($i) => (int) ($i['count'] ?? 0));

        $report->update([
            'report_date' => $data['report_date'],
            'staff_count' => (int) ($data['staff_count'] ?? 0),
            'in_house_count' => (int) ($data['in_house_count'] ?? 0),
            'out_house_count' => (int) ($data['out_house_count'] ?? 0),
            'day_care_volunteer_count' => (int) ($data['day_care_volunteer_count'] ?? 0),
            'family_visit_count' => (int) ($data['family_visit_count'] ?? 0),
            'total_family_count' => (int) ($data['total_family_count'] ?? 0),
            'custom_items' => $custom,
            'grand_total' => $total,
            'notes' => $data['notes'] ?? null,
        ]);

        return $this->ok($report->load('creator:id,name'), 'Attendance report updated.');
    }
}
