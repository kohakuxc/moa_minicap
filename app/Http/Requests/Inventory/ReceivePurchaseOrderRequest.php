<?php

namespace App\Http\Requests\Inventory;

use App\Models\PurchaseOrder;
use Illuminate\Foundation\Http\FormRequest;

class ReceivePurchaseOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage', PurchaseOrder::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.receive_qty' => ['required', 'integer', 'min:0'],
            'items.*.lot_number' => ['nullable', 'string', 'max:80'],
            'items.*.expiration_date' => ['nullable', 'date'],
        ];
    }
}
