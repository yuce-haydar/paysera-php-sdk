<?php

declare(strict_types=1);

namespace Illuminate\Contracts\Foundation {
    interface Application
    {
        /**
         * @param \Closure(mixed): mixed $concrete
         */
        public function singleton(string $abstract, \Closure $concrete): void;

        public function alias(string $abstract, string $alias): void;

        public function runningInConsole(): bool;
    }
}

namespace Illuminate\Support {
    abstract class ServiceProvider
    {
        /** @var \Illuminate\Contracts\Foundation\Application */
        public $app;

        protected function mergeConfigFrom(string $path, string $key): void
        {
        }

        /**
         * @param array<string, string> $paths
         */
        protected function publishes(array $paths, ?string $groups = null): void
        {
        }
    }
}

namespace Illuminate\Support\Facades {
    abstract class Facade
    {
        protected static function getFacadeAccessor(): string
        {
            return '';
        }
    }
}

namespace {
    function config_path(string $path = ''): string
    {
        return $path;
    }
}
