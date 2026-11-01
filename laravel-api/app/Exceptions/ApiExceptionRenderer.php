<?php

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class ApiExceptionRenderer
{
    public function render(Throwable $exception, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null;
        }

        if ($exception instanceof ValidationException) {
            $errors = [];

            foreach ($exception->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $errors[] = [
                        'status' => 422,
                        'message' => $message,
                        'source' => $field,
                    ];
                }
            }

            return response()->json(['errors' => $errors], 422);
        }

        $status = 500;
        $headers = [];
        $source = '';

        if ($exception instanceof AuthenticationException) {
            $status = 401;
        } elseif ($exception instanceof HttpExceptionInterface) {
            $status = $exception->getStatusCode();
            $headers = $exception->getHeaders();
        }

        if ($status === 404) {
            $previous = $exception->getPrevious();

            $source = $previous instanceof ModelNotFoundException
                ? $previous->getModel()
                : 'Route';
        }

        $message = $status >= 500
            ? 'An unexpected server error occurred.'
            : (Response::$statusTexts[$status] ?? 'Request failed.');

        return response()->json([
            'errors' => [
                [
                    'status' => $status,
                    'message' => $message,
                    'source' => $source,
                ],
            ],
        ], $status, $headers);
    }
}
