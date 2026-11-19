<?php

namespace App\Modules\Core\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Format d'erreur unique de l'API (docs/architecture/03-specification-api.md §4) :
 * { "error": { "code", "message" (traduit), "errors"?, "request_id" } }
 */
class ApiExceptionRenderer
{
    public function __invoke(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null;
        }

        [$code, $status, $errors, $headers] = match (true) {
            $e instanceof ApiException => [$e->errorCode, $e->status, $e->errors, []],
            $e instanceof ValidationException => ['validation_failed', 422, $e->errors(), []],
            $e instanceof AuthenticationException => ['unauthenticated', 401, [], []],
            $e instanceof AuthorizationException, $e instanceof AccessDeniedHttpException => ['forbidden', 403, [], []],
            $e instanceof ModelNotFoundException, $e instanceof NotFoundHttpException => ['not_found', 404, [], []],
            $e instanceof MethodNotAllowedHttpException => ['method_not_allowed', 405, [], $e->getHeaders()],
            $e instanceof ThrottleRequestsException => ['too_many_requests', 429, [], $e->getHeaders()],
            $e instanceof HttpExceptionInterface => [self::codeForStatus($e->getStatusCode()), $e->getStatusCode(), [], $e->getHeaders()],
            default => ['server_error', 500, [], []],
        };

        $body = [
            'code' => $code,
            'message' => __("api.errors.{$code}"),
            'request_id' => $request->attributes->get('request_id'),
        ];
        if ($errors !== []) {
            $body['errors'] = $errors;
        }
        if ($status === 500 && config('app.debug')) {
            $body['debug'] = ['exception' => $e::class, 'message' => $e->getMessage()];
        }

        return new JsonResponse(['error' => $body], $status, $headers);
    }

    private static function codeForStatus(int $status): string
    {
        return match ($status) {
            400 => 'bad_request',
            401 => 'unauthenticated',
            403 => 'forbidden',
            404 => 'not_found',
            409 => 'conflict',
            429 => 'too_many_requests',
            503 => 'service_unavailable',
            default => $status >= 500 ? 'server_error' : 'bad_request',
        };
    }
}
