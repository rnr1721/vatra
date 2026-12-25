<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Domain\Shared\DomainError;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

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

        if ($error instanceof DomainError) {
            [$status, $code, $detail] = [422, $error->errorCode, $error->getMessage()];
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
        ], $status, ['Content-Type' => 'application/problem+json'] + $headers));
    }
}
