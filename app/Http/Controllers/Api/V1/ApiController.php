<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Ce que partagent les listes de l'API : tri et pagination (§9). */
abstract class ApiController extends Controller
{
    private const MAX_PER_PAGE = 100;

    /**
     * Applique `sort=-published_at,title`, puis la page demandée.
     *
     * @param  Builder<*>|Relation<*, *, *>  $query
     * @param  array<string, string>  $sortable  nom public => colonne
     * @return LengthAwarePaginator<int, *>
     */
    protected function page(Request $request, Builder|Relation $query, array $sortable, string $default): LengthAwarePaginator
    {
        foreach (explode(',', $request->string('sort', $default)->toString()) as $field) {
            $name = ltrim($field, '-');

            if (! isset($sortable[$name])) {
                throw ValidationException::withMessages(['sort' => __('Tri possible par : :fields.', ['fields' => implode(', ', array_keys($sortable))])]);
            }

            $query->orderBy($sortable[$name], str_starts_with($field, '-') ? 'desc' : 'asc');
        }

        $size = $request->validate(['per_page' => ['sometimes', 'integer', 'between:1,'.self::MAX_PER_PAGE]])['per_page'] ?? 20;

        return $query->paginate((int) $size)->withQueryString();
    }
}
