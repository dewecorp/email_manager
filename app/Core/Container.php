<?php

declare(strict_types=1);

namespace App\Core;

use Closure;
use ReflectionFunction;
use ReflectionMethod;
use ReflectionNamedType;

final class Container
{
    /** @var array<string, callable> */
    private array $bindings = [];

    /** @var array<string, object> */
    private array $instances = [];

    public function singleton(string $id, callable $factory): void
    {
        $this->bindings[$id] = $factory;
    }

    public function instance(string $id, object $instance): void
    {
        $this->instances[$id] = $instance;
    }

    public function has(string $id): bool
    {
        return isset($this->instances[$id]) || isset($this->bindings[$id]);
    }

    public function get(string $id): object
    {
        if (isset($this->instances[$id])) {
            return $this->instances[$id];
        }

        if (isset($this->bindings[$id])) {
            return $this->instances[$id] = ($this->bindings[$id])($this);
        }

        return $this->instances[$id] = $this->build($id);
    }

    /**
     * @param callable|array{0: class-string, 1: string} $handler
     * @param array<string, mixed> $parameters
     */
    public function call(callable|array $handler, array $parameters = []): mixed
    {
        if (is_array($handler)) {
            $target = $this->get($handler[0]);
            $reflection = new ReflectionMethod($target, $handler[1]);
        } elseif ($handler instanceof Closure) {
            $target = $handler;
            $reflection = new ReflectionFunction($handler);
        } else {
            $target = null;
            $reflection = new ReflectionFunction(Closure::fromCallable($handler));
        }

        $arguments = [];
        foreach ($reflection->getParameters() as $parameter) {
            $name = $parameter->getName();
            $type = $parameter->getType();

            if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                $arguments[] = $this->get($type->getName());
                continue;
            }

            if (array_key_exists($name, $parameters)) {
                $arguments[] = $parameters[$name];
                continue;
            }

            if ($parameter->isDefaultValueAvailable()) {
                $arguments[] = $parameter->getDefaultValue();
                continue;
            }

            $arguments[] = null;
        }

        if ($reflection instanceof ReflectionMethod) {
            return $reflection->invokeArgs($target, $arguments);
        }

        /** @var ReflectionFunction $reflection */
        return $reflection->invokeArgs($arguments);
    }

    private function build(string $class): object
    {
        $reflection = new \ReflectionClass($class);
        $constructor = $reflection->getConstructor();

        if ($constructor === null) {
            return new $class();
        }

        $arguments = [];
        foreach ($constructor->getParameters() as $parameter) {
            $type = $parameter->getType();

            if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                $arguments[] = $this->get($type->getName());
                continue;
            }

            if ($parameter->isDefaultValueAvailable()) {
                $arguments[] = $parameter->getDefaultValue();
                continue;
            }

            $arguments[] = null;
        }

        return $reflection->newInstanceArgs($arguments);
    }
}
