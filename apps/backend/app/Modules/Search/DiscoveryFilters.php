<?php

namespace App\Modules\Search;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class DiscoveryFilters
{
    public function rules(): array
    {
        return [
            'city' => ['nullable', 'string', 'max:80'],
            'gender' => ['nullable', Rule::in(['woman', 'man', 'nonbinary'])],
            'education' => ['nullable', 'string', 'max:100'],
            'occupation' => ['nullable', 'string', 'max:100'],
            'age_min' => ['nullable', 'required_with:age_max', 'integer', 'between:21,120'],
            'age_max' => ['nullable', 'required_with:age_min', 'integer', 'between:21,120', 'gte:age_min'],
        ];
    }

    public function apply(Builder $query, array $filters): Builder
    {
        foreach (['city', 'gender', 'education', 'occupation'] as $column) {
            if (filled($filters[$column] ?? null)) {
                $query->whereRaw('LOWER(profiles.'.$column.') = ?', [mb_strtolower($filters[$column])]);
            }
        }
        if (isset($filters['age_min'], $filters['age_max'])) {
            $now = now()->toImmutable();
            $query->where('profiles.date_of_birth', '<=', $now->subYearsNoOverflow((int) $filters['age_min'])->toDateString())
                ->where('profiles.date_of_birth', '>', $now->subYearsNoOverflow((int) $filters['age_max'] + 1)->toDateString());
        }

        return $query;
    }
}
