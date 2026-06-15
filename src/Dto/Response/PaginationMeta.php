<?php

declare(strict_types=1);

namespace App\Dto\Response;

/**
 * Métadonnées de pagination : { total, page, limit, total_pages }.
 */
final class PaginationMeta
{
    public function __construct(
        public readonly int $total,
        public readonly int $page,
        public readonly int $limit,
        public readonly int $totalPages,
    ) {
    }

    public static function create(int $total, int $page, int $limit): self
    {
        $totalPages = $limit > 0 ? (int) ceil($total / $limit) : 0;

        return new self($total, $page, $limit, $totalPages);
    }
}
