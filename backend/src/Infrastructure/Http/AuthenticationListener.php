<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\Access\Authenticate;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Everything is closed unless opened explicitly: a new route without _public requires a token.
 * Runs after the router (priority 32), so the flag is already known.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 16)]
final readonly class AuthenticationListener
{
    public const string ACTOR = '_actor';

    public function __construct(private Authenticate $authenticate)
    {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || true === $request->attributes->get('_public')) {
            return;
        }

        $header = $request->headers->get('Authorization', '');
        $actor = 1 === preg_match('/^Bearer\s+(\S+)$/iD', $header, $m) ? ($this->authenticate)($m[1]) : null;
        if (null === $actor) {
            throw new UnauthorizedHttpException('Bearer', 'A valid token is required in the Authorization: Bearer <token> header.');
        }

        $request->attributes->set(self::ACTOR, $actor);
    }
}
