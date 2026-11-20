<?php

namespace App\Exceptions;

use App\Traits\ApiResponses;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use PHPOpenSourceSaver\JWTAuth\Exceptions\JWTException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * The single place where every API exception becomes the standard JSON error format:
 *   {"errors": [{"status": 404, "message": "...", "source": "..."}]}
 * Registered in bootstrap/app.php.
 */
class Handler
{
    use ApiResponses;

    /** Exception class => method that builds the list of errors. */
    protected array $handlers = [
        ValidationException::class => 'handleValidation',
        ModelNotFoundException::class => 'handleModelNotFound',
        NotFoundHttpException::class => 'handleNotFound',
        AuthenticationException::class => 'handleAuthentication',
        JWTException::class => 'handleAuthentication',
        AuthorizationException::class => 'handleAuthorization',
    ];

    public function handle(Throwable $e): JsonResponse
    {
        foreach ($this->handlers as $class => $method) {
            if ($e instanceof $class) {
                return $this->error($this->{$method}($e));
            }
        }

        return $this->error($this->handleGeneric($e));
    }

    protected function handleValidation(ValidationException $e): array
    {
        $errors = [];
        foreach ($e->errors() as $field => $messages) {
            foreach ($messages as $message) {
                $errors[] = ['status' => 422, 'message' => $message, 'source' => $field];
            }
        }

        return $errors;
    }

    protected function handleModelNotFound(ModelNotFoundException $e): array
    {
        return [['status' => 404, 'message' => 'The resource cannot be found.', 'source' => class_basename($e->getModel())]];
    }

    protected function handleNotFound(NotFoundHttpException $e): array
    {
        // abort(404, 'Member not found.') keeps its own message; an unknown URL gets the generic one.
        $message = $e->getMessage();
        $generic = $message === '' || str_starts_with($message, 'The route ') || str_contains($message, 'could not be found') || str_starts_with($message, 'No query results');

        return [['status' => 404, 'message' => $generic ? 'The resource cannot be found.' : $message, 'source' => '']];
    }

    protected function handleAuthentication(Throwable $e): array
    {
        return [['status' => 401, 'message' => 'Unauthenticated.', 'source' => '']];
    }

    protected function handleAuthorization(AuthorizationException $e): array
    {
        return [['status' => 403, 'message' => $e->getMessage() ?: 'You do not have access to this feature.', 'source' => '']];
    }

    protected function handleGeneric(Throwable $e): array
    {
        $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;
        $error = ['status' => $status, 'message' => $e->getMessage() !== '' && ($status < 500 || config('app.debug')) ? $e->getMessage() : 'Something went wrong.'];

        // Debug builds also tell where the problem is; production never leaks it.
        $error['source'] = config('app.debug') ? basename($e->getFile()).':'.$e->getLine() : '';

        return [$error];
    }
}
