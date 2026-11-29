<?php

namespace App\Http\Requests\Inventory;

use App\Models\Frame;
use App\Models\StockMovement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdjustInventoryStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage', Frame::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'stockable_type' => ['required', 'string', 'in:frame,item'],
            'stockable_id' => ['required', 'integer', 'min:1'],
            'movement_type' => [
                'required',
                'string',
                Rule::in([
                    StockMovement::TYPE_RECEIVE,
                    StockMovement::TYPE_ADJUSTMENT,
                    StockMovement::TYPE_DAMAGE,
                    StockMovement::TYPE_EXPIRED_WRITEOFF,
                    StockMovement::TYPE_RETURN,
                ]),
            ],
            'quantity_delta' => ['required', 'integer', 'not_in:0'],
            'reason_code' => ['required', 'string', Rule::in(array_keys(StockMovement::REASON_CODES))],
            'notes' => ['nullable', 'string', 'max:500'],
            'batch_id' => ['nullable', 'integer', 'exists:inventory_batches,id'],
            'lot_number' => ['nullable', 'string', 'max:80'],
            'expiration_date' => ['nullable', 'date'],
            'occurred_at' => ['nullable', 'date'],
        ];
    }
}
