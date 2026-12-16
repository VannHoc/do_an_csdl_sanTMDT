<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Các ca đọc dữ liệu mẫu MySQL, không chạy migrate:fresh trên CSDL của người dùng. */
class CatalogRevenueTest extends TestCase
{
    private const PERIOD = 'from=2000-01-01&to=2099-12-31';

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Cần MySQL DT05 đã chạy seeder.');
        }
    }

    private function owner(): User
    {
        return User::findOrFail(DB::table('shops')->where('id', 1)->value('owner_id'));
    }

    public function test_vietnamese_fulltext_and_distinct_products(): void
    {
        $page = $this->getJson('/tim-kiem?'.http_build_query(['q' => 'áo thun', 'sort' => 'asc']))->assertOk()->json();
        $items = collect($page['data']);
        $this->assertCount(12, $items->unique('product_id'));
        $this->assertSame($items->pluck('min_price')->sort()->values()->all(), $items->pluck('min_price')->all());
        foreach ($items as $item) {
            $this->assertStringContainsString('áo thun', mb_strtolower($item['product_name']));
        }
        $this->assertNotEmpty($page['next_page_url']);
    }

    public function test_seeded_products_belong_to_the_right_catalogue_branch(): void
    {
        $categories = [
            'Áo thun' => 'Áo thun nam',
            'Nồi cơm' => 'Nồi cơm điện',
            'Tai nghe' => 'Tai nghe chụp tai',
            'Bàn phím' => 'Bàn phím cơ',
            'Giày chạy' => 'Giày chạy bộ',
            'Bình giữ nhiệt' => 'Bình giữ nhiệt inox',
            'Sổ tay' => 'Sổ tay bìa da',
            'Chuột' => 'Chuột không dây',
            'Bộ chăn' => 'Ga trải giường cotton',
            'Sách' => 'Sách cơ sở dữ liệu',
        ];
        $samples = DB::table('products as p')->join('categories as c', 'p.category_id', '=', 'c.id')
            ->whereBetween('p.id', [1, 3000])->get(['p.name', 'c.name as category']);
        foreach ($categories as $prefix => $category) {
            $group = $samples->filter(fn ($row) => str_starts_with($row->name, $prefix));
            $this->assertCount(300, $group);
            $this->assertSame([$category], $group->pluck('category')->unique()->values()->all());
        }
    }

    public function test_parent_category_includes_descendants(): void
    {
        $this->getJson('/tim-kiem?category=1')->assertOk()->assertJsonPath('total', (int) DB::scalar(
            'WITH RECURSIVE branch AS (SELECT id FROM categories WHERE id=1 UNION ALL SELECT c.id FROM categories c JOIN branch b ON c.parent_id=b.id)
            SELECT COUNT(DISTINCT product_id) FROM v_sellable_products WHERE category_id IN (SELECT id FROM branch)'
        ));
    }

    public function test_filters_apply_to_same_variant_and_prices_are_inclusive(): void
    {
        $row = DB::table('v_sellable_products')->whereIn('variant_id', DB::table('variant_attribute_values')->select('variant_id')->groupBy('variant_id')->havingRaw('count(*)>=2'))->orderBy('variant_id')->first();
        $attrs = DB::table('variant_attribute_values as v')->join('product_attributes as a', 'a.id', '=', 'v.attribute_id')->where('variant_id', $row->variant_id)->pluck('value', 'name');
        $filters = $attrs->map(fn ($v) => [$v])->all();
        $url = '/tim-kiem?'.http_build_query(['q' => $row->product_name, 'filters' => $filters, 'min' => $row->price, 'max' => $row->price]);
        $variants = collect($this->getJson($url)->assertOk()->json('data'))->pluck('variants')->flatten(1);
        $this->assertTrue($variants->contains('variant_id', $row->variant_id));
        foreach ($variants as $v) {
            $this->assertEquals($row->price, $v['price']);
            $this->assertEquals($attrs->all(), DB::table('variant_attribute_values as v')->join('product_attributes as a', 'a.id', '=', 'v.attribute_id')->where('variant_id', $v['variant_id'])->pluck('value', 'name')->all());
        }
    }

    public function test_out_of_stock_visible_and_unavailable_shops_excluded(): void
    {
        $row = DB::table('v_sellable_products')->where('stock', 0)->orderBy('variant_id')->first();
        $page = $this->getJson('/tim-kiem?'.http_build_query(['q' => $row->product_name]))->assertOk();
        $variant = collect($page->json('data'))->pluck('variants')->flatten(1)->firstWhere('variant_id', $row->variant_id);
        $this->assertNotNull($variant);
        $this->assertSame(0, $variant['stock']);
        $this->getJson('/tim-kiem')->assertJsonPath('total', (int) DB::scalar(
            "SELECT COUNT(DISTINCT p.id) FROM products p JOIN shops s ON s.id=p.shop_id JOIN users u ON u.id=s.owner_id JOIN product_variants v ON v.product_id=p.id WHERE s.status='da_duyet' AND NOT s.is_suspended AND u.locked_at IS NULL AND p.discontinued_at IS NULL AND v.discontinued_at IS NULL"
        ));
    }

    public function test_stopwords_are_required_prefixes_even_without_indexed_terms(): void
    {
        $search = fn (string $q) => $this->getJson('/tim-kiem?'.http_build_query(['q' => $q]))->assertOk();
        $search('Sổ tay bìa da Mộc An ST0017')->assertJsonPath('total', 1)->assertJsonPath('data.0.product_id', 17);
        $search('AT0011')->assertJsonPath('total', 1);
        $search('An AT0011')->assertJsonPath('total', 0);
        $expected = DB::table('v_sellable_products')->where('product_name', 'like', '% An%')->distinct()->count('product_id');
        $this->assertGreaterThan(0, $expected);
        $search('An')->assertJsonPath('total', $expected);
        $search('!!!')->assertJsonPath('total', 0);
    }

    public function test_bad_filters_rejected(): void
    {
        $this->getJson('/tim-kiem?min=200&max=100')->assertUnprocessable();
        $this->getJson('/tim-kiem?filters[bad][]=test')->assertUnprocessable();
        $this->getJson('/tim-kiem?category=999999')->assertUnprocessable();
    }

    public function test_two_values_of_one_attribute_are_alternatives(): void
    {
        $options = DB::table('product_attributes as a')
            ->join('variant_attribute_values as v', 'v.attribute_id', '=', 'a.id')
            ->join('v_sellable_products as s', fn ($join) => $join
                ->on('s.variant_id', '=', 'v.variant_id')
                ->on('s.product_id', '=', 'v.product_id'))
            ->where('a.name', 'Màu sắc')->distinct()->orderBy('v.value')->limit(2)->pluck('v.value');
        $this->assertCount(2, $options);
        $ids = DB::table('v_sellable_products as s')
            ->join('variant_attribute_values as v', fn ($join) => $join
                ->on('s.variant_id', '=', 'v.variant_id')
                ->on('s.product_id', '=', 'v.product_id'))
            ->join('product_attributes as a', 'v.attribute_id', '=', 'a.id')
            ->where('a.name', 'Màu sắc')->whereIn('v.value', $options)->distinct()->count('s.product_id');
        $this->getJson('/tim-kiem?'.http_build_query(['filters' => ['Màu sắc' => $options->all()]]))
            ->assertOk()->assertJsonPath('total', $ids);
    }

    public function test_report_login_and_logout(): void
    {
        $seller = $this->owner();
        $this->withSession(['_token' => 'test-token']);
        $this->post('/doanh-thu/dang-nhap', ['_token' => 'test-token', 'email' => $seller->email, 'password' => 'incorrect'])->assertRedirect()->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/doanh-thu/dang-nhap', ['_token' => 'test-token', 'email' => strtoupper($seller->email), 'password' => 'MatKhau@123'])->assertRedirect('/doanh-thu');
        $this->assertAuthenticatedAs($seller);
        $this->post('/doanh-thu/dang-xuat', ['_token' => session()->token()])->assertRedirect('/doanh-thu');
        $this->assertGuest();
    }

    public function test_guest_and_buyer_cannot_read_reports(): void
    {
        $this->getJson('/doanh-thu')->assertUnauthorized();
        $buyer = User::where('role', 'user')->whereNull('locked_at')->whereNotIn('id', DB::table('shops')->select('owner_id'))->firstOrFail();
        $this->actingAs($buyer)->getJson('/doanh-thu')->assertForbidden();
    }

    public function test_locked_account_loses_session(): void
    {
        $this->actingAs(User::whereNotNull('locked_at')->firstOrFail())->getJson('/doanh-thu')->assertUnauthorized();
        $this->assertGuest();
    }

    public function test_shop_is_scoped_and_reconciles_to_view(): void
    {
        $this->actingAs($this->owner());
        $this->getJson('/doanh-thu?shop=2')->assertForbidden();
        $expected = DB::table('v_shop_revenue_summary')->where('shop_id', 1)->first();
        $report = $this->getJson('/doanh-thu?'.self::PERIOD)->assertOk()->assertJsonPath('shop', 1)->json();
        $this->assertEquals($expected->total_revenue_vnd, $report['totals']['revenue']);
        $this->assertEquals($expected->completed_sub_orders, $report['details']['total']);
        $this->assertEquals($expected->total_units_sold, $report['totals']['units']);
        $this->assertSame([1], array_unique(array_column($report['details']['data'], 'shop_id')));
        $this->get('/doanh-thu')->assertOk()->assertSee('Chi tiết đơn đã nhận');
    }

    public function test_admin_all_shops_and_pagination_past_200(): void
    {
        $this->actingAs(User::where('role', 'admin')->firstOrFail());
        $r = $this->getJson('/doanh-thu?'.self::PERIOD.'&page=11')->assertOk()->json();
        $this->assertCount(20, $r['details']['data']);
        $this->assertEquals(DB::table('v_shop_revenue_summary')->sum('total_revenue_vnd'), $r['totals']['revenue']);
        $this->getJson('/doanh-thu?shop=1')->assertJsonPath('shop', 1);
        $this->get('/doanh-thu')->assertOk()->assertSee('Doanh thu theo gian hàng');
    }

    public function test_date_validation_and_empty_period(): void
    {
        $this->actingAs($this->owner());
        $this->getJson('/doanh-thu?from=2025-01-02&to=2025-01-01')->assertUnprocessable();
        $this->getJson('/doanh-thu?from=2000-01-01&to=2000-01-01')->assertJsonPath('totals.revenue', 0)->assertJsonCount(0, 'details.data');
    }

    public function test_one_day_uses_completion_date_and_locked_in_price(): void
    {
        $this->actingAs($this->owner());
        $date = substr(DB::table('sub_orders')->where('shop_id', 1)->max('completed_at'), 0, 10);
        $expected = DB::scalar("SELECT SUM(i.quantity*i.unit_price) FROM order_items i JOIN sub_orders s ON s.id=i.sub_order_id WHERE s.shop_id=1 AND s.status='da_nhan' AND DATE(s.completed_at)=?", [$date]);
        $this->getJson("/doanh-thu?from=$date&to=$date")->assertOk()->assertJsonPath('totals.revenue', (int) $expected);
    }
}
