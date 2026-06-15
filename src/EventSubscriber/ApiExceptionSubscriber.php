<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Accounting\Exception\InvoiceNotValidatedException;
use App\Http\Problem\ProblemDetails;
use App\Service\Exception\SupplierNotFoundException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Convertit toute exception survenant sous /api en réponse RFC 7807
 * (Content-Type: application/problem+json), avec un mapping explicite des
 * exceptions métier vers les statuts HTTP appropriés.
 */
final class ApiExceptionSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly Security $security,
        #[Autowire('%kernel.debug%')]
        private readonly bool $debug = false,
    ) {
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function getSubscribedEvents(): array
    {
        // Priorité élevée pour passer avant l'ErrorListener par défaut de Symfony.
        return [KernelEvents::EXCEPTION => ['onKernelException', 64]];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        $request = $event->getRequest();
        if (!str_starts_with($request->getPathInfo(), '/api')) {
            return;
        }

        $event->setResponse($this->toProblem($event->getThrowable())->toResponse());
    }

    private function toProblem(\Throwable $e): ProblemDetails
    {
        // 1. Échec de validation (DTO) — y compris erreurs de dénormalisation
        //    collectées par MapRequestPayload / MapQueryString.
        $validation = $this->extractValidationFailure($e);
        if (null !== $validation) {
            return new ProblemDetails(
                Response::HTTP_UNPROCESSABLE_ENTITY,
                'validation-failed',
                'Validation Failed',
                'Les données soumises contiennent des erreurs de validation.',
                $this->buildViolations($validation),
            );
        }

        // 2a. Authentification requise mais absente / invalide → 401.
        if ($e instanceof AuthenticationException
            || ($e instanceof AccessDeniedException && null === $this->security->getUser())
        ) {
            return new ProblemDetails(
                Response::HTTP_UNAUTHORIZED,
                'unauthorized',
                'Unauthorized',
                'Authentification requise pour accéder à cette ressource.',
            );
        }

        // 2b. Utilisateur authentifié mais non autorisé (isolation cabinet) → 403.
        if ($e instanceof AccessDeniedException) {
            return new ProblemDetails(
                Response::HTTP_FORBIDDEN,
                'forbidden',
                'Forbidden',
                "Vous n'êtes pas autorisé à accéder à cette ressource.",
            );
        }

        // 3. Ressource introuvable.
        if ($e instanceof SupplierNotFoundException) {
            return new ProblemDetails(Response::HTTP_NOT_FOUND, 'not-found', 'Not Found', $e->getMessage());
        }

        // 4. Conflit d'état métier (transition interdite, écritures déséquilibrées,
        //    facture non validée) ou contrainte d'unicité (numéro de facture).
        if ($e instanceof InvoiceNotValidatedException || $e instanceof \DomainException) {
            return new ProblemDetails(Response::HTTP_CONFLICT, 'conflict', 'Conflict', $e->getMessage());
        }

        if ($e instanceof UniqueConstraintViolationException) {
            return new ProblemDetails(
                Response::HTTP_CONFLICT,
                'conflict',
                'Conflict',
                'Une ressource avec ces identifiants existe déjà (numéro de facture en doublon ?).',
            );
        }

        // 5. Exceptions HTTP natives (404 MapEntity, 400 JSON invalide, 405…).
        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();

            return new ProblemDetails(
                $status,
                $this->slugForStatus($status),
                Response::$statusTexts[$status] ?? 'Error',
                $e->getMessage() ?: (Response::$statusTexts[$status] ?? 'Error'),
            );
        }

        // 6. Erreur inattendue → 500 (on journalise, on ne fuit pas le détail).
        $this->logger->error('Unhandled API exception', ['exception' => $e]);

        return new ProblemDetails(
            Response::HTTP_INTERNAL_SERVER_ERROR,
            'internal-error',
            'Internal Server Error',
            $this->debug ? $e->getMessage() : 'Une erreur interne est survenue.',
        );
    }

    private function extractValidationFailure(\Throwable $e): ?ValidationFailedException
    {
        if ($e instanceof ValidationFailedException) {
            return $e;
        }

        $previous = $e->getPrevious();

        return $previous instanceof ValidationFailedException ? $previous : null;
    }

    /**
     * @return list<array{field: string, message: string}>
     */
    private function buildViolations(ValidationFailedException $e): array
    {
        $violations = [];
        foreach ($e->getViolations() as $violation) {
            $violations[] = [
                'field' => $this->toSnakeCase($violation->getPropertyPath()),
                'message' => (string) $violation->getMessage(),
            ];
        }

        return $violations;
    }

    /**
     * Convertit un chemin de propriété camelCase en snake_case en préservant les
     * segments de tableau : « lines[0].vatRate » → « lines[0].vat_rate ».
     */
    private function toSnakeCase(string $path): string
    {
        $snake = preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', '_', $path);

        return strtolower($snake ?? $path);
    }

    private function slugForStatus(int $status): string
    {
        return match ($status) {
            Response::HTTP_BAD_REQUEST => 'bad-request',
            Response::HTTP_UNAUTHORIZED => 'unauthorized',
            Response::HTTP_FORBIDDEN => 'forbidden',
            Response::HTTP_NOT_FOUND => 'not-found',
            Response::HTTP_METHOD_NOT_ALLOWED => 'method-not-allowed',
            Response::HTTP_CONFLICT => 'conflict',
            Response::HTTP_UNPROCESSABLE_ENTITY => 'validation-failed',
            default => $status >= 500 ? 'internal-error' : 'error',
        };
    }
}
