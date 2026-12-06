<?php

namespace App\Support;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;

trait ServerPagination
{
    /**
     * Paginate a query on the server and redirect an out-of-range page to the
     * last valid page so deletions never leave an empty listing.
     */
    protected function paginateServer($query, Request $request, int $perPage = 10, string $pageName = 'page')
    {
        $total = (clone $query)->count();
        $last = max(1, (int) ceil($total / $perPage));
        $page = max(1, (int) $request->query($pageName, 1));

        if ($page > $last) {
            throw new HttpResponseException(redirect($request->fullUrlWithQuery([$pageName => $last])));
        }

        return $query->paginate($perPage, ['*'], $pageName, $page)
            ->appends($request->except($pageName));
    }
}
