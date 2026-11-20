<?php

namespace App\Http\Requests\Api;

use App\Http\Requests\Api\V1\PublicEnrollRequest;

/** Registration is SAMARITAN's full public enrollment; its role remains customer. */
class RegisterUserRequest extends PublicEnrollRequest {}
