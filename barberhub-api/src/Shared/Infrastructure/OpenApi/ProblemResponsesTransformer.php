<?php

declare(strict_types=1);

namespace Src\Shared\Infrastructure\OpenApi;

use Dedoc\Scramble\Contracts\DocumentTransformer;
use Dedoc\Scramble\OpenApiContext;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\Operation;
use Dedoc\Scramble\Support\Generator\Parameter;
use Dedoc\Scramble\Support\Generator\Reference;
use Dedoc\Scramble\Support\Generator\Response;
use Dedoc\Scramble\Support\Generator\Schema;
use Dedoc\Scramble\Support\Generator\Types\ArrayType;
use Dedoc\Scramble\Support\Generator\Types\IntegerType;
use Dedoc\Scramble\Support\Generator\Types\ObjectType;
use Dedoc\Scramble\Support\Generator\Types\StringType;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Routing\Router;
use Src\Shared\Infrastructure\Http\Problem\ProblemDetailsRenderer;
use Src\Shared\Infrastructure\Http\Problem\ProblemType;
use Src\Shared\Infrastructure\Tenancy\ScopeRequestToBarbershop;

final readonly class ProblemResponsesTransformer implements DocumentTransformer
{
    /** The route that opens a barbershop by its public link has no `{barberia}`, so it has no middleware to tell it, but it answers the block too (RF-59). */
    private const string LINK_OPERATION = 'catalog.barbershops.show-by-link';

    /** The name of the response of the block of the public link, which also carries the name and the city of the barbershop. */
    private const string LINK_RESPONSE = 'BarbershopBlockedByLink';

    /** Operations whose own rule answers a 409 `conflicto` the code cannot show: the owner of the new barbershop is a platform operator (PL-01, ADR 0017). */
    private const array CONFLICT_OPERATIONS = ['catalog.barbershops.store'];

    /** Document the problem responses every operation can answer. */
    public function handle(OpenApi $document, OpenApiContext $context): void
    {
        $document->components->responses = [];

        $unauthenticated = $this->register($document, ProblemType::Unauthenticated, $this->problemSchema());
        $notFound = $this->register($document, ProblemType::NotFound, $this->problemSchema());
        $forbidden = $this->register($document, ProblemType::Forbidden, $this->problemSchema());

        $blocked = $this->register($document, ProblemType::BarbershopBlocked, $this->problemSchema());
        // The public link is the only route whose block names the barbershop: it brings its name and city, the data the link always showed (RF-59, PL-08).
        $blockedByLink = $this->register($document, ProblemType::BarbershopBlocked, $this->problemSchema()
            ->addProperty('nombre', new StringType)
            ->addProperty('ciudad', new StringType)
            ->setRequired(['type', 'title', 'status', 'detail', 'instance', 'nombre', 'ciudad']), self::LINK_RESPONSE);
        $conflict = $this->register($document, ProblemType::Conflict, $this->problemSchema());

        $invalidData = $this->register($document, ProblemType::InvalidData, $this->problemSchema()->addProperty(
            'errores',
            new ObjectType()->additionalProperties(new ArrayType()->setItems(new StringType)),
        ));

        foreach ($document->paths as $path) {
            foreach ($path->operations as $operation) {
                $requiresToken = array_any($operation->responses ?? [], $this->isAuthenticationFailure(...));
                $operation->responses = array_filter($operation->responses ?? [], $this->isSuccessful(...));

                if ($requiresToken) {
                    $operation->addResponse($unauthenticated);
                }

                if ($operation->hasExtensionProperty('abilities')) {
                    $operation->addResponse($forbidden);
                }

                if ($operation->requestBodyObject !== null) {
                    $operation->addResponse($invalidData);
                }

                if ($this->answersBarbershopBlocked($operation)) {
                    $operation->addResponse($operation->operationId === self::LINK_OPERATION ? $blockedByLink : $blocked);
                }

                if (in_array($operation->operationId, self::CONFLICT_OPERATIONS, true)) {
                    $operation->addResponse($conflict);
                }

                if ($this->markPathParametersAsUuid($operation)) {
                    $operation->addResponse($notFound);
                }
            }
        }
    }

    /**
     * Tell whether the operation can answer `barberia-bloqueada`: the route has the middleware of the barbershop and does not declare `always`, or it is
     * the public link. The route is found by the name the operation takes as its identifier.
     */
    private function answersBarbershopBlocked(Operation $operation): bool
    {
        if ($operation->operationId === self::LINK_OPERATION) {
            return true;
        }

        $route = $operation->operationId === null ? null : app(Router::class)->getRoutes()->getByName($operation->operationId);

        if ($route === null) {
            return false;
        }

        foreach (app(Router::class)->gatherRouteMiddleware($route) as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, ScopeRequestToBarbershop::class)) {
                return ! str_ends_with($middleware, ',always');
            }
        }

        return false;
    }

    /** Add a reusable problem response to the document components. */
    private function register(OpenApi $document, ProblemType $type, ObjectType $schema, ?string $name = null): Reference
    {
        $response = Response::make($type->status())
            ->setDescription(__("problems.{$type->value}.title"))
            ->setContent(ProblemDetailsRenderer::CONTENT_TYPE, Schema::fromType($schema));

        return $document->components->add(
            new Reference('responses', $name ?? $type->name, $document->components),
            $response,
        );
    }

    /** Describe the members shared by every problem document. */
    private function problemSchema(): ObjectType
    {
        return new ObjectType()
            ->addProperty('type', new StringType()->format('uri'))
            ->addProperty('title', new StringType)
            ->addProperty('status', new IntegerType)
            ->addProperty('detail', new StringType)
            ->addProperty('instance', new StringType()->format('uri'))
            ->setRequired(['type', 'title', 'status', 'detail', 'instance']);
    }

    /** Tell whether Scramble inferred the failure of the authentication middleware. */
    private function isAuthenticationFailure(Response|Reference $response): bool
    {
        return $response instanceof Reference && ltrim($response->fullName, '\\') === AuthenticationException::class;
    }

    /** Keep only the success responses inferred from the code. */
    private function isSuccessful(Response|Reference $response): bool
    {
        return $response instanceof Response && (int) $response->code < 400;
    }

    /** Flag path identifiers as UUIDs and tell whether the operation has any. */
    private function markPathParametersAsUuid(Operation $operation): bool
    {
        $pathParameters = array_filter(
            $operation->parameters,
            fn (Parameter|Reference $parameter): bool => $parameter instanceof Parameter && $parameter->in === 'path',
        );

        foreach ($pathParameters as $parameter) {
            // The public link is a readable slug, the only path identifier that is not a UUID.
            if ($parameter->name !== 'enlace') {
                $parameter->schema?->type->format('uuid');
            }
        }

        return $pathParameters !== [];
    }
}
