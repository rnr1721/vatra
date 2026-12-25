<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Domain\Actor\Actor;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/** Gives the authenticated actor to any controller that asks for an Actor. */
#[AsTaggedItem(priority: 150)]
final class ActorResolver implements ValueResolverInterface
{
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        if (Actor::class === $argument->getType()) {
            yield $request->attributes->get(AuthenticationListener::ACTOR);
        }
    }
}
