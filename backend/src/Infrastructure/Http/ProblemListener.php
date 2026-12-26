<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\Task\VersionConflict;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\ErrorKind;
use Doctrine\DBAL\Exception\InvalidFieldNameException;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Doctrine\DBAL\Exception\RetryableException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;

/** All API errors in one format, RFC 9457. The code field is stable, the text is for reading. */
#[AsEventListener(event: KernelEvents::EXCEPTION)]
final readonly class ProblemListener
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        $error = $event->getThrowable();
        $headers = [];
        $extra = [];

        if ($error instanceof DomainError) {
            $status = match ($error->kind) {
                ErrorKind::Invalid => 422,
                ErrorKind::Forbidden => 403,
                ErrorKind::NotFound => 404,
                ErrorKind::Conflict => 409,
                ErrorKind::TooMany => 429,
            };
            [$code, $detail] = [$error->errorCode, $error->getMessage()];
            $headers = null === $error->retryAfter ? [] : ['Retry-After' => (string) $error->retryAfter];
        } elseif ($error instanceof VersionConflict) {
            [$status, $code, $detail] = [409, 'version_conflict', $error->getMessage()];
            $extra = ['current' => View::task($error->current)];
        } elseif ($error instanceof UniqueConstraintViolationException) {
            [$status, $code, $detail] = [409, 'conflict', 'Someone has just created the same thing. Read the current state and try again.'];
        } elseif ($error instanceof TableNotFoundException || $error instanceof InvalidFieldNameException) {
            $this->logger->critical($error->getMessage(), ['exception' => $error]);
            [$status, $code, $detail] = [503, 'update_not_finished', 'The files of Vatra are newer than its database. Whoever runs the server has to restart it, that finishes the update.'];
        } elseif ($error instanceof RetryableException) {
            [$status, $code, $detail] = [503, 'busy', 'The database is busy. Nothing was changed, repeat the request.'];
            $headers = ['Retry-After' => '1'];
        } elseif ($error instanceof NotFoundHttpException && $error->getPrevious() instanceof ResourceNotFoundException) {
            // Not the same as "not_found": here the address itself is wrong, whoever asks.
            [$status, $code, $detail] = [404, 'unknown_path', \sprintf('This API has no path %s. All paths are listed in the index.', $event->getRequest()->getPathInfo())];
            $extra = ['index' => View::API];
        } elseif ($error instanceof HttpExceptionInterface) {
            $status = $error->getStatusCode();
            $headers = $error->getHeaders();
            $code = match ($status) {
                401 => 'unauthorized',
                403 => 'forbidden',
                404 => 'not_found',
                405 => 'method_not_allowed',
                409 => 'conflict',
                429 => 'too_many_requests',
                default => $status >= 500 ? 'internal_error' : 'bad_request',
            };
            $detail = $error->getMessage();
        } else {
            // Details of an unexpected error stay in the log and are never sent out.
            $this->logger->critical($error->getMessage(), ['exception' => $error]);
            [$status, $code, $detail] = [500, 'internal_error', 'Internal error, see the server log for details.'];
        }

        $event->setResponse(new ApiResponse([
            'title' => Response::$statusTexts[$status] ?? 'Error',
            'status' => $status,
            'code' => $code,
            'detail' => $detail,
        ] + $extra, $status, ['Content-Type' => 'application/problem+json'] + $headers));
    }
}
