<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class PageLinks
{
    /**
     * I dati per il componente `Pagination`.
     *
     * @param  LengthAwarePaginator<int, covariant mixed>  $paginator
     * @return array{page: int, last_page: int, total: int, previous_url: string|null, next_url: string|null}
     */
    public static function from(LengthAwarePaginator $paginator): array
    {
        return [
            'page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'total' => $paginator->total(),
            'previous_url' => $paginator->previousPageUrl(),
            'next_url' => $paginator->nextPageUrl(),
        ];
    }
}
