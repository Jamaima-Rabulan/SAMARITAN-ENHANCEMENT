<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;

/**
 * The full record of one member. The resource is the array built by MemberController::show:
 * member, personal, address, beneficiaries, schedule, certificate.
 */
class MemberDetailResource extends ApiResource
{
    protected function resourceType(): string
    {
        return 'memberDetail';
    }

    protected function resourceAttributes(Request $request): array
    {
        $data = $this->resource;
        $member = (array) $data['member'];
        // The signature image is only served by the certificate / agreement, never in the JSON.
        unset($member['signature_data_url']);

        return [
            'member' => $member,
            'personal' => $data['personal'],
            'address' => $data['address'],
            'beneficiaries' => $data['beneficiaries'],
            'schedule' => $data['schedule'],
            'certificate' => $data['certificate'],
        ];
    }
}
