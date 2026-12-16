<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CatalogController extends Controller
{
    /** Public product search with full-text, category subtree, price filters, and sorting (UC02). */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'min_price' => ['nullable', 'integer', 'min:1'],
            'max_price' => ['nullable', 'integer', 'min:1', 'gte:min_price'],
            'sort' => ['nullable', 'in:price_asc,price_desc,newest'],
            'attribute_filters' => ['nullable', 'array', 'max:3'],
            'attribute_filters.*.name' => ['required', 'string', 'max:50'],
            'attribute_filters.*.values' => ['required', 'array', 'min:1', 'max:20'],
            'attribute_filters.*.values.*' => ['required', 'string', 'max:100'],
        ]);

        $categoryIds = null;
        if (!empty($data['category_id'])) {
            $rows = DB::select(
                'WITH RECURSIVE category_tree AS (
                    SELECT id, 1 AS depth FROM categories WHERE id = ?
                    UNION ALL
                    SELECT c.id, ct.depth + 1 FROM categories c
                    INNER JOIN category_tree ct ON c.parent_id = ct.id WHERE ct.depth < 4
                ) SELECT id FROM category_tree',
                [(int) $data['category_id']],
            );
            $categoryIds = array_map(static fn ($row) => (int) $row->id, $rows);
        }

        $matchingVariants = DB::table('product_variants as v')
            ->selectRaw('MIN(v.price)')
            ->whereColumn('v.product_id', 'p.id')
            ->whereNull('v.discontinued_at')
            ->when(isset($data['min_price']), fn ($query) => $query->where('v.price', '>=', $data['min_price']))
            ->when(isset($data['max_price']), fn ($query) => $query->where('v.price', '<=', $data['max_price']));

        $query = Product::query()->from('products as p')
            ->join('shops as s', 's.id', '=', 'p.shop_id')
            ->join('users as owner', 'owner.id', '=', 's.owner_id')
            ->whereNull('p.discontinued_at')
            ->where('s.status', 'da_duyet')
            ->where('s.is_suspended', false)
            ->whereNull('owner.locked_at')
            ->whereExists(function ($subquery) use ($data): void {
                $subquery->selectRaw('1')->from('product_variants as active_variant')
                    ->whereColumn('active_variant.product_id', 'p.id')
                    ->whereNull('active_variant.discontinued_at')
                    ->when(isset($data['min_price']), fn ($q) => $q->where('active_variant.price', '>=', $data['min_price']))
                    ->when(isset($data['max_price']), fn ($q) => $q->where('active_variant.price', '<=', $data['max_price']));
            })
            ->when(isset($data['q']) && trim($data['q']) !== '', function ($builder) use ($data): void {
                $builder->whereRaw('MATCH(p.name) AGAINST (? IN NATURAL LANGUAGE MODE)', [trim($data['q'])]);
            })
            ->when($categoryIds !== null, fn ($builder) => $builder->whereIn('p.category_id', $categoryIds))
            ->when(!empty($data['attribute_filters']), function ($builder) use ($data): void {
                $builder->whereExists(function ($variantQuery) use ($data): void {
                    $variantQuery->selectRaw('1')->from('product_variants as filter_variant')
                        ->whereColumn('filter_variant.product_id', 'p.id')
                        ->whereNull('filter_variant.discontinued_at');
                    $this->addAttributeFilterExists($variantQuery, $data['attribute_filters'], 'filter_variant');
                });
            })
            ->select(['p.id', 'p.shop_id', 'p.category_id', 'p.name', 'p.description', 'p.specs', 'p.created_at', 's.name as shop_name'])
            ->selectSub($matchingVariants, 'min_matching_price');

        match ($data['sort'] ?? 'newest') {
            'price_asc' => $query->orderBy('min_matching_price')->orderBy('p.id'),
            'price_desc' => $query->orderByDesc('min_matching_price')->orderBy('p.id'),
            default => $query->orderByDesc('p.created_at')->orderByDesc('p.id'),
        };

        $products = $query->paginate(20)->withQueryString();
        $ids = $products->getCollection()->pluck('id')->all();
        $variantQuery = DB::table('product_variants as filter_variant')->whereIn('filter_variant.product_id', $ids)->whereNull('filter_variant.discontinued_at')
            ->when(isset($data['min_price']), fn ($q) => $q->where('filter_variant.price', '>=', $data['min_price']))
            ->when(isset($data['max_price']), fn ($q) => $q->where('filter_variant.price', '<=', $data['max_price']));
        if (!empty($data['attribute_filters'])) {
            $this->addAttributeFilterExists($variantQuery, $data['attribute_filters'], 'filter_variant');
        }
        $variants = $variantQuery
            ->select(['id', 'product_id', 'sku', 'name', 'price', 'stock'])->orderBy('id')->get()->groupBy('product_id');
        $products->getCollection()->transform(function (Product $product) use ($variants): Product {
            $product->setRelation('variants', $variants->get($product->id, collect())->values());
            return $product;
        });

        return response()->json($products);
    }

    private function addAttributeFilterExists($query, array $filters, string $variantAlias): void
    {
        foreach ($filters as $index => $filter) {
            $alias = 'filter_value_' . $index;
            $attributeAlias = 'filter_attribute_' . $index;
            $values = array_map(static fn ($value) => mb_strtolower(trim((string) $value)), $filter['values']);
            $query->whereExists(function ($valueQuery) use ($filter, $alias, $attributeAlias, $variantAlias, $values): void {
                $valueQuery->selectRaw('1')->from('variant_attribute_values as ' . $alias)
                    ->join('product_attributes as ' . $attributeAlias, $attributeAlias . '.id', '=', $alias . '.attribute_id')
                    ->whereColumn($alias . '.variant_id', $variantAlias . '.id')
                    ->whereRaw('LOWER(TRIM(' . $attributeAlias . '.name)) = ?', [mb_strtolower(trim($filter['name']))])
                    ->whereIn(DB::raw('LOWER(TRIM(' . $alias . '.value))'), $values);
            });
        }
    }
}
