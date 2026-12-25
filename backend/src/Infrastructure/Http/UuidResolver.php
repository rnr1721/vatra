<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Domain\Shared\DomainError;
use App\Domain\Shared\Uuid;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * Turns an id from the path into a Uuid. A malformed id cannot point to anything, so the answer is 404.
 * Runs before the standard resolver (priority 100), which would pass the string as it is.
 */
#[AsTaggedItem(priority: 150)]
final class UuidResolver implements ValueResolverInterface
{
    public function resolve(Request $request, ArgumentMetadata $argument): iterable
    {
        if (Uuid::class !== $argument->getType()) {
            return;
        }
        try {
            yield Uuid::fromString((string) $request->attributes->get($argument->getName()));
        } catch (DomainError) {
            throw DomainError::notFound(ucfirst($argument->getName()));
        }
    }
}
