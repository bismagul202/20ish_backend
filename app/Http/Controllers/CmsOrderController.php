<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\BusinessEmailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CmsOrderController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->string('q')->trim()->limit(100)->toString();
        $orders = Order::query()->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
            ->whereLike('order_number', '%'.$search.'%')->orWhereLike('customer_email', '%'.$search.'%')))
            ->latest('id')->paginate(25)->withQueryString();

        return view('cms.orders', compact('orders', 'search'));
    }

    public function show(Order $order): View
    {
        return view('cms.order', ['order' => $order->load('items')]);
    }

    public function cashReceived(Order $order): RedirectResponse
    {
        DB::transaction(function () use ($order): void {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            abort_unless($locked->payment_method === 'cod' && $locked->canUpdateFulfillment(), 409);
            if ($locked->payment_status === 'pending') {
                $locked->payments()->sole()->update(['status' => 'paid', 'paid_at' => now()]);
                $locked->update(['payment_status' => 'paid']);
                app(BusinessEmailService::class)->order($locked, 'payment');
            }
        });

        return to_route('cms.orders.show', $order)->with('notice', 'Cash payment recorded.');
    }

    public function updateStatus(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(Order::FULFILLMENT_STATUSES))]]);

        DB::transaction(function () use ($order, $data): void {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            abort_unless($locked->canUpdateFulfillment(), 409);
            if ($locked->status !== $data['status']) {
                $locked->update(['status' => $data['status']]);
                app(BusinessEmailService::class)->order($locked, 'status', ['transition' => (string) Str::uuid()]);
            }
        });

        return to_route('cms.orders.show', $order)->with('notice', 'Order status updated.');
    }

    public function dispatchShipment(Request $request, Order $order, BusinessEmailService $email): RedirectResponse
    {
        $data = $request->validate([
            'courier_name' => ['required', 'string', 'max:100'],
            'tracking_number' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9 .-]+$/D'],
        ]);
        DB::transaction(function () use ($order, $data, $email): void {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            abort_unless(in_array($locked->status, ['confirmed', 'in_progress'], true), 409);
            $shipment = $locked->shipments()->firstOrNew($data);
            if (! $shipment->dispatched_at) {
                $shipment->fill(['status' => 'dispatched', 'dispatched_at' => now()])->save();
                $email->order($locked, 'shipping', [
                    'shipment_id' => $shipment->id, 'courier' => $shipment->courier_name, 'tracking' => $shipment->tracking_number,
                ]);
            }
        });

        return to_route('cms.orders.show', $order)->with('notice', 'Shipment dispatch recorded.');
    }

    public function emailSummary(Order $order, BusinessEmailService $email): RedirectResponse
    {
        abort_unless($order->canUpdateFulfillment(), 409);
        $email->order($order, 'order-summary');

        return to_route('cms.orders.show', $order)->with('notice', 'Order summary recorded for email.');
    }
}
