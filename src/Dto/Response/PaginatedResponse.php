<?php

declare(strict_types=1);

namespace App\Dto\Response;

/**
 * Enveloppe générique d'une réponse paginée : { "data": [...], "meta": {...} }.
 *
 * @template T
 */
final class PaginatedResponse
{
    /**
     * @param list<T> $data
     */
    public function __construct(
        public readonly array $data,
        public readonly PaginationMeta $meta,
    ) {
    }

    /**
     * @param list<T> $data
     */
    public static function create(array $data, int $total, int $page, int $limit): self
    {
        return new self($data, PaginationMeta::create($total, $page, $limit));
    }
}
