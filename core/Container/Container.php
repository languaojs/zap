<?php
/**
 * Part of the Zap PHP Framework.
 */

namespace Zap\Core\Container;

use Psr\Container\ContainerInterface;

final class Container implements ContainerInterface
{
    private array $bindings = [];
    private array $instances = [];

    public function bind(string $id, callable|string|null $concrete = null, bool $shared = false): void
    {
        $this->bindings[$id] = ['concrete' => $concrete ?? $id, 'shared' => $shared];
        unset($this->instances[$id]);
    }

    public function singleton(string $id, callable|string|null $concrete = null): void
    {
        $this->bind($id, $concrete, true);
    }

    public function instance(string $id, object $instance): void
    {
        $this->instances[$id] = $instance;
    }

    public function get(string $id): mixed
    {
        if (array_key_exists($id, $this->instances)) {
            return $this->instances[$id];
        }

        $binding = $this->bindings[$id] ?? ['concrete' => $id, 'shared' => false];
        $concrete = $binding['concrete'];

        if (is_callable($concrete) && !is_string($concrete)) {
            $object = $concrete($this);
        } elseif (is_string($concrete)) {
            $object = $this->make($concrete);
        } else {
            throw new \RuntimeException("Invalid container binding for {$id}.");
        }

        if ($binding['shared']) {
            $this->instances[$id] = $object;
        }
        return $object;
    }

    public function has(string $id): bool
    {
        return isset($this->bindings[$id])
            || isset($this->instances[$id])
            || class_exists($id)
            || interface_exists($id);
    }

    public function hasBinding(string $id): bool
    {
        return isset($this->bindings[$id]);
    }

    public function hasInstance(string $id): bool
    {
        return array_key_exists($id, $this->instances);
    }

    public function make(string $class): object
    {
        if (!class_exists($class)) {
            throw new \RuntimeException("Cannot resolve {$class}: class does not exist.");
        }

        $reflection = new \ReflectionClass($class);
        if (!$reflection->isInstantiable()) {
            throw new \RuntimeException("Cannot resolve {$class}: class is not instantiable.");
        }

        $constructor = $reflection->getConstructor();
        if ($constructor === null) {
            return new $class();
        }

        $arguments = [];
        foreach ($constructor->getParameters() as $parameter) {
            $arguments[] = $this->resolveParameter($parameter);
        }
        return $reflection->newInstanceArgs($arguments);
    }

    public function resolveParameter(\ReflectionParameter $parameter): mixed
    {
        $type = $parameter->getType();
        if ($type instanceof \ReflectionUnionType) {
            $types = $type->getTypes();
            usort($types, function (\ReflectionNamedType $a, \ReflectionNamedType $b): int {
                $priority = fn (string $name): int => $this->hasInstance($name)
                    ? 0
                    : ($this->hasBinding($name) ? 1 : 2);

                return $priority($a->getName()) <=> $priority($b->getName());
            });

            foreach ($types as $candidate) {
                if ($candidate instanceof \ReflectionNamedType && !$candidate->isBuiltin()) {
                    $class = $candidate->getName();
                    if ($this->hasInstance($class) || $this->hasBinding($class)) {
                        return $this->get($class);
                    }
                }
            }

            if ($parameter->isDefaultValueAvailable()) {
                return $parameter->getDefaultValue();
            }
            if ($parameter->allowsNull()) {
                return null;
            }

            throw new \RuntimeException(sprintf(
                'Cannot resolve parameter $%s for %s.',
                $parameter->getName(),
                $parameter->getDeclaringClass()?->getName() ?? 'callable'
            ));
        }

        if ($type instanceof \ReflectionNamedType && !$type->isBuiltin()) {
            $class = $type->getName();
            if (
                $class === self::class
                || $class === ContainerInterface::class
                || class_exists($class)
                || interface_exists($class) && (isset($this->bindings[$class]) || isset($this->instances[$class]))
            ) {
                return in_array($class, [self::class, ContainerInterface::class], true) ? $this : $this->get($class);
            }
        }

        if ($parameter->isDefaultValueAvailable()) {
            return $parameter->getDefaultValue();
        }
        if ($parameter->allowsNull()) {
            return null;
        }

        throw new \RuntimeException(sprintf(
            'Cannot resolve parameter $%s for %s.',
            $parameter->getName(),
            $parameter->getDeclaringClass()?->getName() ?? 'callable'
        ));
    }
}
