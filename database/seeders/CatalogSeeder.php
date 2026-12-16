<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CatalogSeeder extends Seeder
{
    /**
     * Sinh cây danh mục 4 cấp, 3.000 sản phẩm tiếng Việt (JSON specs + FULLTEXT),
     * thuộc tính phân loại EAV (tối đa 3 thuộc tính/SP), 9.000 biến thể không trùng tổ hợp (BR12),
     * 30 mã giảm giá toàn sàn và 2.500 dòng giỏ hàng hợp lệ (BR11).
     */
    public function run(): void
    {
        mt_srand(20261216);

        $leafCategoryIds = $this->seedCategories();
        $this->seedProductsAndVariants($leafCategoryIds);
        $this->seedCoupons();
        $this->seedCartItems();
    }

    /**
     * Tạo cây danh mục nhiều cấp (đạt độ sâu tối đa 4 cấp để phục vụ CTE đệ quy).
     *
     * @return array<string, int> ID danh mục lá theo tên duy nhất trong bộ mẫu.
     */
    private function seedCategories(): array
    {
        $tree = [
            'Điện tử & Công nghệ' => [
                'Điện thoại & Máy tính bảng' => [
                    'Điện thoại thông minh' => ['Điện thoại Android', 'Điện thoại iOS'],
                    'Máy tính bảng' => ['Máy tính bảng học tập', 'Máy tính bảng đồ họa'],
                ],
                'Laptop & Thiết bị văn phòng' => [
                    'Máy tính xách tay' => ['Laptop văn phòng', 'Laptop gaming'],
                    'Phụ kiện máy tính' => ['Bàn phím cơ', 'Chuột không dây'],
                ],
                'Âm thanh & Tai nghe' => [
                    'Tai nghe Bluetooth' => ['Tai nghe chụp tai', 'Tai nghe nhét tai'],
                ],
            ],
            'Thời trang & Phụ kiện' => [
                'Thời trang nam' => [
                    'Áo nam' => ['Áo thun nam', 'Áo sơ mi nam'],
                    'Quần nam' => ['Quần jeans nam', 'Quần kaki nam'],
                ],
                'Thời trang nữ' => [
                    'Áo & Váy nữ' => ['Áo kiểu nữ', 'Đầm công sở'],
                ],
                'Giày dép & Túi ví' => [
                    'Giày thể thao' => ['Giày chạy bộ', 'Giày đi bộ'],
                ],
            ],
            'Nhà cửa & Đời sống' => [
                'Đồ gia dụng bếp' => [
                    'Nồi & Bếp điện' => ['Nồi cơm điện', 'Nồi chiên không dầu'],
                    'Bình giữ nhiệt & Ly' => ['Bình giữ nhiệt inox'],
                ],
                'Nội thất phòng ngủ' => [
                    'Chăn ga gối' => ['Ga trải giường cotton', 'Gối cao su non'],
                ],
            ],
            'Sách & Văn phòng phẩm' => [
                'Sách kỹ năng & Giáo trình' => [
                    'Sách công nghệ thông tin' => ['Sách cơ sở dữ liệu', 'Sách lập trình web'],
                ],
                'Dụng cụ học tập' => [
                    'Bút & Sổ tay' => ['Sổ tay bìa da'],
                ],
            ],
        ];

        $assignableIds = [];

        foreach ($tree as $c1Name => $c2Map) {
            $c1Id = DB::table('categories')->insertGetId([
                'parent_id' => null,
                'name' => $c1Name,
            ]);

            foreach ($c2Map as $c2Name => $c3Map) {
                $c2Id = DB::table('categories')->insertGetId([
                    'parent_id' => $c1Id,
                    'name' => $c2Name,
                ]);

                foreach ($c3Map as $c3Name => $c4List) {
                    $c3Id = DB::table('categories')->insertGetId([
                        'parent_id' => $c2Id,
                        'name' => $c3Name,
                    ]);

                    foreach ($c4List as $c4Name) {
                        $c4Id = DB::table('categories')->insertGetId([
                            'parent_id' => $c3Id,
                            'name' => $c4Name,
                        ]);
                        $assignableIds[$c4Name] = $c4Id;
                    }
                }
            }
        }

        return $assignableIds;
    }

    /**
     * Sinh 3.000 sản phẩm, thuộc tính EAV và 9.000 biến thể (3 biến thể/SP).
     *
     * @param  array<string, int>  $categoryIds
     */
    private function seedProductsAndVariants(array $categoryIds): void
    {
        $now = Carbon::now('Asia/Ho_Chi_Minh');

        // Chỉ gian hàng đã duyệt mới tạo sản phẩm (BR02 / Q02).
        $approvedShopIds = DB::table('shops')
            ->where('status', 'da_duyet')
            ->orderBy('id')
            ->pluck('id')
            ->all();

        $templates = [
            [
                'base' => 'Áo thun cotton nam cổ tròn thoáng mát',
                'category' => 'Áo thun nam',
                'title' => 'Áo thun cotton nam cổ tròn',
                'brand' => 'Mộc Wear',
                'code' => 'AT',
                'price_range' => [95000, 320000],
                'attrs' => [
                    'Màu sắc' => ['Đen', 'Trắng', 'Xanh than', 'Xám'],
                    'Kích cỡ' => ['M', 'L', 'XL'],
                ],
                'specs' => ['Chất liệu' => '100% Cotton compact', 'Xuất xứ' => 'Việt Nam', 'Định lượng vải' => '220 GSM'],
            ],
            [
                'base' => 'Nồi cơm điện tử cao tần chống dính',
                'category' => 'Nồi cơm điện',
                'title' => 'Nồi cơm điện cao tần',
                'brand' => 'SunHome',
                'code' => 'RC',
                'price_range' => [890000, 3200000],
                'attrs' => [
                    'Dung tích' => ['1.2 Lít', '1.8 Lít'],
                    'Màu sắc' => ['Bạc', 'Đen nhám', 'Trắng sữa'],
                ],
                'specs' => ['Công suất' => '860W', 'Bảo hành' => '24 tháng', 'Xuất xứ' => 'Thái Lan'],
            ],
            [
                'base' => 'Tai nghe không dây Bluetooth chống ồn chủ động',
                'category' => 'Tai nghe chụp tai',
                'title' => 'Tai nghe Bluetooth chống ồn',
                'brand' => 'Sonic',
                'code' => 'BT',
                'price_range' => [350000, 2900000],
                'attrs' => [
                    'Màu sắc' => ['Đen', 'Trắng ngà', 'Xanh rêu'],
                    'Phiên bản' => ['Tiêu chuẩn', 'Pro sạc nhanh'],
                ],
                'specs' => ['Chuẩn kết nối' => 'Bluetooth 5.3', 'Thời lượng pin' => '32 giờ', 'Chống nước' => 'IPX5'],
            ],
            [
                'base' => 'Bàn phím cơ không dây switch êm gõ văn phòng',
                'category' => 'Bàn phím cơ',
                'title' => 'Bàn phím cơ không dây',
                'brand' => 'KeyZone',
                'code' => 'KB',
                'price_range' => [650000, 2400000],
                'attrs' => [
                    'Loại Switch' => ['Red Switch', 'Brown Switch'],
                    'Màu sắc' => ['Xám khói', 'Trắng cổ điển'],
                ],
                'specs' => ['Layout' => '75% (84 phím)', 'Kết nối' => '3 chế độ', 'Hỗ trợ' => 'Windows / macOS'],
            ],
            [
                'base' => 'Giày chạy bộ nam đế êm siêu nhẹ',
                'category' => 'Giày chạy bộ',
                'title' => 'Giày chạy bộ nam',
                'brand' => 'Stride',
                'code' => 'RUN',
                'price_range' => [420000, 1850000],
                'attrs' => [
                    'Màu sắc' => ['Đen trắng', 'Xanh dương', 'Xám bạc'],
                    'Kích cỡ' => ['40', '41', '42', '43'],
                ],
                'specs' => ['Trọng lượng' => '240g', 'Đế giày' => 'EVA đàn hồi cao', 'Bảo hành keo' => '6 tháng'],
            ],
            [
                'base' => 'Bình giữ nhiệt inox 304 nắp bật tiện lợi',
                'category' => 'Bình giữ nhiệt inox',
                'title' => 'Bình giữ nhiệt inox 304',
                'brand' => 'EcoLife',
                'code' => 'BN',
                'price_range' => [145000, 480000],
                'attrs' => [
                    'Dung tích' => ['500ml', '750ml', '1000ml'],
                    'Màu sắc' => ['Bạc', 'Xanh navy'],
                ],
                'specs' => ['Chất liệu' => 'Inox 304', 'Giữ nhiệt' => '12 giờ nóng / 24 giờ lạnh'],
            ],
            [
                'base' => 'Sổ tay bìa da cao cấp giấy dày chống lem',
                'category' => 'Sổ tay bìa da',
                'title' => 'Sổ tay bìa da',
                'brand' => 'Mộc An',
                'code' => 'ST',
                'price_range' => [65000, 210000],
                'attrs' => [
                    'Khổ giấy' => ['A5', 'B5'],
                    'Màu sắc' => ['Nâu cổ điển', 'Đen tuyền', 'Xanh cổ vịt'],
                ],
                'specs' => ['Số trang' => '200 trang', 'Định lượng giấy' => '100 GSM', 'Ruột sổ' => 'Kẻ ngang'],
            ],
            [
                'base' => 'Chuột công thái học không dây giảm đau cổ tay',
                'category' => 'Chuột không dây',
                'title' => 'Chuột không dây công thái học',
                'brand' => 'NovaTech',
                'code' => 'M',
                'price_range' => [290000, 1450000],
                'attrs' => [
                    'Màu sắc' => ['Đen', 'Xám bạc', 'Hồng phấn'],
                ],
                'specs' => ['DPI tối đa' => '4000 DPI', 'Cổng sạc' => 'USB Type-C'],
            ],
            [
                'base' => 'Bộ chăn ga cotton lụa mềm mịn thoáng khí',
                'category' => 'Ga trải giường cotton',
                'title' => 'Bộ chăn ga cotton lụa',
                'brand' => 'An Nhiên',
                'code' => 'CG',
                'price_range' => [550000, 1950000],
                'attrs' => [
                    'Kích thước giường' => ['1m6 x 2m', '1m8 x 2m'],
                    'Màu sắc' => ['Be kem', 'Xám nhạt', 'Xanh pastel'],
                ],
                'specs' => ['Thành phần' => 'Cotton Satin', 'Số món' => '4 món tiêu chuẩn'],
            ],
            [
                'base' => 'Sách thực hành thiết kế Cơ sở dữ liệu quan hệ',
                'category' => 'Sách cơ sở dữ liệu',
                'title' => 'Sách thiết kế cơ sở dữ liệu quan hệ',
                'brand' => 'Học Việt',
                'code' => 'CSDL',
                'price_range' => [120000, 390000],
                'attrs' => [], // Mẫu sản phẩm không có thuộc tính phân loại (Q13: 0-3 thuộc tính)
                'specs' => ['Nhà xuất bản' => 'NXB Khoa học & Kỹ thuật', 'Ngôn ngữ' => 'Tiếng Việt', 'Bìa' => 'Bìa mềm'],
            ],
        ];

        $shopCount = count($approvedShopIds);

        $productsBatch = [];
        for ($p = 1; $p <= 3000; $p++) {
            $tpl = $templates[($p - 1) % count($templates)];
            $brand = $tpl['brand'];
            $model = sprintf('%s%04d', $tpl['code'], $p);
            $shopId = $approvedShopIds[($p - 1) % $shopCount];
            $categoryId = $categoryIds[$tpl['category']];
            $isDiscontinued = ($p > 2940); // 60 sản phẩm ngừng bán để kiểm thử lọc/xóa mềm

            $specs = array_merge($tpl['specs'], ['Thương hiệu' => $brand, 'Mã mẫu' => $model]);

            $productsBatch[] = [
                'id' => $p,
                'shop_id' => $shopId,
                'category_id' => $categoryId,
                'name' => sprintf('%s %s %s', $tpl['title'], $brand, $model),
                'description' => "{$tpl['base']} của {$brand}, mã {$model}.",
                'specs' => json_encode($specs, JSON_UNESCAPED_UNICODE),
                'discontinued_at' => $isDiscontinued ? $now->copy()->subDays(5)->format('Y-m-d H:i:s') : null,
                'created_at' => $now->copy()->subDays(mt_rand(10, 150))->format('Y-m-d H:i:s'),
            ];

            if (count($productsBatch) === 1000) {
                DB::table('products')->insert($productsBatch);
                $productsBatch = [];
            }
        }
        if ($productsBatch !== []) {
            DB::table('products')->insert($productsBatch);
        }

        // Sinh product_attributes, product_variants (3 biến thể/SP = 9.000 biến thể) và variant_attribute_values.
        $attrId = 1;
        $variantId = 1;
        $attrsBatch = [];
        $variantsBatch = [];
        $vavBatch = [];

        for ($p = 1; $p <= 3000; $p++) {
            $tpl = $templates[($p - 1) % count($templates)];
            $shopId = $approvedShopIds[($p - 1) % $shopCount];
            $productDiscontinued = ($p > 2940);
            $attrDefs = $tpl['attrs'];

            $productAttrIds = [];
            $attrValueLists = [];
            foreach ($attrDefs as $attrName => $values) {
                $attrsBatch[] = [
                    'id' => $attrId,
                    'product_id' => $p,
                    'name' => $attrName,
                ];
                $productAttrIds[] = $attrId;
                $attrValueLists[] = $values;
                $attrId++;
            }

            // Tạo đúng 3 tổ hợp giá trị không trùng cho 3 biến thể của mỗi sản phẩm (BR12).
            $combos = $this->buildDistinctCombinations($attrValueLists, 3);
            [$minPrice, $maxPrice] = $tpl['price_range'];

            for ($vIdx = 0; $vIdx < 3; $vIdx++) {
                $combo = $combos[$vIdx];
                $variantLabel = $combo !== [] ? implode(' - ', $combo) : ('Phiên bản ' . ($vIdx + 1));
                $basePrice = (int) (round(mt_rand($minPrice, $maxPrice) / 1000) * 1000);
                if ($basePrice <= 0) {
                    $basePrice = 50000;
                }

                // Tạo một số biến thể hết hàng (stock = 0) và đúng 10 biến thể stock = 1 phục vụ kịch bản đua kho GĐ7.
                if ($variantId <= 10) {
                    $stock = 1;
                } elseif ($variantId % 25 === 0) {
                    $stock = 0;
                } else {
                    $stock = mt_rand(15, 250);
                }

                $variantsBatch[] = [
                    'id' => $variantId,
                    'product_id' => $p,
                    'shop_id' => $shopId,
                    'sku' => sprintf('S%03d-P%04d-V%d', $shopId, $p, $vIdx + 1),
                    'name' => $variantLabel,
                    'price' => $basePrice,
                    'stock' => $stock,
                    'discontinued_at' => $productDiscontinued ? $now->copy()->subDays(5)->format('Y-m-d H:i:s') : null,
                ];

                foreach ($productAttrIds as $aPos => $thisAttrId) {
                    $vavBatch[] = [
                        'variant_id' => $variantId,
                        'attribute_id' => $thisAttrId,
                        'product_id' => $p,
                        'value' => $combo[$aPos],
                    ];
                }

                $variantId++;
            }

            if (count($attrsBatch) >= 1000 || count($variantsBatch) >= 1000 || count($vavBatch) >= 1000) {
                if ($attrsBatch !== []) {
                    DB::table('product_attributes')->insert($attrsBatch);
                    $attrsBatch = [];
                }
                if ($variantsBatch !== []) {
                    DB::table('product_variants')->insert($variantsBatch);
                    $variantsBatch = [];
                }
                if ($vavBatch !== []) {
                    DB::table('variant_attribute_values')->insert($vavBatch);
                    $vavBatch = [];
                }
            }
        }

        if ($attrsBatch !== []) {
            DB::table('product_attributes')->insert($attrsBatch);
        }
        if ($variantsBatch !== []) {
            DB::table('product_variants')->insert($variantsBatch);
        }
        if ($vavBatch !== []) {
            DB::table('variant_attribute_values')->insert($vavBatch);
        }
    }

    /**
     * Sinh các tổ hợp giá trị phân loại khác nhau (tối đa $limit tổ hợp).
     *
     * @param  array<int, string[]>  $lists
     * @return array<int, string[]>
     */
    private function buildDistinctCombinations(array $lists, int $limit): array
    {
        if ($lists === []) {
            return array_fill(0, $limit, []);
        }

        $result = [[]];
        foreach ($lists as $values) {
            $next = [];
            foreach ($result as $prefix) {
                foreach ($values as $val) {
                    $next[] = array_merge($prefix, [$val]);
                }
            }
            $result = $next;
        }

        return array_slice($result, 0, $limit);
    }

    /**
     * Sinh 30 mã giảm giá toàn sàn (tiền cố định và phần trăm có trần).
     */
    private function seedCoupons(): void
    {
        $now = Carbon::now('Asia/Ho_Chi_Minh');
        $coupons = [];

        for ($c = 1; $c <= 30; $c++) {
            $isPercent = ($c % 2 === 0);
            $isExpired = ($c >= 26 && $c <= 28);
            $isInactive = ($c >= 29);

            $coupons[] = [
                'id' => $c,
                'code' => sprintf('DT05SALE%02d', $c),
                'type' => $isPercent ? 'phan_tram' : 'tien_co_dinh',
                'value' => $isPercent ? (($c % 4 + 1) * 5) : (($c % 5 + 1) * 15000),
                'max_discount' => $isPercent ? (($c % 3 + 1) * 50000) : null,
                'min_order_amount' => ($c % 4) * 100000,
                'usage_limit' => 5000,
                'used_count' => 0, // Sẽ được OrderTransactionSeeder cập nhật đúng theo dữ liệu thực tế
                'expires_at' => $isExpired
                    ? $now->copy()->subDays(mt_rand(3, 30))->format('Y-m-d H:i:s')
                    : $now->copy()->addDays(mt_rand(30, 120))->format('Y-m-d H:i:s'),
                'is_active' => $isInactive ? 0 : 1,
            ];
        }

        DB::table('coupons')->insert($coupons);
    }

    /**
     * Sinh 2.500 dòng giỏ hàng hợp lệ: chỉ lấy biến thể đang bán của shop được phép bán,
     * tồn kho > 0 và người mua không phải chủ gian hàng (BR11).
     */
    private function seedCartItems(): void
    {
        $sellableVariants = DB::table('product_variants as pv')
            ->join('products as p', 'p.id', '=', 'pv.product_id')
            ->join('shops as s', 's.id', '=', 'pv.shop_id')
            ->join('users as u', 'u.id', '=', 's.owner_id')
            ->where('s.status', 'da_duyet')
            ->where('s.is_suspended', 0)
            ->whereNull('u.locked_at')
            ->whereNull('p.discontinued_at')
            ->whereNull('pv.discontinued_at')
            ->where('pv.stock', '>', 0)
            ->select('pv.id', 's.owner_id')
            ->limit(1500)
            ->get()
            ->all();

        $buyerIds = DB::table('users')
            ->where('role', 'user')
            ->whereNull('locked_at')
            ->orderBy('id')
            ->pluck('id')
            ->all();

        $variantCount = count($sellableVariants);
        $buyerCount = count($buyerIds);
        if ($variantCount === 0 || $buyerCount === 0) {
            return;
        }

        $usedPairs = [];
        $cartRows = [];
        $cursor = 0;

        while (count($cartRows) < 2500) {
            $buyerId = $buyerIds[($cursor * 13) % $buyerCount];
            $variant = $sellableVariants[($cursor * 7 + intdiv($cursor, $buyerCount)) % $variantCount];
            $cursor++;

            if ((int) $variant->owner_id === (int) $buyerId) {
                continue; // BR11: người bán không mua hàng của chính mình
            }

            $key = $buyerId . ':' . $variant->id;
            if (isset($usedPairs[$key])) {
                continue;
            }
            $usedPairs[$key] = true;

            $cartRows[] = [
                'user_id' => $buyerId,
                'variant_id' => $variant->id,
                'quantity' => mt_rand(1, 3),
            ];
        }

        foreach (array_chunk($cartRows, 1000) as $chunk) {
            DB::table('cart_items')->insert($chunk);
        }
    }
}
