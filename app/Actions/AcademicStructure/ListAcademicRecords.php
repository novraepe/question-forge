<?php

namespace App\Actions\AcademicStructure;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;

class ListAcademicRecords
{
    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return LengthAwarePaginator<int, TModel>
     */
    public function paginate(Builder $query, string $search, string $status): LengthAwarePaginator
    {
        if ($search !== '') {
            $query->whereLike('name', '%'.$search.'%');
        }

        if ($status !== '') {
            $query->where('is_active', $status === 'active');
        }

        return $query->orderBy('name')->orderBy('id')->paginate(15)->withQueryString();
    }
}
