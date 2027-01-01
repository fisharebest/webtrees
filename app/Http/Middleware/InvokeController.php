<?php

/**
 * webtrees: online genealogy
 * Copyright (C) 2026 webtrees development team
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

declare(strict_types=1);

namespace Fisharebest\Webtrees\Http\Middleware;

use Fisharebest\Webtrees\Contracts\UserInterface;
use Fisharebest\Webtrees\Enums\HttpStatusCode;
use Fisharebest\Webtrees\GedcomRecord;
use Fisharebest\Webtrees\Http\Exceptions\HttpBadRequestException;
use Fisharebest\Webtrees\Http\Parameters\AbstractRequestParameters;
use Fisharebest\Webtrees\Http\Parameters\RequestAttributes;
use Fisharebest\Webtrees\Http\Parameters\RequestBody;
use Fisharebest\Webtrees\Http\Parameters\RequestQuery;
use Fisharebest\Webtrees\Http\Routing\ParameterResolverInterface;
use Fisharebest\Webtrees\Http\Routing\Route;
use Fisharebest\Webtrees\Http\ScalarConverter;
use Fisharebest\Webtrees\Module\ModuleThemeInterface;
use Fisharebest\Webtrees\Registry;
use Fisharebest\Webtrees\Tree;
use LogicException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;

use function is_a;
use function method_exists;
use function sprintf;
use function strtolower;

class InvokeController implements MiddlewareInterface
{
    private const array ATTRIBUTE_TYPES = [
        'base_url' => UriInterface::class,
        'route'    => Route::class,
        'theme'    => ModuleThemeInterface::class,
        'user'     => UserInterface::class,
    ];

    public function __construct(
        private readonly ParameterResolverInterface $parameter_resolver,
        private readonly ScalarConverter $scalar_converter,
    ) {
    }

    /**
     * Check the entire signature before considering request values or defaults.
     *
     * @return list<array{ReflectionParameter, ReflectionNamedType}>
     */
    public function controllerParameters(ReflectionMethod $method): array
    {
        $parameters = [];
        $has_tree   = false;

        foreach ($method->getParameters() as $parameter) {
            $name = $parameter->getName();
            $type = $parameter->getType();

            if (!$type instanceof ReflectionNamedType) {
                throw new LogicException(sprintf('%s::%s(): $%s requires a single named type.', $method->class, $method->name, $name));
            }

            $type_name = $type->getName();
            if (
                $type_name !== ServerRequestInterface::class &&
                $type_name !== 'array' &&
                $type_name !== (self::ATTRIBUTE_TYPES[$name] ?? null) &&
                !$this->parameter_resolver->supports($type_name)
            ) {
                throw new LogicException(sprintf('%s::%s(): unsupported type %s for $%s.', $method->class, $method->name, $type_name, $name));
            }

            if (!$has_tree && is_a($type_name, GedcomRecord::class, true)) {
                throw new LogicException(sprintf('%s::%s(): $%s requires a preceding Tree parameter.', $method->class, $method->name, $name));
            }

            $has_tree     = $has_tree || is_a($type_name, Tree::class, true);
            $parameters[] = [$parameter, $type];
        }

        return $parameters;
    }

    private function missingParameter(ReflectionParameter $parameter, ReflectionNamedType $type): mixed
    {
        if ($parameter->isDefaultValueAvailable()) {
            return $parameter->getDefaultValue();
        }

        if ($type->allowsNull()) {
            return null;
        }

        throw new HttpBadRequestException(sprintf('The parameter "%s" is missing.', $parameter->getName()));
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $attributes = new RequestAttributes($request);
        $route      = $attributes->route();
        $controller = Registry::container()->get($route->controller);
        $verb       = strtolower($request->getMethod());

        // Determine which method to call
        if ($controller instanceof RequestHandlerInterface) {
            return $controller->handle($request);
        }

        if (method_exists($controller, $verb)) {
            $method     = new ReflectionMethod($controller, $verb);
            $parameters = $this->resolveParameters($method, $request, $attributes);

            return $method->invoke($controller, ...$parameters);
        }

        // This method is not allowed.
        $allowed_verbs = [];

        foreach (['GET', 'POST', 'PUT', 'PATCH', 'DELETE'] as $allowed_verb) {
            if (method_exists($controller, strtolower($allowed_verb))) {
                $allowed_verbs[] = $allowed_verb;
            }
        }

        return Registry::responseFactory()->response(
            '',
            HttpStatusCode::MethodNotAllowed,
            ['Allow' => implode(', ', $allowed_verbs)],
        );
    }

    /** @param array<string,mixed> $context */
    private function resolveParameter(
        ReflectionParameter $parameter,
        ReflectionNamedType $type,
        array $context,
        AbstractRequestParameters ...$sources,
    ): mixed {
        $type_name = $type->getName();
        $name      = $parameter->getName();

        foreach ($sources as $source) {
            if (!$source->has($name)) {
                continue;
            }

            if ($type_name === 'array') {
                return $source->array($name);
            }

            $value = $source->string($name);
            if ($value === '' && $type->allowsNull() && !$this->scalar_converter->acceptsEmptyString($type_name)) {
                return null;
            }

            return $this->parameter_resolver->deserialize($value, $type_name, $context);
        }

        return $this->missingParameter($parameter, $type);
    }

    /** @return list<mixed> */
    private function resolveParameters(ReflectionMethod $method, ServerRequestInterface $request, RequestAttributes $attributes): array
    {
        $resolver_context = ['base_url' => $request->getAttribute('base_url'), 'tree' => null];
        $parameters       = [];
        $body             = new RequestBody($request);
        $query            = new RequestQuery($request);

        foreach ($this->controllerParameters($method) as [$parameter, $type]) {
            $name      = $parameter->getName();
            $type_name = $type->getName();

            if ($type_name === (self::ATTRIBUTE_TYPES[$name] ?? null) && !$attributes->has($name)) {
                $parameters[] = $this->missingParameter($parameter, $type);
                continue;
            }

            // A tree may be supplied by the router or selected by name in a form or query.
            $resolved = match (true) {
                $type_name === ServerRequestInterface::class => $request,
                $type_name === UriInterface::class => $attributes->baseUrl(),
                $type_name === Route::class => $attributes->route(),
                $type_name === ModuleThemeInterface::class => $attributes->theme(),
                $type_name === UserInterface::class => $attributes->user(),
                $type_name === Tree::class && $name === 'tree' && $attributes->has($name) => $attributes->tree(),
                default => $this->resolveParameter($parameter, $type, $resolver_context, $attributes, $body, $query),
            };

            if ($resolved instanceof Tree) {
                $resolver_context['tree'] = $resolved;
            }

            $parameters[] = $resolved;
        }

        return $parameters;
    }
}
