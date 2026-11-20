<?php

namespace App\Traits;

use Illuminate\Http\JsonResponse;

/**
 * Reusable helpers that return JSON responses in one consistent format.
 * Any controller (or the exception handler) can pull them in with "use ApiResponses;".
 *
 * Errors always use the standard format:
 *   {"errors": [{"status": 422, "message": "...", "source": "field"}]}
 */
trait ApiResponses
{
    /** Shortcut for a 200 OK response with a message and optional data. */
    protected function ok(string $message, mixed $data = null): JsonResponse
    {
        return $this->success($message, $data, 200);
    }

    /** Generic success envelope: data, message and status. */
    protected function success(string $message, mixed $data = null, int $statusCode = 200): JsonResponse
    {
        return response()->json(['data' => $data, 'message' => $message, 'status' => $statusCode], $statusCode);
    }

    /**
     * Error response. Accepts a plain message or a list of error objects
     * [['status' => 422, 'message' => '...', 'source' => '...'], ...].
     * The real HTTP status always matches the status of the error.
     */
    protected function error(string|array $errors = [], ?int $statusCode = null): JsonResponse
    {
        if (is_string($errors)) {
            $status = $statusCode ?? 400;

            return response()->json(['errors' => [['status' => $status, 'message' => $errors, 'source' => '']]], $status);
        }

        $status = $statusCode ?? ($errors[0]['status'] ?? 500);
        if ($status < 100 || $status > 599) {
            $status = 500;
        }

        return response()->json(['errors' => $errors], $status);
    }

    /** 403 Forbidden: the user is logged in but is not allowed to do this. */
    protected function notAuthorized(string $message): JsonResponse
    {
        return $this->error([['status' => 403, 'message' => $message, 'source' => '']]);
    }
}
