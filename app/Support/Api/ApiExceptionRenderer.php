<?php

namespace App\Support\Api;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\RecordsNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Renders every exception raised under /api as the platform error envelope:
 *
 *     { "message": "<localized>", "code": "<stable code>", "errors": {...} }
 *
 * "errors" is present only for validation failures. Internal exception
 * details are never exposed unless APP_DEBUG is enabled, and even then only
 * the exception class and message of server errors are added under "debug".
 * Missing models and "deny as not found" authorization both map to
 * resource.not_found so responses never reveal whether a record exists.
 */
final class ApiExceptionRenderer
{
    public function __construct(private readonly bool $debug) {}

    public function shouldRender(Request $request): bool
    {
        return $request->is('api', 'api/*');
    }

    public function render(Throwable $exception, Request $request): ?JsonResponse
    {
        // A prepared response (for example a throttle response) is sent as it is.
        if (! $this->shouldRender($request) || $exception instanceof HttpResponseException) {
            return null;
        }

        [$status, $code, $headers] = $this->classify($exception);

        $payload = [
            'message' => __($code->messageKey()),
            'code' => $code->value,
        ];

        if ($exception instanceof ValidationException) {
            $payload['errors'] = $exception->errors();
        }

        if ($exception instanceof ApiException) {
            $payload = [...$payload, ...$exception->extra()];
        }

        if ($this->debug && $status >= 500) {
            $payload['debug'] = [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ];
        }

        return new JsonResponse($payload, $status, $headers, EncodeUnescapedUnicode::FLAGS);
    }

    /**
     * @return array{0: int, 1: ApiErrorCode, 2: array<string, string>}
     */
    private function classify(Throwable $exception): array
    {
        return match (true) {
            $exception instanceof ApiException => [$exception->status(), $exception->errorCode(), $exception->headers()],
            $exception instanceof ValidationException => [$exception->status, ApiErrorCode::ValidationFailed, []],
            $exception instanceof AuthenticationException => [401, ApiErrorCode::Unauthenticated, []],
            $exception instanceof AuthorizationException => $this->classifyStatus($exception->hasStatus() ? (int) $exception->status() : 403),
            $exception instanceof ModelNotFoundException,
            $exception instanceof RecordsNotFoundException => [404, ApiErrorCode::NotFound, []],
            $exception instanceof TokenMismatchException => [419, ApiErrorCode::CsrfTokenMismatch, []],
            $exception instanceof HttpExceptionInterface => $this->classifyStatus($exception->getStatusCode(), $exception->getHeaders()),
            default => [500, ApiErrorCode::ServerError, []],
        };
    }

    /**
     * @param  array<string, string>  $headers
     * @return array{0: int, 1: ApiErrorCode, 2: array<string, string>}
     */
    private function classifyStatus(int $status, array $headers = []): array
    {
        $code = match (true) {
            $status === 401 => ApiErrorCode::Unauthenticated,
            $status === 403 => ApiErrorCode::Forbidden,
            $status === 404 => ApiErrorCode::NotFound,
            $status === 405 => ApiErrorCode::MethodNotAllowed,
            $status === 419 => ApiErrorCode::CsrfTokenMismatch,
            $status === 429 => ApiErrorCode::RateLimited,
            $status === 503 => ApiErrorCode::ServiceUnavailable,
            $status >= 500 => ApiErrorCode::ServerError,
            default => ApiErrorCode::HttpError,
        };

        return [$status, $code, $headers];
    }
}
