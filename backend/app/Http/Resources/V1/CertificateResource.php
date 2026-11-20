<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;

/**
 * A membership certificate. Pass the details array built by CertificateController.
 * The public verification page only gets the safe subset (no token, no dates of membership).
 */
class CertificateResource extends ApiResource
{
    public const PUBLIC_FIELDS = ['certificate_no', 'issued_at', 'valid', 'full_name', 'plan_name', 'membership_number', 'status', 'branch_name'];

    public function __construct($resource, private readonly bool $public = false)
    {
        parent::__construct($resource);
    }

    protected function resourceType(): string
    {
        return 'certificate';
    }

    protected function resourceAttributes(Request $request): array
    {
        $data = (array) $this->resource;

        return $this->public ? array_intersect_key($data, array_flip(self::PUBLIC_FIELDS)) : $data;
    }
}
