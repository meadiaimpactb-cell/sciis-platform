<?php

declare(strict_types=1);

namespace App\Support;

use App\Services\NotificationTemplateService;
use Illuminate\Contracts\Translation\Loader;
use Illuminate\Support\Arr;

/**
 * NTF-01 — wraps the file loader and lays what the council wrote over `notifications` (the texts of the
 * messages) and the files that hold names of statuses and types (`enums`, `calls`, `listings`: App\Support\PlatformNames). Every
 * other group is passed through untouched.
 */
class TemplateOverrideLoader implements Loader
{
    public function __construct(private readonly Loader $inner, private readonly \Closure $templates) {}

    public function load($locale, $group, $namespace = null)
    {
        $lines = $this->inner->load($locale, $group, $namespace);

        if ($namespace !== null && $namespace !== '*') {
            return $lines;
        }

        if (in_array($group, PlatformNames::files(), true)) {
            foreach (PlatformNames::overrides($locale, $group) as $key => $value) {
                if (Arr::has($lines, $key)) {
                    Arr::set($lines, $key, $value);
                }
            }

            return $lines;
        }

        if ($group !== NotificationTemplateService::GROUP) {
            return $lines;
        }

        /** @var NotificationTemplateService $service */
        $service = ($this->templates)();
        foreach ($service->overrides($locale) as $key => $value) {
            Arr::set($lines, $key, $value);
        }

        return $lines;
    }

    public function addNamespace($namespace, $hint)
    {
        $this->inner->addNamespace($namespace, $hint);
    }

    public function addJsonPath($path)
    {
        $this->inner->addJsonPath($path);
    }

    public function namespaces()
    {
        return $this->inner->namespaces();
    }

    /** @param  array<int, mixed>  $arguments */
    public function __call(string $method, array $arguments): mixed
    {
        return $this->inner->{$method}(...$arguments);
    }
}
