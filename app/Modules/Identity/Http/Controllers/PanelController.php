<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http\Controllers;

use App\Models\User;
use App\Modules\Admin\Application\AuditLogger;
use App\Modules\Catalog\Domain\Models\Product;
use App\Modules\Identity\Domain\RoleCode;
use App\Modules\Loyalty\Application\PointsLedger;
use App\Modules\Merchants\Domain\Models\Commission;
use App\Modules\Merchants\Domain\Models\MerchantProfile;
use App\Modules\Orders\Domain\Models\Order;
use App\Modules\Orders\Domain\Models\SubOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Entry point for the four non-admin panels.
 *
 * Each panel is a separate URL because the active role decides which data scope and which
 * price list apply (ADR-0007). `/panel` sends the user to whichever panel their active role
 * owns, which is what the header's role switcher links to.
 */
final class PanelController
{
    public function redirect(Request $request): RedirectResponse
    {
        $role = $request->user()?->activeRoleCode();

        return redirect($role?->panelPath() ?? '/');
    }

    public function show(Request $request, string $panel): View
    {
        /** @var User|null $user */
        $user = $request->user();
        $role = $user?->activeRoleCode() ?? RoleCode::Consumer;

        return view('identity::panel', [
            'user' => $user,
            'role' => $role,
            'panel' => $panel,
            'counters' => $user instanceof User ? $this->countersFor($user, $role) : [],
        ]);
    }

    public function switchRole(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'role' => ['required', 'string', 'in:'.implode(',', RoleCode::codes())],
        ]);

        $user = $request->user();

        // The switcher is not an escalation path: a role the user does not hold is refused
        // with 403 rather than a 500 from the domain guard (NEG-IAM-02).
        if (! $user->hasRole($validated['role'])) {
            abort(403, 'این سطح برای حساب شما فعال نشده است.');
        }

        $target = $user->switchActiveRole($validated['role']);

        app(AuditLogger::class)
            ->log('identity.role.switched', ['to' => $target->code]);

        return redirect($target->asCode()?->panelPath() ?? '/');
    }

    /**
     * Read-only role-scoped dashboard counters (zero mutation, zero cross-tenant leakage).
     *
     * @return array<string, int>
     */
    private function countersFor(User $user, RoleCode $role): array
    {
        $userId = (int) $user->getKey();

        return match ($role) {
            RoleCode::Supplier => [
                'products_total' => Product::query()->where('supplier_id', $userId)->count(),
                'products_published' => Product::query()->where('supplier_id', $userId)->where('status', Product::STATUS_PUBLISHED)->count(),
                'sub_orders_paid' => SubOrder::query()->where('seller_user_id', $userId)->where('status', SubOrder::STATUS_PAID)->count(),
                'sub_orders_shipped' => SubOrder::query()->where('seller_user_id', $userId)->where('status', SubOrder::STATUS_SHIPPED)->count(),
            ],
            RoleCode::Marketer => [
                'referrals_total' => MerchantProfile::query()->where('marketer_id', $userId)->count(),
                'referrals_approved' => MerchantProfile::query()->where('marketer_id', $userId)->where('status', MerchantProfile::STATUS_APPROVED)->count(),
                'commissions_pending_count' => Commission::query()->where('marketer_user_id', $userId)->where('status', Commission::STATUS_PENDING)->count(),
                'commissions_pending_total' => (int) Commission::query()->where('marketer_user_id', $userId)->where('status', Commission::STATUS_PENDING)->sum('amount'),
            ],
            RoleCode::Consumer, RoleCode::Store => [
                'orders_total' => Order::query()->where('buyer_user_id', $userId)->count(),
                'orders_awaiting_payment' => Order::query()->where('buyer_user_id', $userId)->where('status', Order::STATUS_AWAITING_PAYMENT)->count(),
                'orders_shipped' => Order::query()->where('buyer_user_id', $userId)->whereIn('status', [Order::STATUS_SHIPPED, Order::STATUS_PARTIALLY_SHIPPED])->count(),
                'points_balance' => app(PointsLedger::class)->balanceFor($user),
            ],
            default => [],
        };
    }
}
