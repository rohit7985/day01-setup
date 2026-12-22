<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Shared list conventions: ?page&per_page&sort=-created_at&q=&filter[x]= (API_DOCUMENTATION §1). */
class ListRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'page' => ['integer', 'min:1'],
            'per_page' => ['integer', 'between:1,'.config('erp.max_per_page')],
            'sort' => ['string', 'max:40'],
            'q' => ['nullable', 'string', 'max:100'],
            'filter' => ['array'],
            'filter.*' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function filter(string $name): ?string
    {
        $value = $this->validated('filter.'.$name);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @template T of Model
     *
     * @param  Builder<T>  $query
     * @param  list<string>  $searchable
     * @param  list<string>  $sortable
     * @return LengthAwarePaginator<int, T>
     */
    public function paginate(Builder $query, array $searchable = [], array $sortable = ['created_at'], string $default = '-created_at'): LengthAwarePaginator
    {
        $term = trim((string) $this->validated('q'));

        if ($term !== '' && $searchable !== []) {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(static function (Builder $inner) use ($searchable, $like): void {
                foreach ($searchable as $column) {
                    $inner->orWhere($column, 'like', $like);
                }
            });
        }

        $sort = (string) ($this->validated('sort') ?? $default);
        $column = ltrim($sort, '-');

        if (! in_array($column, $sortable, true)) {
            [$sort, $column] = [$default, ltrim($default, '-')];
        }

        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';

        return $query->orderBy($column, $direction)->orderBy($query->getModel()->getQualifiedKeyName(), $direction)
            ->paginate((int) ($this->validated('per_page') ?? 25));
    }
}
