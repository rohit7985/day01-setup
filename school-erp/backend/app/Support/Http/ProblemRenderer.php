<?php

declare(strict_types=1);

namespace App\Support\Http;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** Renders every API error as application/problem+json, without leaking internals. */
final class ProblemRenderer
{
    public function __invoke(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null;
        }

        [$code, $status, $params, $headers, $errors] = match (true) {
            $e instanceof ProblemException => [$e->problem, $e->status, $e->params, $e->headers, $e->errors],
            $e instanceof ValidationException => ['validation', 422, [], [], $e->errors()],
            $e instanceof AuthenticationException => ['unauthenticated', 401, [], [], []],
            $e instanceof AuthorizationException => ['forbidden', 403, [], [], []],
            $e instanceof ModelNotFoundException => ['not-found', 404, [], [], []],
            $e instanceof HttpExceptionInterface => [
                match ($e->getStatusCode()) {
                    400 => 'bad-request', 401 => 'unauthenticated', 403 => 'forbidden', 404 => 'not-found',
                    405 => 'method-not-allowed', 409 => 'conflict', 413 => 'payload-too-large',
                    429 => 'rate-limit', 503 => 'maintenance',
                    default => $e->getStatusCode() >= 500 ? 'server-error' : 'bad-request',
                },
                $e->getStatusCode(), [], $e->getHeaders(), [],
            ],
            default => ['server-error', 500, [], [], []],
        };

        $body = [
            'type' => url('/api/v1/errors/'.$code),
            'code' => $code,
            'title' => __("api.problems.$code.title"),
            'status' => $status,
            'detail' => __("api.problems.$code.detail", $params),
            'instance' => $request->getPathInfo(),
        ];

        if ($errors !== []) {
            $body['errors'] = $errors;
        }

        $body['correlation_id'] = Context::get('correlation_id');

        return new JsonResponse($body, $status, ['Content-Type' => 'application/problem+json'] + $headers);
    }
}
