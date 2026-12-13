<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\ManualOrderController;
use App\Http\Controllers\Admin\DeliveryThanaController;
use App\Models\DeliveryThana;
use App\Models\GeneralSetting;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderDetails;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Shipping;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WebsiteOrderDeliveryChargeEditTest extends TestCase
{
    use DatabaseTransactions;

    public function test_custom_and_free_delivery_keep_historical_lines_and_update_pending_due(): void
    {
        [$order, $line, $payment, $thana] = $this->websiteOrder();
        $controller = app(OrderController::class);
        $controller->order_edit($order->invoice_id);
        $beforeMovements = InventoryMovement::where('order_id', $order->id)->count();

        $controller->order_update($this->request($order, $thana, 100));
        $order->refresh();
        $this->assertSame(100, (int) $order->shipping_charge);
        $this->assertSame(330, (int) $order->amount);
        $this->assertEquals(0, $order->paid_amount);
        $this->assertEquals(330, $order->due_amount);
        $this->assertEquals(330, $payment->fresh()->amount);
        $this->assertSame('pending', $payment->fresh()->payment_status);
        $this->assertSame($line->id, OrderDetails::where('order_id', $order->id)->firstOrFail()->id);
        $this->assertSame($beforeMovements, InventoryMovement::where('order_id', $order->id)->count());
        $invoice = app(ManualOrderController::class)->showWebsite($order)->getData();
        $print = app(ManualOrderController::class)->printWebsite($order)->getData();
        $this->assertEquals(100, $invoice['delivery']);
        $this->assertEquals(330, $invoice['total']);
        $this->assertEquals($invoice['delivery'], $print['delivery']);

        $controller->order_edit($order->invoice_id);
        $this->assertSame(100, (int) $order->fresh()->shipping_charge);
        $controller->order_update($this->request($order, $thana, 0));
        $this->assertSame(230, (int) $order->fresh()->amount);
        $this->assertSame(0, (int) $order->fresh()->shipping_charge);
        $this->assertSame($line->id, OrderDetails::where('order_id', $order->id)->firstOrFail()->id);
    }

    public function test_changing_location_keeps_custom_charge_and_payment_received(): void
    {
        [$order, $line, $payment, $thana] = $this->websiteOrder();
        $payment->update(['amount' => 200, 'payment_status' => 'partial']);
        $order->update(['paid_amount' => 200, 'due_amount' => 100, 'payment_status' => 'partial']);
        $another = DeliveryThana::active()->whereKeyNot($thana->id)->firstOrFail();
        $controller = app(OrderController::class);
        $controller->order_edit($order->invoice_id);

        $controller->order_update($this->request($order, $another, 120));

        $this->assertSame(120, (int) $order->fresh()->shipping_charge);
        $this->assertSame(350, (int) $order->fresh()->amount);
        $this->assertEquals(200, $order->fresh()->paid_amount);
        $this->assertEquals(150, $order->fresh()->due_amount);
        $this->assertEquals(200, $payment->fresh()->amount);
        $this->assertSame('partial', $payment->fresh()->payment_status);
        $this->assertSame($another->id, (int) $order->shipping()->firstOrFail()->thana_id);
        $this->assertSame($line->id, OrderDetails::where('order_id', $order->id)->firstOrFail()->id);
    }

    public function test_invalid_delivery_does_not_change_saved_order(): void
    {
        [$order, $line, , $thana] = $this->websiteOrder();
        $controller = app(OrderController::class);
        $controller->order_edit($order->invoice_id);

        try {
            $controller->order_update($this->request($order, $thana, -1));
            $this->fail('Negative delivery should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('delivery_charge', $exception->errors());
        }

        $this->assertSame(70, (int) $order->fresh()->shipping_charge);
        $this->assertSame(300, (int) $order->fresh()->amount);
        $this->assertSame($line->id, OrderDetails::where('order_id', $order->id)->firstOrFail()->id);
    }

    public function test_edit_view_and_live_preview_use_saved_charge_and_received_cash(): void
    {
        [$order, , , $thana] = $this->websiteOrder();
        GeneralSetting::create([
            'status' => 1, 'name' => 'Bilai Ghor',
            'white_logo' => '', 'dark_logo' => '', 'favicon' => '',
        ]);
        $controller = app(OrderController::class);
        $html = $controller->order_edit($order->invoice_id)
            ->with('errors', new ViewErrorBag())->render();
        $this->assertStringContainsString('name="delivery_charge"', $html);
        $this->assertStringContainsString('value="70"', $html);
        $this->assertStringContainsString('Use area rate', $html);

        $preview = $controller->cart_details(Request::create('/admin/order/cart-details', 'GET', [
            'layout' => 'edit', 'order_id' => $order->id, 'delivery_charge' => 100,
        ]))->render();
        $this->assertStringContainsString('330.00', $preview);
        $this->assertStringContainsString('0.00', $preview);
        $this->assertSame($thana->id, (int) $order->shipping()->firstOrFail()->thana_id);
        $this->assertSame(70, (int) $order->fresh()->shipping_charge);
    }

    public function test_process_location_save_preserves_custom_customer_charge(): void
    {
        [$order, , , $thana] = $this->websiteOrder();
        $another = DeliveryThana::active()->whereKeyNot($thana->id)->firstOrFail();
        $order->update(['shipping_charge' => 100, 'amount' => 330]);

        $response = app(DeliveryThanaController::class)->updateOrderShipping(
            Request::create('/admin/order/update-shipping-location', 'POST', [
                'order_id' => $order->id,
                'district_id' => $another->district_id,
                'thana_id' => $another->id,
                'post_code' => '1204',
                'preserve_charge' => 1,
            ])
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(100, (int) $order->fresh()->shipping_charge);
        $this->assertSame(330, (int) $order->fresh()->amount);
        $this->assertSame($another->id, (int) $order->shipping()->firstOrFail()->thana_id);
    }

    public function test_explicit_line_discount_edit_still_recalculates_with_custom_delivery(): void
    {
        [$order, $line, , $thana] = $this->websiteOrder();
        $controller = app(OrderController::class);
        $controller->order_edit($order->invoice_id);
        $beforeMovements = InventoryMovement::where('order_id', $order->id)->count();
        $request = $this->request($order, $thana, 100);
        $request->merge(['line_discount' => [$line->id => 10]]);

        $controller->order_update($request);

        $this->assertSame(100, (int) $order->fresh()->shipping_charge);
        $this->assertSame(320, (int) $order->fresh()->amount);
        $this->assertSame(40, (int) $order->fresh()->discount);
        $savedLine = OrderDetails::where('order_id', $order->id)->firstOrFail();
        $this->assertSame(10, (int) $savedLine->line_discount);
        $this->assertSame(250, (int) $savedLine->line_total);
        $this->assertSame(0, (int) $savedLine->product_discount);
        $this->assertSame(320, (int) $order->fresh()->due_amount);
        $this->assertSame($beforeMovements, InventoryMovement::where('order_id', $order->id)->count());
    }

    public function test_line_discount_is_not_multiplied_when_quantity_changes(): void
    {
        [$order, $line, , $thana] = $this->websiteOrder();
        $controller = app(OrderController::class);
        $controller->order_edit($order->invoice_id);
        $cart = \Gloudemans\Shoppingcart\Facades\Cart::instance('pos_shopping');
        $row = $cart->content()->first();
        $cart->update($row->rowId, 3);

        $request = $this->request($order, $thana, 100);
        $request->merge(['line_discount' => [$line->id => 15]]);
        $controller->order_update($request);

        $saved = $order->orderdetails()->firstOrFail();
        $this->assertSame(15, (int) $saved->line_discount);
        $this->assertSame(375, (int) $saved->line_total);
        $this->assertSame(445, (int) $order->fresh()->amount);
    }

    public function test_line_discount_cannot_exceed_full_line_price(): void
    {
        [$order, $line, , $thana] = $this->websiteOrder();
        $controller = app(OrderController::class);
        $controller->order_edit($order->invoice_id);
        $request = $this->request($order, $thana, 100);
        $request->merge(['line_discount' => [$line->id => 300]]);

        try {
            $controller->order_update($request);
            $this->fail('Discount above the full line price must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('line_discount', $exception->errors());
        }

        $this->assertSame(300, (int) $order->fresh()->amount);
        $this->assertSame($line->id, $order->orderdetails()->firstOrFail()->id);
    }

    public function test_edit_preview_subtracts_discount_once(): void
    {
        [$order] = $this->websiteOrder();
        $controller = app(OrderController::class);
        $controller->order_edit($order->invoice_id);
        $cart = \Gloudemans\Shoppingcart\Facades\Cart::instance('pos_shopping');
        $row = $cart->content()->first();

        $controller->product_discount(Request::create('/', 'GET', [
            'id' => $row->rowId, 'discount' => 15, 'layout' => 'edit',
        ]));

        $rows = $controller->cart_content(Request::create('/', 'GET', ['layout' => 'edit']))->render();
        $summary = $controller->cart_details(Request::create('/', 'GET', [
            'layout' => 'edit', 'order_id' => $order->id, 'delivery_charge' => 150,
        ]))->render();

        $this->assertStringContainsString('245.00', $rows);
        $this->assertStringContainsString('15.00', $summary);
        $this->assertStringContainsString('365.00', $summary);
    }

    public function test_reducing_total_below_money_received_requires_refund_first(): void
    {
        [$order, , $payment, $thana] = $this->websiteOrder();
        $payment->update(['payment_status' => 'paid']);
        $order->update(['paid_amount' => 300, 'due_amount' => 0, 'payment_status' => 'paid']);
        $controller = app(OrderController::class);
        $controller->order_edit($order->invoice_id);

        try {
            $controller->order_update($this->request($order, $thana, 0));
            $this->fail('A delivery discount cannot silently erase received cash.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('delivery_charge', $exception->errors());
        }

        $this->assertSame(300, (int) $order->fresh()->amount);
        $this->assertSame(70, (int) $order->fresh()->shipping_charge);
        $this->assertSame('paid', $payment->fresh()->payment_status);
    }

    private function websiteOrder(): array
    {
        $admin = User::create([
            'name' => 'Website Order Edit Admin',
            'email' => Str::uuid().'@example.test',
            'password' => bcrypt('secret'),
            'status' => 1,
        ]);
        Auth::guard('admin')->login($admin);
        $thana = DeliveryThana::active()->firstOrFail();
        $product = Product::create([
            'name' => 'Historical price product '.Str::random(8),
            'slug' => 'historical-price-'.Str::random(8),
            'category_id' => 1,
            'new_price' => 999, // The order was sold at 130, not today's catalog price.
            'stock' => 10,
            'status' => 1,
        ]);
        $invoice = 'WEB-DELIVERY-'.Str::upper(Str::random(8));
        $order = Order::create([
            'invoice_id' => $invoice,
            'invoice_number' => $invoice,
            'is_manual_order' => 0,
            'order_status' => 1,
            'order_purpose' => 'sale',
            'amount' => 300,
            'discount' => 30,
            'shipping_charge' => 70,
            'paid_amount' => 0,
            'due_amount' => 300,
            'payment_status' => 'pending',
        ]);
        $line = OrderDetails::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'purchase_price' => 80,
            'sale_price' => 130,
            'product_discount' => 0,
            'qty' => 2,
            'line_total' => 260,
        ]);
        Shipping::create([
            'order_id' => $order->id,
            'name' => 'Original Customer',
            'phone' => '01900000000',
            'address' => 'Original address',
            'district_id' => $thana->district_id,
            'thana_id' => $thana->id,
        ]);
        $payment = Payment::create([
            'order_id' => $order->id,
            'payment_method' => 'Cash On Delivery',
            'amount' => 300,
            'payment_status' => 'pending',
        ]);

        return [$order, $line, $payment, $thana];
    }

    private function request(Order $order, DeliveryThana $thana, int $charge): Request
    {
        return Request::create('/admin/order/update', 'POST', [
            'order_id' => $order->id,
            'name' => 'Original Customer',
            'phone' => '01900000000',
            'address' => 'Original address',
            'district_id' => $thana->district_id,
            'thana_id' => $thana->id,
            'post_code' => '1204',
            'delivery_charge' => $charge,
        ]);
    }
}
