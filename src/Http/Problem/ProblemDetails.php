<?php

declare(strict_types=1);

namespace App\Http\Problem;

use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Représentation d'une erreur au format RFC 7807 (Problem Details for HTTP APIs).
 *
 * @see https://www.rfc-editor.org/rfc/rfc7807
 */
final class ProblemDetails
{
    public const CONTENT_TYPE = 'application/problem+json';

    private const BASE_TYPE = 'https://ingeneo.eu/errors/';

    /**
     * @param list<array{field: string, message: string}> $violations
     */
    public function __construct(
        public readonly int $status,
        public readonly string $typeSlug,
        public readonly string $title,
        public readonly string $detail,
        public readonly array $violations = [],
    ) {
    }

    public function toResponse(): JsonResponse
    {
        $body = [
            'type' => self::BASE_TYPE.$this->typeSlug,
            'title' => $this->title,
            'status' => $this->status,
            'detail' => $this->detail,
        ];

        if ([] !== $this->violations) {
            $body['violations'] = $this->violations;
        }

        return new JsonResponse($body, $this->status, ['Content-Type' => self::CONTENT_TYPE]);
    }
}
