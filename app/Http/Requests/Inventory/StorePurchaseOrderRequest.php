<?php

namespace App\Http\Requests\Inventory;

use App\Models\PurchaseOrder;
use Illuminate\Foundation\Http\FormRequest;

class StorePurchaseOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage', PurchaseOrder::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'expected_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'stockable_type' => ['required', 'string', 'in:frame,item'],
            'stockable_id' => ['required', 'integer', 'min:1'],
            'quantity_ordered' => ['required', 'integer', 'min:1', 'max:10000'],
            'unit_cost' => ['required', 'numeric', 'min:0'],
        ];
    }
}
