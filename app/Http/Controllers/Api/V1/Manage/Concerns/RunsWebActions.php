<?php

namespace App\Http\Controllers\Api\V1\Manage\Concerns;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Validation\ValidationException;

/**
 * For the leader areas whose rules live in the website's controllers (members, roles, share-outs, reports): the website's own method
 * is called, with the same form requests and policy checks, and its JSON is answered in the API's shape. A refusal the website
 * words as {success: false, error} becomes a 422 under "record". Figures in these answers are numbers, as on the website.
 */
trait RunsWebActions
{
    /**
     * @param  class-string  $controller
     * @param  array<string, mixed>  $parameters  route models and other arguments, by the name of the website method's parameter
     *
     * @throws ValidationException
     */
    protected function viaWeb(string $controller, string $method, array $parameters = []): JsonResponse
    {
        $result = app()->call([app($controller), $method], $parameters);

        $response = match (true) {
            $result instanceof JsonResource, $result instanceof ResourceCollection => $result->response(),
            $result instanceof JsonResponse => $result,
            default => abort(404),
        };

        $body = $response->getData(true);

        if ($response->getStatusCode() >= 400) {
            if (isset($body['error'])) {
                throw ValidationException::withMessages(['record' => $body['error']]);
            }

            return response()->json($body, $response->getStatusCode());
        }

        unset($body['success']);

        return response()->json($body, $response->getStatusCode());
    }
}
