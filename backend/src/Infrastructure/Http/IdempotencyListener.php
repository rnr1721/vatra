<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Domain\Actor\Actor;
use App\Domain\Shared\DomainError;
use App\Infrastructure\Persistence\IdempotencyKeys;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * A change sent with the header Idempotency-Key happens once, however many times it is sent.
 * The key is saved in the same transaction as the change, so a crash cannot leave one without the other.
 * Refused requests are not remembered: they have changed nothing and may be tried again.
 */
#[AsEventListener(event: KernelEvents::CONTROLLER_ARGUMENTS)]
final readonly class IdempotencyListener
{
    public const string HEADER = 'Idempotency-Key';

    /** Route default with the name of a field that is shown only once and must never be stored. */
    public const string SECRET = '_secret';
    /** Route default: the body is a file and may be large. */
    public const string FILE = '_file';

    public function __construct(private IdempotencyKeys $keys)
    {
    }

    public function __invoke(ControllerArgumentsEvent $event): void
    {
        $request = $event->getRequest();
        $key = $request->headers->get(self::HEADER);
        $actor = $request->attributes->get(AuthenticationListener::ACTOR);
        if (null === $key || $request->isMethodSafe() || !$actor instanceof Actor) {
            return;
        }
        if (1 !== preg_match('/^[\x21-\x7E]{1,200}$/D', $key)) {
            throw new DomainError('invalid_idempotency_key', 'The Idempotency-Key must be 1 to 200 printable ASCII characters without spaces.');
        }

        $controller = $event->getController();
        $hash = hash('sha256', $request->getMethod()."\n".$request->getRequestUri()."\n".($request->attributes->get(self::FILE) ? self::digest($request) : $request->getContent()));
        $secret = $request->attributes->get(self::SECRET);
        $event->setController(fn (mixed ...$arguments): Response => $this->keys->once(
            $actor->id(),
            $key,
            $hash,
            static fn (): Response => $controller(...$arguments),
            static fn (Response $response): ?string => self::storable($response, $secret),
        ));
    }

    /** A file is read piece by piece and never held in memory whole. */
    private static function digest(Request $request): string
    {
        $hash = hash_init('sha256');
        hash_update_stream($hash, $request->getContent(true));

        return hash_final($hash);
    }

    private static function storable(Response $response, ?string $secret): ?string
    {
        $body = (string) $response->getContent();
        if ('' === $body) {
            return null;
        }
        if (null !== $secret) {
            $data = json_decode($body, true, flags: \JSON_THROW_ON_ERROR);
            $data[$secret] = null;
            $body = (string) (new ApiResponse($data))->getContent();
        }

        return $body;
    }
}
