<?php

namespace App\Services\Web;

use Illuminate\Contracts\Http\Kernel as HttpKernelContract;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request as RequestFacade;
use ReflectionProperty;
use Symfony\Component\HttpFoundation\Response;

class InternalApi
{
    /**
     * Dispatch the existing JSON API in-process so the public site does not
     * need to call itself over HTTP or require a separately hosted API.
     */
    public function request(string $method, string $path, array $data = [], array $files = []): array
    {
        $response = $this->dispatch($method, $path, $data, $files);
        $payload = json_decode((string) $response->getContent(), true);

        return [
            'ok' => $response->isSuccessful(),
            'status' => $response->getStatusCode(),
            'data' => is_array($payload) ? $payload : [],
        ];
    }

    public function response(string $method, string $path, array $data = [], array $files = []): Response
    {
        return $this->dispatch($method, $path, $data, $files);
    }

    private function dispatch(string $method, string $path, array $data = [], array $files = []): Response
    {
        $url = rtrim((string) config('matrimony.api_url'), '/').'/'.ltrim($path, '/');
        $request = Request::create($url, strtoupper($method), $data, [], $files, [
            'HTTP_ACCEPT' => 'application/json',
            'REMOTE_ADDR' => request()->ip() ?: '127.0.0.1',
        ]);
        $request->headers->set('Accept', 'application/json');
        $request->headers->set('X-Matrimony-Brand', config('matrimony.brand'));

        if ($token = session('matrimony.member_token')) {
            $request->headers->set('Authorization', 'Bearer '.$token);
        }

        $outerRequest = app('request');
        $outerRoute = $outerRequest->route();
        $router = clone app('router');
        $kernel = clone app(HttpKernelContract::class);
        (new ReflectionProperty($kernel, 'router'))->setValue($kernel, $router);

        Auth::forgetGuards();
        try {
            return $kernel->handle($request);
        } finally {
            app()->instance('request', $outerRequest);
            RequestFacade::clearResolvedInstance();
            if ($outerRoute instanceof RoutingRoute) {
                app()->instance(RoutingRoute::class, $outerRoute);
            }
            Auth::forgetGuards();
        }
    }

    public function get(string $path, array $query = []): array
    {
        return $this->request('GET', $path, $query);
    }
}
