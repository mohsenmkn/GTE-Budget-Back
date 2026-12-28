<?php

namespace Modules\HR\App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Auth\App\Models\User;
use Modules\HR\App\Models\EmployeePosition;
use Modules\HR\App\Models\OrganizationalUnit;
use RuntimeException;

class ExternalOrgChartSyncService
{
    public function sync(): array
    {
        $url = config('services.external_hr.org_chart_url');
        $token = config('services.external_hr.token');
        if (!$url || !$token) {
            throw new RuntimeException('External HR org-chart URL/token is not configured.');
        }

        $response = Http::acceptJson()->withToken($token)->timeout(60)->get($url);
        $response->throw();
        $payload = $response->json();
        $tree = $payload['tree'] ?? null;
        if (!is_array($tree)) {
            throw new RuntimeException('External HR response does not contain a tree array.');
        }

        $units = [];
        $positions = [];
        $employees = [];
        foreach ($tree as $node) {
            $this->flatten($node, null, null, $units, $positions, $employees);
        }

        return DB::transaction(function () use ($units, $positions, $employees, $payload) {
            $unitIds = [];
            foreach ($units as $externalId => $unit) {
                $parentId = $unit['parent_external_id'] !== null
                    ? ($unitIds[$unit['parent_external_id']] ?? null)
                    : null;
                $record = OrganizationalUnit::query()->updateOrCreate(
                    ['external_org_id' => $externalId],
                    [
                        'code' => $unit['code'],
                        'title' => $unit['title'],
                        'parent_id' => $parentId,
                        'level' => $unit['level'],
                        'is_active' => true,
                        'is_custom' => false,
                        'synced_at' => now(),
                    ]
                );
                $unitIds[$externalId] = $record->id;
            }

            foreach ($units as $externalId => $unit) {
                $record = OrganizationalUnit::query()->find($unitIds[$externalId]);
                $parent = $record?->parent;
                $record?->update(['path' => ($parent?->path ?: '/') . $record->id . '/']);
            }

            $occupants = [];
            $mapped = [];
            $unmatched = 0;
            foreach ($employees as $employee) {
                $personnelCode = trim((string) ($employee['personnel_code'] ?? ''));
                if ($personnelCode === '') {
                    $unmatched++;
                    continue;
                }
                $user = User::query()->where('personnel_code', $personnelCode)->first();
                if (!$user) {
                    $unmatched++;
                    continue;
                }
                $positionExternalId = $employee['position_external_id'];
                $unitLocalId = $employee['unit_external_id'] !== null
                    ? ($unitIds[$employee['unit_external_id']] ?? null)
                    : null;
                $position = EmployeePosition::query()->updateOrCreate(
                    ['user_id' => $user->id],
                    [
                        'personnel_code' => $personnelCode,
                        'external_position_id' => $positionExternalId,
                        'post_code' => $employee['post_code'],
                        'post_title' => $employee['post_title'],
                        'job_code' => $employee['job_code'],
                        'job_title' => $employee['job_title'],
                        'organizational_unit_id' => $unitLocalId,
                        'synced_at' => now(),
                        'sync_failed' => false,
                    ]
                );
                $mapped[] = ['user_id' => $user->id, 'position' => $position, 'source' => $employee];
                if ($positionExternalId !== null) {
                    $occupants[$positionExternalId][] = $user->id;
                }
            }

            foreach ($mapped as $entry) {
                $managerId = null;
                foreach (array_reverse($entry['source']['ancestor_position_ids']) as $ancestorId) {
                    $candidate = collect($occupants[$ancestorId] ?? [])->first(fn ($id) => (int) $id !== (int) $entry['user_id']);
                    if ($candidate && $this->isManagerPosition($candidate)) {
                        $managerId = $candidate;
                        break;
                    }
                }
                if (!$managerId) {
                    foreach (array_reverse($entry['source']['ancestor_unit_ids']) as $ancestorUnitId) {
                        $unitLocalId = $unitIds[$ancestorUnitId] ?? null;
                        if (!$unitLocalId) continue;
                        $candidate = EmployeePosition::query()->where('organizational_unit_id', $unitLocalId)
                            ->where('user_id', '!=', $entry['user_id'])->get()
                            ->first(fn ($position) => $this->isManagerTitle($position->post_title ?: $position->job_title ?: ''));
                        if ($candidate) {
                            $managerId = $candidate->user_id;
                            break;
                        }
                    }
                }
                $entry['position']->update(['reports_to_user_id' => $managerId]);
            }

            $stats = $payload['stats'] ?? [];
            return [
                'units_received' => count($units),
                'positions_received' => count($positions),
                'employees_received' => count($employees),
                'employees_matched' => count($mapped),
                'employees_unmatched' => $unmatched,
                'reported_stats' => $stats,
                'count_differences' => [
                    'units' => isset($stats['total_units']) ? (int) $stats['total_units'] - count($units) : null,
                    'employees' => isset($stats['total_employees']) ? (int) $stats['total_employees'] - count($employees) : null,
                ],
            ];
        });
    }

    private function flatten(array $node, ?int $parentUnitId, ?int $parentPositionId, array &$units, array &$positions, array &$employees, array $ancestorUnitIds = [], array $ancestorPositionIds = []): void
    {
        $data = $node['data'] ?? [];
        $type = $data['type'] ?? 'unit';
        if ($type === 'unit') {
            $id = (int) ($data['id'] ?? 0);
            if (!$id) return;
            $units[$id] = [
                'title' => (string) ($data['title'] ?? "Unit {$id}"),
                'code' => $data['code'] ?? null,
                'level' => max(1, (int) ($data['level'] ?? 1)),
                'parent_external_id' => $parentUnitId,
            ];
            $nextUnitAncestors = $ancestorUnitIds;
            if ($parentUnitId !== null) $nextUnitAncestors[] = $parentUnitId;
            foreach (($node['children'] ?? []) as $child) {
                $this->flatten($child, $id, null, $units, $positions, $employees, $nextUnitAncestors, []);
            }
            return;
        }

        if ($type === 'position') {
            $id = (int) ($data['id'] ?? 0);
            if (!$id) return;
            $positions[$id] = true;
            $nextPositionAncestors = $ancestorPositionIds;
            if ($parentPositionId !== null) $nextPositionAncestors[] = $parentPositionId;
            foreach (($node['children'] ?? []) as $child) {
                $childType = $child['data']['type'] ?? null;
                if ($childType === 'employee') {
                    $employee = $child['data'];
                    $employees[] = [
                        'personnel_code' => $employee['personnel_code'] ?? null,
                        'position_external_id' => $id,
                        'unit_external_id' => $parentUnitId,
                        'post_title' => $data['post_title'] ?? ($employee['post_title'] ?? null),
                        'post_code' => $data['post_code'] ?? null,
                        'job_title' => $data['job_title'] ?? ($employee['job_title'] ?? null),
                        'job_code' => $data['job_code'] ?? null,
                        'ancestor_position_ids' => $nextPositionAncestors,
                        'ancestor_unit_ids' => $ancestorUnitIds,
                    ];
                } else {
                    $this->flatten($child, $parentUnitId, $id, $units, $positions, $employees, $ancestorUnitIds, $nextPositionAncestors);
                }
            }
            return;
        }

        if ($type === 'employee') {
            $employees[] = [
                'personnel_code' => $data['personnel_code'] ?? null,
                'position_external_id' => $parentPositionId,
                'unit_external_id' => $parentUnitId,
                'post_title' => $data['post_title'] ?? null,
                'post_code' => null,
                'job_title' => $data['job_title'] ?? null,
                'job_code' => null,
                'ancestor_position_ids' => $ancestorPositionIds,
                'ancestor_unit_ids' => $ancestorUnitIds,
            ];
        }
    }

    private function isManagerPosition(int $userId): bool
    {
        $position = EmployeePosition::query()->where('user_id', $userId)->first();
        return $position && $this->isManagerTitle($position->post_title ?: $position->job_title ?: '');
    }

    private function isManagerTitle(string $title): bool
    {
        $title = $this->normalize($title);
        foreach (['سرپرست', 'رئیس', 'رییس', 'مدیر', 'معاون'] as $term) {
            if (str_contains($title, $this->normalize($term))) return true;
        }
        return false;
    }

    private function normalize(string $value): string
    {
        $value = str_replace(['ي', 'ك', '‌', ' '], ['ی', 'ک', '', ''], mb_strtolower($value, 'UTF-8'));
        return $value;
    }
}
