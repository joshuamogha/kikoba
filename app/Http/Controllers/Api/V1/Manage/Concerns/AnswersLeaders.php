<?php

namespace App\Http\Controllers\Api\V1\Manage\Concerns;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Shared by the leader endpoints: a rule the actions refuse is answered as a 422 under "record", the way a validation error is.
 */
trait AnswersLeaders
{
    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     *
     * @throws ValidationException
     */
    protected function attempt(Closure $work): mixed
    {
        try {
            return $work();
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['record' => $exception->getMessage()]);
        }
    }

    protected function answer(JsonResource $resource, string $message, int $status = 200): JsonResponse
    {
        return response()->json(['message' => $message, 'data' => $resource->resolve()], $status);
    }
}
