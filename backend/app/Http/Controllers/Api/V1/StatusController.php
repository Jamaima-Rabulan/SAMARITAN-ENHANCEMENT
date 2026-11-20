<?php

namespace App\Http\Controllers\Api\V1;

class StatusController extends APIController
{
    /** @unauthenticated */
    public function __invoke()
    {
        return $this->ok('API is working');
    }
}
