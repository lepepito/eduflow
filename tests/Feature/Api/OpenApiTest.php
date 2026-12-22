<?php

use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

/** La description publiée doit rester celle de l'API réelle. */
beforeEach(fn () => $this->spec = File::json(base_path('docs/openapi.json')));

it('décrit chaque route de l\'API, et rien d\'autre', function () {
    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route) => str_starts_with($route->uri(), 'api/v1/') && $route->getName() !== 'api.openapi')
        ->flatMap(fn (RoutingRoute $route) => collect($route->methods())->reject(fn (string $m) => $m === 'HEAD')->map(fn (string $m) => $m.' '.substr($route->uri(), strlen('api/v1'))))
        ->sort()->values()->all();
    $documented = collect($this->spec['paths'])
        ->flatMap(fn (array $methods, string $path) => array_map(fn (string $m) => strtoupper($m).' '.$path, array_keys($methods)))
        ->sort()->values()->all();

    expect($documented)->toBe($routes);
});

it('dit quelles routes demandent un jeton', function () {
    foreach (Route::getRoutes()->getRoutes() as $route) {
        $path = substr($route->uri(), strlen('api/v1'));
        $operation = $this->spec['paths'][$path][strtolower($route->methods()[0])] ?? null;

        if ($operation !== null && str_starts_with($route->uri(), 'api/v1/')) {
            expect(isset($operation['security']))->toBe(! in_array('auth:sanctum', $route->gatherMiddleware(), true), "{$route->methods()[0]} {$path}");
        }
    }
});

it('ne contient aucune référence cassée', function () {
    array_walk_recursive($this->spec, function (mixed $value, string|int $key): void {
        if ($key === '$ref') {
            expect(data_get($this->spec, str_replace('/', '.', substr($value, 2))))->not->toBeNull($value);
        }
    });
});

it('se lit sur le site', function () {
    $this->get(route('docs.api'))->assertOk()->assertInertia(fn ($page) => $page->component('public/ApiDocs')->where('spec.openapi', '3.1.0'));
    $this->get('/api/v1/openapi.json')->assertOk()->assertHeader('Content-Type', 'application/json');
});
