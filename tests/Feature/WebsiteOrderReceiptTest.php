<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderDetails;
use App\Models\GeneralSetting;
use App\Models\Contact;
use App\Models\Shipping;
use App\Models\User;
use App\Services\ReceiptLayout;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WebsiteOrderReceiptTest extends TestCase
{
    use DatabaseTransactions;

    public function test_website_receipt_uses_saved_values_and_does_not_change_the_order(): void
    {
        $order = $this->websiteOrder();
        $line = OrderDetails::create([
            'order_id' => $order->id,
            'product_name' => 'Original Product Name',
            'sale_price' => 250,
            'qty' => 2,
            'line_total' => 0, // Legacy DB default, not a zero-value sale line.
        ]);
        $line->forceFill(['invoice_name' => null])->saveQuietly();
        Shipping::create([
            'order_id' => $order->id,
            'name' => 'Receipt Buyer',
            'phone' => '01700000000',
            'address' => 'House 1',
            'area' => 'Mirpur',
        ]);

        $before = $order->fresh()->updated_at;
        $this->actingAs($this->admin(), 'admin');
        $invoice = $this->get(route('admin.website_orders.invoice', $order))->assertOk();
        $invoice->assertSee('Original Product Name');
        $invoice->assertSee('House 1, Mirpur');
        $invoice->assertSee('550', false);
        $invoice->assertSee('Download PDF');
        $invoice->assertSee('Print');
        $invoice->assertSee('Scan to verify');
        $this->assertCount(1, ReceiptLayout::build($order->fresh()->load('orderdetails'), null)['pages']);

        $this->get(route('admin.website_orders.print', $order))
            ->assertOk()
            ->assertSee('window.print()')
            ->assertSee('Original Product Name');
        $this->assertEquals($before, $order->fresh()->updated_at);
        $this->assertEquals(300, $order->fresh()->paid_amount);

        $url = URL::signedRoute('order.invoice.verify', ['order' => $order->id], absolute: false);
        GeneralSetting::create([
            'status' => 1,
            'name' => 'Bilai Ghor',
            'white_logo' => '',
            'dark_logo' => '',
            'favicon' => '',
        ]);
        Contact::create([
            'id' => ((int) Contact::max('id')) + 1,
            'phone' => '01700000000',
            'email' => 'info@example.test',
            'address' => 'Dhaka',
            'status' => 1,
        ]);
        $this->get($url)->assertOk()->assertSee('Verified Bilai Ghor Invoice');
        $this->get(route('order.invoice.verify', $order))->assertForbidden();
    }

    public function test_receipt_routes_require_order_permission_and_do_not_accept_manual_orders(): void
    {
        $website = $this->websiteOrder();
        $this->get(route('admin.website_orders.invoice', $website))->assertRedirect();

        $restricted = User::create([
            'name' => 'Restricted Receipt Staff',
            'email' => Str::uuid() . '@example.test',
            'password' => bcrypt('secret'),
            'status' => 1,
        ]);
        $restricted->assignRole(Role::findOrCreate('Receipt Restricted Staff', 'admin'));
        $this->actingAs($restricted, 'admin')
            ->get(route('admin.website_orders.invoice', $website))->assertForbidden();

        $this->actingAs($this->admin(), 'admin');
        $manual = $this->websiteOrder();
        $manual->forceFill(['is_manual_order' => 1])->saveQuietly();
        $this->get(route('admin.website_orders.invoice', $manual))->assertNotFound();
    }

    public function test_pdf_download_and_zero_value_giveaway_render_without_writes(): void
    {
        $order = $this->websiteOrder();
        $order->forceFill(['amount' => 0, 'discount' => 500, 'paid_amount' => 0, 'due_amount' => 0, 'order_purpose' => 'promotional_giveaway'])->saveQuietly();
        OrderDetails::create([
            'order_id' => $order->id,
            'product_name' => 'Giveaway item',
            'sale_price' => 250,
            'qty' => 2,
            'line_total' => 0,
        ]);
        Http::fake(['api.qrserver.com/*' => Http::response(base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lB8AAAAASUVORK5CYII='
        ), 200, ['Content-Type' => 'image/png'])]);

        $before = $order->fresh()->updated_at;
        $this->actingAs($this->admin(), 'admin');
        $this->get(route('admin.website_orders.invoice', $order))
            ->assertOk()->assertSee('Giveaway item')->assertSee('0', false);
        $response = $this->get(route('admin.website_orders.download', $order))->assertOk();
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertSame(1, preg_match_all('/\/Type\s*\/Page\b/', $response->getContent()));
        $this->assertStringContainsString('Receipt-', $response->headers->get('content-disposition'));
        $this->assertEquals($before, $order->fresh()->updated_at);
    }

    public function test_bundle_line_uses_its_saved_pack_name_without_a_product_record(): void
    {
        $line = new OrderDetails([
            'kitten_pack_id' => 123,
            'product_name' => 'Kitten Welcome Box',
            'invoice_name' => 'Kitten Welcome Box',
            'sale_price' => 569,
            'qty' => 1,
            'line_total' => 569,
        ]);

        $rows = ReceiptLayout::mergeLines([$line], true);
        $this->assertSame('Kitten Welcome Box', $rows->first()['name']);
        $this->assertSame(569.0, $rows->first()['amount']);
    }

    public function test_website_receipt_separates_saved_item_and_order_discounts(): void
    {
        $order = $this->websiteOrder();
        OrderDetails::create([
            'order_id' => $order->id,
            'product_name' => 'Discounted item',
            'sale_price' => 250,
            'product_discount' => 5,
            'qty' => 2,
            'line_total' => 0,
        ]);
        $this->assertEquals(5, $order->orderdetails()->first()->product_discount);

        $this->actingAs($this->admin(), 'admin')
            ->get(route('admin.website_orders.print', $order))
            ->assertOk()
            ->assertSee('Item discount')
            ->assertSee('Order discount')
            ->assertSee('550', false);
    }

    private function admin(): User
    {
        $user = User::create([
            'name' => 'Receipt Admin',
            'email' => Str::uuid() . '@example.test',
            'password' => bcrypt('secret'),
            'status' => 1,
        ]);
        $user->assignRole(Role::findOrCreate('Admin', 'admin'));
        $user->givePermissionTo(Permission::findOrCreate('order-list', 'admin'));

        return $user;
    }

    private function websiteOrder(): Order
    {
        $invoice = 'WEB-' . Str::upper(Str::random(12));

        return Order::create([
            'is_manual_order' => 0,
            'invoice_id' => $invoice,
            'invoice_number' => $invoice,
            'amount' => 550,
            'paid_amount' => 300,
            'due_amount' => 250,
            'discount' => 20,
            'shipping_charge' => 70,
            'payment_method' => 'cash',
            'payment_status' => 'partial',
            'order_status' => 1,
        ]);
    }
}
