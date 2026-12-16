<?php

namespace App\Http\Controllers;

use App\Models\SellableProduct;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductSearchController extends Controller
{
    public function __invoke(Request $request)
    {
        // UC02, Q03: duyệt cả nhánh danh mục, tối đa bốn cấp.
        $categories = collect(DB::select(<<<'SQL'
            WITH RECURSIVE tree AS (
                SELECT id, name, 1 AS depth, CAST(id AS CHAR(100)) AS path
                FROM categories WHERE parent_id IS NULL
                UNION ALL
                SELECT c.id, c.name, t.depth+1, CONCAT(t.path, '/', c.id)
                FROM categories c JOIN tree t ON c.parent_id=t.id WHERE t.depth<4
            ) SELECT * FROM tree ORDER BY path
        SQL));
        $facets = DB::table('product_attributes as a')
            ->join('variant_attribute_values as v', 'v.attribute_id', '=', 'a.id')
            ->join('v_sellable_products as s', fn ($join) => $join
                ->on('s.variant_id', '=', 'v.variant_id')
                ->on('s.product_id', '=', 'v.product_id'))
            ->select('a.name', 'v.value')->distinct()->orderBy('a.name')->orderBy('v.value')
            ->get()->groupBy('name')->map(fn ($rows) => $rows->pluck('value'));

        $data = $request->validate([
            'q' => 'nullable|string|max:255',
            'category' => ['nullable', 'integer', Rule::in($categories->pluck('id'))],
            'min' => 'nullable|integer|min:0|max:9223372036854775807',
            'max' => ['nullable', 'integer', 'min:0', 'max:9223372036854775807', Rule::when($request->filled('min'), 'gte:min')],
            'sort' => 'nullable|in:new,asc,desc',
            'filters' => 'sometimes|array|max:100',
            'filters.*' => 'array|min:1|max:100',
            'filters.*.*' => 'required|string|max:100',
            'page' => 'sometimes|integer|min:1|max:1000000',
        ], ['max.gte' => 'Giá tối đa phải lớn hơn hoặc bằng giá tối thiểu.',
            'category.in' => 'Danh mục không tồn tại.', 'sort.in' => 'Cách sắp xếp không hợp lệ.',
            '*.integer' => 'Vui lòng nhập số nguyên.', '*.min' => 'Giá trị nhỏ hơn mức cho phép.']);

        $variants = SellableProduct::query();
        if ($request->filled('q')) {
            $tokens = array_values(array_unique(preg_split('/[^\pL\pN]+/u', $data['q'], -1, PREG_SPLIT_NO_EMPTY)));
            // InnoDB bỏ qua từ ngắn và từ dừng như "An" trong "Mộc An".
            // Giữ điều kiện tiền tố cho các từ này tại đầu mỗi từ trong tên.
            $unindexed = DB::select(<<<'SQL'
                SELECT t.token FROM JSON_TABLE(?, '$[*]' COLUMNS(token VARCHAR(255) PATH '$')) t
                WHERE CHAR_LENGTH(t.token) < @@innodb_ft_min_token_size
                   OR CHAR_LENGTH(t.token) > @@innodb_ft_max_token_size
                   OR (@@innodb_ft_enable_stopword AND EXISTS (
                       SELECT 1 FROM information_schema.INNODB_FT_DEFAULT_STOPWORD sw
                       WHERE CONVERT(sw.value USING utf8mb4) COLLATE utf8mb4_0900_ai_ci = t.token
                   ))
            SQL, [json_encode($tokens, JSON_THROW_ON_ERROR)]);
            $fallback = array_column($unindexed, 'token');
            $indexed = array_diff($tokens, $fallback);
            $names = DB::table('products')->select('id');
            if ($indexed || ! $tokens) {
                $term = implode(' ', array_map(fn ($token) => '+'.$token.'*', $indexed));
                $names->whereFullText('name', $term, ['mode' => 'boolean']);
            }
            foreach ($fallback as $token) {
                $names->where('name', 'regexp', '(^|[^[:alnum:]])'.$token);
            }
            $variants->whereIn('product_id', $names);
        }
        if ($request->filled('category')) {
            $variants->whereIn('category_id', $categories->filter(
                fn ($row) => in_array((string) (int) $data['category'], explode('/', $row->path), true)
            )->pluck('id'));
        }
        if (isset($data['min'])) {
            $variants->where('price', '>=', $data['min']);
        }
        if (isset($data['max'])) {
            $variants->where('price', '<=', $data['max']);
        }

        // Q13: OR trong một thuộc tính, AND trên cùng một biến thể giữa các thuộc tính.
        foreach ($data['filters'] ?? [] as $name => $values) {
            if (! $facets->has($name) || array_diff($values, $facets[$name]->all())) {
                throw ValidationException::withMessages(['filters' => 'Thuộc tính hoặc giá trị không hợp lệ.']);
            }
            $variants->whereIn('variant_id', DB::table('variant_attribute_values as v')
                ->join('product_attributes as a', 'a.id', '=', 'v.attribute_id')
                ->select('v.variant_id')->where('a.name', $name)->whereIn('v.value', $values));
        }

        $products = (clone $variants)->select('product_id', 'product_name', 'shop_name', 'category_name', 'product_created_at')
            ->selectRaw('MIN(price) AS min_price, MAX(price) AS max_price, MAX(is_in_stock) AS available')
            ->groupBy('product_id', 'product_name', 'shop_name', 'category_name', 'product_created_at');
        match ($data['sort'] ?? 'new') {
            'asc' => $products->orderBy('min_price'),
            'desc' => $products->orderByDesc('min_price'),
            default => $products->orderByDesc('product_created_at'),
        };
        $products = $products->orderBy('product_id')->paginate(12)->withQueryString();
        $rows = $variants->whereIn('product_id', $products->pluck('product_id'))
            ->orderBy('price')->orderBy('variant_id')
            ->get(['product_id', 'variant_id', 'sku', 'variant_name', 'price', 'stock', 'product_specs', 'product_description'])
            ->groupBy('product_id');
        foreach ($products as $product) {
            $matches = $rows->get($product->product_id, collect());
            $product->description = $matches->first()?->product_description;
            $product->specs = json_decode($matches->first()?->product_specs ?? '{}', true);
            $product->variants = $matches->each->makeHidden(['product_specs', 'product_description']);
        }

        if ($request->expectsJson()) {
            return response()->json($products);
        }

        // Một sản phẩm có nhiều biến thể nhưng chỉ tính một lần ở mỗi cấp.
        $counts = SellableProduct::query()->select('category_id')
            ->selectRaw('COUNT(DISTINCT product_id) AS total')
            ->groupBy('category_id')->pluck('total', 'category_id');
        $categoryTotals = [];
        foreach ($categories as $node) {
            foreach (explode('/', $node->path) as $ancestor) {
                $categoryTotals[$ancestor] = ($categoryTotals[$ancestor] ?? 0) + ($counts[$node->id] ?? 0);
            }
        }
        $groups = $categories->filter(fn ($node) => $categoryTotals[$node->id] > 0
            || $node->id == ($data['category'] ?? null))
            ->groupBy(fn ($node) => explode('/', $node->path)[0]);
        $selected = $categories->firstWhere('id', $data['category'] ?? null);

        return view('khanh.search', compact('products', 'categories', 'facets', 'data', 'groups', 'categoryTotals', 'selected'));
    }
}
