<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

trait FilterTrait
{
    public Builder $query;

    public function model(Model $model): Builder
    {
        $this->query = $model->query();
        return $this->query;
    }

    public function orderBy(string $order, $column = "id"): Builder
    {
        $this->query->orderBy($column, $order);
        return $this->query;
    }

    public function filters(array $filters, string $operator = "=")
    {
        foreach ($filters as $column => $filter) {
            if (in_array($column, array_keys($filters))) {
                return match ($operator) {
                    "like" => $this->like($column, $filter),
                    default => $this->where($column, $operator, $filter)
                };
            }
        }
    }

    public function like(string $column, string $value): Builder
    {
        return $this->query->where($column, "like", "%" . $value . "%");
    }

    public function where(string $column, string $operator, string $value): Builder
    {
        return $this->query->where($column, $operator, $value);
    }
}
