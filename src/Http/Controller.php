<?php

declare(strict_types=1);

namespace RainbowDrive\Http;

abstract class Controller
{
    final public function __construct(protected ApplicationContext $ctx)
    {
    }

    abstract public function handle(): Response;

    final public static function run(): never
    {
        $controller = new static(ApplicationContext::fromRuntime());
        $controller->handle()->send();
    }
}
