<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Application\Access\Authenticate;
use App\Application\Access\Limits;
use App\Domain\Access\AccessToken;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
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
    public const string TOKEN_HASH = '_token_hash';

    /** For _public: a token is not required, but if there is one, it must be valid. */
    public const string OPTIONAL = 'optional';

    public function __construct(private Authenticate $authenticate, private Limits $limits)
    {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $public = $request->attributes->get('_public');
        if (!$event->isMainRequest() || true === $public || (self::OPTIONAL === $public && !$request->headers->has('Authorization'))) {
            return;
        }

        $header = $request->headers->get('Authorization', '');
        $actor = 1 === preg_match('/^Bearer\s+(\S+)$/iD', $header, $m) ? ($this->authenticate)($m[1]) : null;
        if (null === $actor) {
            throw new UnauthorizedHttpException('Bearer', 'A valid token is required in the Authorization: Bearer <token> header.');
        }

        $wait = $this->limits->take($actor);
        if ($wait > 0) {
            throw new TooManyRequestsHttpException($wait, \sprintf('You may send %d requests per minute. Nothing was done, wait %d s.', $this->limits->perMinute($actor), $wait));
        }

        $request->attributes->set(self::ACTOR, $actor);
        $request->attributes->set(self::TOKEN_HASH, AccessToken::hash($m[1]));
    }
}
