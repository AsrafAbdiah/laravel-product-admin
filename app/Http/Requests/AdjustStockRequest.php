<?php

namespace App\Http\Requests;

use App\Models\StockMovement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A stock change with a reason: received, sold, damaged, returned, or a
 * stock count. Anyone who may edit the product may do this.
 */
class AdjustStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('product'));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', Rule::in(array_keys(StockMovement::ADJUSTMENTS))],
            // A count may be 0 (nothing left on the shelf); other changes move at least 1.
            'quantity' => ['required', 'integer', $this->input('reason') === StockMovement::REASON_COUNTED ? 'min:0' : 'min:1', 'max:4294967295'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * Back to the form itself, not the top of a long product page.
     */
    protected function getRedirectUrl(): string
    {
        return route('products.show', $this->route('product')).'#adjust-stock';
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Choose why the stock changed.',
            'reason.in' => 'Choose why the stock changed.',
        ];
    }
}
