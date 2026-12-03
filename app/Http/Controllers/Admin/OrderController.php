<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\SteadfastService;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        $range = $request->input('range', 'all');
        [$from, $to] = $this->dateRange($range);

        // Base query: date range only (used for the status tab counts too)
        $base = Order::query();
        if ($from && $to) {
            $base->whereBetween('created_at', [$from, $to]);
        }

        $statusCounts = (clone $base)->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status');
        $revenue = (clone $base)->where('status', '!=', Order::STATUS_CANCELLED)->sum('total_amount');

        $query = clone $base;

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('customer_name', 'like', "%{$search}%")
                  ->orWhere('customer_phone', 'like', "%{$search}%")
                  ->orWhere('customer_address', 'like', "%{$search}%")
                  ->orWhere('id', $search);
            });
        }

        $orders = $query->with('deliveryCharge')->latest()->paginate(20)->withQueryString();

        return view('admin.orders.index', compact('orders', 'statusCounts', 'revenue', 'range'));
    }

    /**
     * Turn a range key into [from, to] Carbon dates (null = no limit).
     */
    private function dateRange(string $range): array
    {
        $now = now();

        return match ($range) {
            'today'      => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
            'yesterday'  => [$now->copy()->subDay()->startOfDay(), $now->copy()->subDay()->endOfDay()],
            'last7'      => [$now->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay()],
            'this_month' => [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()],
            'last30'     => [$now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay()],
            'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
            default      => [null, null],
        };
    }

    public function show(Order $order)
    {
        $order->load('items.product', 'items.variation', 'deliveryCharge');
        return view('admin.orders.show', compact('order'));
    }

    public function updateStatus(Request $request, Order $order)
    {
        $request->validate([
            'status' => 'required|in:processing,shipped,delivered,cancelled',
        ]);

        $newStatus = $request->input('status');

        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($order, $newStatus) {
                // Lock the row so a double click cannot restock twice.
                $order = Order::lockForUpdate()->findOrFail($order->id);
                $oldStatus = $order->status;

                if ($oldStatus !== Order::STATUS_CANCELLED && $newStatus === Order::STATUS_CANCELLED) {
                    $this->adjustStock($order, +1);   // cancelled -> put items back in stock
                } elseif ($oldStatus === Order::STATUS_CANCELLED && $newStatus !== Order::STATUS_CANCELLED) {
                    $this->adjustStock($order, -1);   // un-cancelled -> take items out of stock again
                }

                $order->update(['status' => $newStatus]);
            });
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        $label = Order::STATUSES[$newStatus] ?? ucfirst($newStatus);
        $note  = $newStatus === Order::STATUS_CANCELLED ? ' Stock restored.' : '';

        return redirect()->back()
            ->with('success', "Order #{$order->id} status updated to {$label}.{$note}");
    }

    /**
     * Add (+1) or remove (-1) the stock of every item in the order.
     */
    private function adjustStock(Order $order, int $direction): void
    {
        foreach (\App\Models\OrderItem::where('order_id', $order->id)->get() as $item) {
            $product = \App\Models\Product::find($item->product_id);

            if ($item->product_variation_id) {
                $variation = \App\Models\ProductVariation::find($item->product_variation_id);
                if (! $variation) {
                    continue; // variation was deleted, nothing to adjust
                }
                if ($direction < 0 && $variation->stock < $item->quantity) {
                    throw new \Exception("Not enough stock to re-open this order: {$item->product_name} ({$item->variation_details}) has only {$variation->stock} left.");
                }
                $direction > 0
                    ? $variation->increment('stock', $item->quantity)
                    : $variation->decrement('stock', $item->quantity);
                if ($product) {
                    $product->updateStockFromVariations();
                }
            } elseif ($product) {
                if ($direction < 0 && $product->stock_quantity < $item->quantity) {
                    throw new \Exception("Not enough stock to re-open this order: {$item->product_name} has only {$product->stock_quantity} left.");
                }
                $direction > 0
                    ? $product->increment('stock_quantity', $item->quantity)
                    : $product->decrement('stock_quantity', $item->quantity);
            }
        }
    }

    public function sendToSteadfast(Order $order, SteadfastService $steadfast)
    {
        if ($order->is_sent_to_steadfast) {
            return redirect()->back()->with('error', "Order #{$order->id} has already been sent to Steadfast.");
        }

        if (!$steadfast->isConfigured()) {
            return redirect()->back()->with('error', 'Steadfast API credentials are not configured. Please add them in Settings.');
        }

        $chargeAmount = $order->actualShippingCharge();

        $response = $steadfast->createOrder([
            'invoice' => 'ORDER-' . $order->id,
            'recipient_name' => $order->customer_name,
            'recipient_phone' => $order->customer_phone,
            'recipient_address' => $order->customer_address,
            'cod_amount' => $order->total_amount,
            'note' => $chargeAmount > 0
                ? 'Delivery charge: ৳' . $chargeAmount
                : 'Free delivery (ফ্রি ডেলিভারি)',
        ]);

        if (($response['status'] ?? 0) === 200) {
            $consignment = $response['consignment'] ?? [];
            $order->update([
                'is_sent_to_steadfast' => true,
                'steadfast_consignment_id' => $consignment['consignment_id'] ?? null,
                'status' => Order::STATUS_SHIPPED,
            ]);

            return redirect()->back()->with('success', "Order #{$order->id} sent to Steadfast successfully. Tracking: " . ($consignment['tracking_code'] ?? 'N/A'));
        }

        return redirect()->back()->with('error', 'Failed to send order to Steadfast. ' . ($response['message'] ?? 'Please try again.'));
    }

    public function exportCsv()
    {
        $orders = Order::with('deliveryCharge')->latest()->get();

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="orders-export.csv"',
        ];

        $callback = function () use ($orders) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['id', 'customer_name', 'customer_phone', 'customer_address', 'payment_method', 'bkash_trx_id', 'total_amount', 'status', 'delivery_zone', 'is_sent_to_steadfast', 'steadfast_consignment_id', 'is_notification_sent', 'created_at']);

            foreach ($orders as $order) {
                fputcsv($handle, [
                    $order->id,
                    $order->customer_name,
                    $order->customer_phone,
                    $order->customer_address,
                    $order->payment_method,
                    $order->bkash_trx_id,
                    $order->total_amount,
                    $order->status,
                    $order->deliveryCharge?->zone ?? '',
                    $order->is_sent_to_steadfast ? 1 : 0,
                    $order->steadfast_consignment_id,
                    $order->is_notification_sent ? 1 : 0,
                    $order->created_at,
                ]);
            }

            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function importCsv(Request $request)
    {
        $request->validate([
            'csv_file' => 'required|file|mimes:csv,txt|max:2048',
        ]);

        $file = $request->file('csv_file');
        $handle = fopen($file->getRealPath(), 'r');
        $header = fgetcsv($handle);

        if (!$header) {
            fclose($handle);
            return redirect()->back()->with('error', 'Invalid CSV file.');
        }

        $header = array_map('trim', $header);
        $imported = 0;
        $errors = [];

        while (($row = fgetcsv($handle)) !== false) {
            $data = array_combine($header, $row);

            if (empty($data['customer_name']) || empty($data['customer_phone'])) {
                $errors[] = 'Row missing customer_name or customer_phone, skipped.';
                continue;
            }

            try {
                Order::create([
                    'customer_name' => $data['customer_name'],
                    'customer_phone' => $data['customer_phone'],
                    'customer_address' => $data['customer_address'] ?? '',
                    'payment_method' => $data['payment_method'] ?? 'Cash on Delivery',
                    'bkash_trx_id' => $data['bkash_trx_id'] ?? null,
                    'total_amount' => $data['total_amount'] ?? 0,
                    'total' => $data['total_amount'] ?? 0,
                    'status' => $data['status'] ?? 'processing',
                    'is_sent_to_steadfast' => filter_var($data['is_sent_to_steadfast'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    'is_notification_sent' => filter_var($data['is_notification_sent'] ?? false, FILTER_VALIDATE_BOOLEAN),
                ]);

                $imported++;
            } catch (\Exception $e) {
                $errors[] = "Error importing order '{$data['customer_name']}': " . $e->getMessage();
            }
        }

        fclose($handle);

        $message = "Imported {$imported} orders successfully.";
        if (!empty($errors)) {
            $message .= ' ' . implode(' ', array_slice($errors, 0, 5));
        }

        return redirect()->route('admin.orders.index')->with('success', $message);
    }

    public function destroy(Order $order)
    {
        $order->delete();
        return redirect()->route('admin.orders.index')->with('success', "Order #{$order->id} deleted successfully.");
    }
}
