<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Controllers\Supplier;

use App\Modules\Admin\Application\AuditLogger;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Inventory\Application\StockService;
use App\Modules\Inventory\Domain\Models\StockMovement;
use App\Shared\Commerce\CommerceException;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Stock edits from the supplier panel (REQ-STK-002).
 *
 * The balance is *set*, not incremented: a supplier typing 25 means 25 units, and the service
 * computes the delta and writes a movement with the reason. Setting the same number twice
 * therefore writes nothing the second time.
 */
final class StockController
{
    public function __construct(
        private readonly StockService $stock,
        private readonly AuditLogger $audit,
    ) {}

    public function update(Request $request, Product $product): RedirectResponse
    {
        abort_unless($product->supplier_id === $request->user()?->getKey(), 404);

        $data = $request->validate([
            'on_hand' => ['required', 'integer', 'min:0'],
            'reason' => ['required', Rule::in([StockMovement::REASON_RESTOCK, StockMovement::REASON_CORRECTION])],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'on_hand.required' => 'مقدار موجودی را وارد کنید.',
            'on_hand.integer' => 'موجودی انبار باید عدد صحیح نامنفی باشد.',
            'on_hand.min' => 'موجودی انبار نمی‌تواند منفی شود.',
            'reason.required' => 'دلیل تغییر موجودی را انتخاب کنید.',
            'reason.in' => 'دلیل تغییر موجودی معتبر نیست.',
            'note.string' => 'یادداشت باید متن باشد.',
            'note.max' => 'یادداشت حداکثر ۲۵۵ نویسه است.',
        ]);

        try {
            $this->stock->setOnHand(
                (int) $product->getKey(),
                null,
                (int) $data['on_hand'],
                (string) $data['reason'],
                $request->user(),
                note: $data['note'] ?? null,
            );
        } catch (CommerceException|DomainException $e) {
            return back()->withErrors(['on_hand' => $e->getMessage()])->withInput();
        }

        $this->audit->log('catalog.stock.adjusted', [
            'product' => $product->sku,
            'on_hand' => (int) $data['on_hand'],
            'reason' => $data['reason'],
        ], $product);

        return back()->with('status', 'موجودی انبار به‌روزرسانی شد.');
    }
}
