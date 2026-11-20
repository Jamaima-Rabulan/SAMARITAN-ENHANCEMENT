<?php

namespace App\Http\Requests\Api\V1;

/**
 * Validates POST /api/v1/payments. Members pay online with a proof; staff can also record cash.
 */
class StorePaymentRequest extends BaseApiRequest
{
    public function rules(): array
    {
        $customer = $this->isCustomer();

        return [
            'member_id' => $customer ? 'prohibited' : 'required|integer',
            'amount' => 'required|numeric|min:1|max:9999999',
            'payment_method' => $customer ? 'required|in:gcash,paymaya,bank_transfer' : 'required|in:cash,gcash,paymaya,bank_transfer',
            'reference_number' => ($customer ? 'required' : 'nullable').'|string|max:100',
            'notes' => 'nullable|string|max:500',
            'proof' => ($customer ? 'required' : 'nullable').'|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ];
    }

    public function bodyParameters(): array
    {
        return [
            'member_id' => ['description' => 'Member being paid for (staff only).', 'example' => 12],
            'amount' => ['description' => 'Amount in pesos.', 'example' => 350],
            'payment_method' => ['description' => 'cash (staff only), gcash, paymaya or bank_transfer.', 'example' => 'gcash'],
            'reference_number' => ['description' => 'Transaction reference (required for members).', 'example' => 'GC-123456'],
            'notes' => ['description' => 'Optional note.', 'example' => 'October payment'],
            'proof' => ['description' => 'Proof of payment (required for members).'],
        ];
    }
}
