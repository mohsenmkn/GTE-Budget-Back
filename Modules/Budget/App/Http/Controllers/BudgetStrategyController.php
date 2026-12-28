<?php

namespace Modules\Budget\App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Morilog\Jalali\Jalalian;
use Modules\Budget\App\Models\BudgetActivity;
use Modules\Budget\App\Models\BudgetKpi;
use Modules\Budget\App\Models\BudgetObjective;
use Modules\Budget\App\Models\BudgetProgram;
use Modules\Budget\App\Models\BudgetProject;
use Modules\Budget\App\Models\BudgetProposalItem;
use Modules\Budget\App\Models\BudgetStrategy;

class BudgetStrategyController extends Controller
{
    private const ENTITIES = [
        'strategies' => ['model' => BudgetStrategy::class, 'table' => 'budget_strategies', 'parent' => null, 'dates' => true],
        'objectives' => ['model' => BudgetObjective::class, 'table' => 'budget_objectives', 'parent' => 'strategy_id', 'parent_table' => 'budget_strategies', 'dates' => true],
        'kpis' => ['model' => BudgetKpi::class, 'table' => 'budget_kpis', 'parent' => 'objective_id', 'parent_table' => 'budget_objectives', 'dates' => false],
        'programs' => ['model' => BudgetProgram::class, 'table' => 'budget_programs', 'parent' => 'objective_id', 'parent_table' => 'budget_objectives', 'dates' => true],
        'projects' => ['model' => BudgetProject::class, 'table' => 'budget_projects', 'parent' => 'program_id', 'parent_table' => 'budget_programs', 'dates' => true],
        'activities' => ['model' => BudgetActivity::class, 'table' => 'budget_activities', 'parent' => 'project_id', 'parent_table' => 'budget_projects', 'dates' => true],
    ];

    public function tree(): JsonResponse
    {
        $tree = BudgetStrategy::query()
            ->with([
                'objectives.kpis.unit:id,title',
                'objectives.programs.projects.activities.unit:id,title',
            ])
            ->orderBy('code')
            ->get();

        return response()->json(['data' => $tree]);
    }

    public function nextCode(Request $request, string $entity): JsonResponse
    {
        $definition = $this->definition($entity);
        $parentId = $definition['parent'] ? $request->integer('parent_id') : null;
        return response()->json(['data' => ['code' => $this->nextGeneratedCode($definition, $parentId)]]);
    }

    public function store(Request $request, string $entity): JsonResponse
    {
        $definition = $this->definition($entity);
        $record = DB::transaction(function () use ($request, $definition) {
            $data = $this->validateEntity($request, $definition);
            $parentId = $definition['parent'] ? ($data[$definition['parent']] ?? null) : null;
            $data['code'] = $this->nextGeneratedCode($definition, $parentId, true);
            return $definition['model']::query()->create($data);
        });

        return response()->json(['data' => $record], 201);
    }

    public function update(Request $request, string $entity, int $record): JsonResponse
    {
        $definition = $this->definition($entity);
        $modelClass = $definition['model'];
        $instance = $modelClass::query()->findOrFail($record);
        $data = $this->validateEntity($request, $definition, $instance);
        $instance->update($data);

        return response()->json(['data' => $instance->fresh()]);
    }

    public function destroy(string $entity, int $record): JsonResponse
    {
        $definition = $this->definition($entity);
        $modelClass = $definition['model'];
        $instance = $modelClass::query()->findOrFail($record);

        $childrenExist = match ($entity) {
            'strategies' => BudgetObjective::where('strategy_id', $record)->exists(),
            'objectives' => BudgetKpi::where('objective_id', $record)->exists() || BudgetProgram::where('objective_id', $record)->exists(),
            'programs' => BudgetProject::where('program_id', $record)->exists(),
            'projects' => BudgetActivity::where('project_id', $record)->exists(),
            'activities' => BudgetProposalItem::where('activity_id', $record)->exists(),
            default => false,
        };
        if ($childrenExist) {
            throw ValidationException::withMessages(['record' => 'ابتدا زیرمجموعه‌های این مورد را حذف کنید.']);
        }

        $instance->delete();
        return response()->json(['message' => 'مورد با موفقیت حذف شد.']);
    }

    private function validateEntity(Request $request, array $definition, ?Model $instance = null): array
    {
        if ($definition['dates']) {
            $normalized = [];
            foreach (['starts_on', 'ends_on'] as $field) {
                if ($request->exists($field)) {
                    $date = $this->normalizeDateDigits($request->input($field));
                    $normalized[$field] = $date === null || $date === '' ? null : $this->toGregorianDate($date, $field);
                }
            }
            $request->merge($normalized);
        }

        $rules = [
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
        if ($definition['parent']) {
            $rules[$definition['parent']] = ['required', 'integer', Rule::exists($definition['parent_table'], 'id')];
        }
        if ($definition['dates']) {
            $rules['starts_on'] = ['nullable', 'date'];
            $rules['ends_on'] = ['nullable', 'date'];
        }
        if ($definition['table'] === 'budget_kpis') {
            $rules += [
                'organizational_unit_id' => ['required', 'integer', Rule::exists('organizational_units', 'id')->where('is_active', true)],
                'unit_of_measure' => ['nullable', 'string', 'max:50'],
                'baseline_value' => ['nullable', 'numeric', 'min:0', 'max:999999999999999.999'],
                'target_value' => ['nullable', 'numeric', 'min:0', 'max:999999999999999.999'],
                'frequency' => ['nullable', 'string', 'max:50'],
                'data_source' => ['nullable', 'string', 'max:180'],
            ];
        }
        if ($definition['table'] === 'budget_activities') {
            $rules += [
                'organizational_unit_id' => ['required', 'integer', Rule::exists('organizational_units', 'id')->where('is_active', true)],
                'output_unit' => ['nullable', 'string', 'max:50'],
                'planned_quantity' => ['nullable', 'numeric', 'min:0', 'max:999999999999999.999'],
            ];
        }

        $data = Validator::make($request->all(), $rules)->validate();
        unset($data['code']);
        if ($instance && $definition['parent'] && $request->exists($definition['parent'])
            && (int) $request->input($definition['parent']) !== (int) $instance->{$definition['parent']}) {
            throw ValidationException::withMessages([$definition['parent'] => 'والد یک مورد ثبت‌شده قابل تغییر نیست.']);
        }
        if (!empty($data['starts_on']) && !empty($data['ends_on']) && $data['ends_on'] < $data['starts_on']) {
            throw ValidationException::withMessages(['ends_on' => 'تاریخ پایان نمی‌تواند پیش از تاریخ شروع باشد.']);
        }

        return $data;
    }

    private function normalizeDateDigits(mixed $date): ?string
    {
        if (!is_string($date)) {
            return null;
        }

        return strtr($date, [
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
    }

    private function toGregorianDate(string $date, string $field): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && (int) substr($date, 0, 4) >= 1700) {
            try {
                return \Illuminate\Support\Carbon::parse($date)->toDateString();
            } catch (\Throwable) {
                throw ValidationException::withMessages([$field => 'تاریخ واردشده معتبر نیست.']);
            }
        }

        if (!preg_match('/^\d{4}[\/-]\d{1,2}[\/-]\d{1,2}$/', $date)) {
            throw ValidationException::withMessages([$field => 'تاریخ شمسی واردشده معتبر نیست.']);
        }

        $parts = preg_split('/[\/-]/', $date);
        try {
            return (new Jalalian((int) $parts[0], (int) $parts[1], (int) $parts[2]))->toCarbon()->toDateString();
        } catch (\Throwable) {
            throw ValidationException::withMessages([$field => 'تاریخ شمسی واردشده معتبر نیست.']);
        }
    }

    private function definition(string $entity): array
    {
        abort_unless(isset(self::ENTITIES[$entity]), 404, 'نوع اطلاعات راهبردی معتبر نیست.');
        return self::ENTITIES[$entity];
    }

    private function nextGeneratedCode(array $definition, ?int $parentId, bool $lock = false): string
    {
        $models = [$definition['model']];
        $prefix = null;
        if ($definition['parent']) {
            $parentModel = match ($definition['parent_table']) {
                'budget_strategies' => BudgetStrategy::class,
                'budget_objectives' => BudgetObjective::class,
                'budget_programs' => BudgetProgram::class,
                'budget_projects' => BudgetProject::class,
            };
            $parentQuery = $parentModel::query();
            if ($lock) $parentQuery->lockForUpdate();
            $parent = $parentQuery->findOrFail($parentId);
            $prefix = $parent->code;
            if ($definition['parent_table'] === 'budget_objectives') {
                $models = [BudgetKpi::class, BudgetProgram::class];
            }
        }
        $max = 0;
        foreach ($models as $model) {
            $query = $model::query()->select('code');
            if ($lock) $query->lockForUpdate();
            if ($prefix !== null) $query->where('code', 'like', $prefix . '.%');
            foreach ($query->pluck('code') as $code) {
                $pattern = $prefix === null ? '/^(\d{3})$/' : '/^' . preg_quote($prefix, '/') . '\.(\d{3})$/';
                if (preg_match($pattern, (string) $code, $matches)) $max = max($max, (int) $matches[1]);
            }
        }
        return ($prefix === null ? '' : $prefix . '.') . str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
    }
}
