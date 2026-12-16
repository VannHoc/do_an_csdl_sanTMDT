<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Shop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    /** List products owned by the authenticated seller. */
    public function index(Request $request): JsonResponse
    {
        $shop = $this->sellerShop($request);

        return response()->json(
            $shop->products()->with('variants', 'category')->orderByDesc('id')->paginate(20)
        );
    }

    /** Create a product and its initial variants atomically (BR03, BR04). */
    public function store(Request $request): JsonResponse
    {
        $shop = $this->sellerShop($request);
        $data = $this->validatedProduct($request, $shop, creating: true);

        $product = DB::transaction(function () use ($shop, $data): Product {
            $variants = $data['variants'];
            $attributeNames = $data['attributes'] ?? [];
            unset($data['variants']);
            unset($data['attributes']);

            $product = $shop->products()->create($data);
            $attributes = [];
            foreach ($attributeNames as $attributeName) {
                $attribute = $product->attributes()->create(['name' => trim($attributeName)]);
                $attributes[mb_strtolower(trim($attributeName))] = (int) $attribute->id;
            }

            foreach ($variants as $variantData) {
                $values = $variantData['attributes'] ?? [];
                unset($variantData['attributes']);
                $variant = $product->variants()->create($variantData + ['shop_id' => $shop->id]);
                $attributeValues = [];
                $normalizedValues = [];
                foreach ($values as $name => $value) {
                    $normalizedValues[mb_strtolower(trim((string) $name))] = trim((string) $value);
                }
                foreach ($attributes as $normalizedName => $attributeId) {
                    $attributeValues[] = [
                        'variant_id' => $variant->id,
                        'attribute_id' => $attributeId,
                        'product_id' => $product->id,
                        'value' => $normalizedValues[$normalizedName],
                    ];
                }
                if ($attributeValues !== []) {
                    DB::table('variant_attribute_values')->insert($attributeValues);
                }
            }

            return $product;
        });

        return response()->json($product->load('variants.attributeValues.attribute', 'attributes', 'category'), 201);
    }

    /** Show only a product belonging to the authenticated seller. */
    public function show(Request $request, int $product): JsonResponse
    {
        $model = $this->ownedProduct($request, $product);

        return response()->json($model->load('variants.attributeValues.attribute', 'category', 'attributes'));
    }

    /** Update product details; variant prices remain independent snapshots for old orders (BR07). */
    public function update(Request $request, int $product): JsonResponse
    {
        $shop = $this->sellerShop($request);
        $model = $shop->products()->findOrFail($product);
        $data = $this->validatedProduct($request, $shop, creating: false);
        $model->update($data);

        return response()->json($model->fresh()->load('variants', 'category'));
    }

    /** Soft stop selling while preserving historical order references (Q02). */
    public function destroy(Request $request, int $product): JsonResponse
    {
        $model = $this->ownedProduct($request, $product);
        $model->update(['discontinued_at' => now()]);

        return response()->json(['message' => 'Sản phẩm đã ngừng bán.']);
    }

    /** Adjust stock atomically so concurrent orders and seller updates are not overwritten (UC10). */
    public function adjustStock(Request $request, int $product, int $variant): JsonResponse
    {
        $shop = $this->sellerShop($request);
        $data = $request->validate([
            'delta' => ['required', 'integer', 'between:-2147483647,2147483647', 'not_in:0'],
        ]);

        $updated = DB::transaction(function () use ($shop, $product, $variant, $data): ProductVariant {
            $model = ProductVariant::query()
                ->where('product_id', $product)
                ->where('shop_id', $shop->id)
                ->lockForUpdate()
                ->findOrFail($variant);

            $newStock = $model->stock + (int) $data['delta'];
            abort_if($newStock < 0 || $newStock > 2147483647, 422, 'Tồn kho sau điều chỉnh nằm ngoài giới hạn.');
            $model->update(['stock' => $newStock]);

            return $model->fresh();
        });

        return response()->json($updated);
    }

    public function storeVariant(Request $request, int $product): JsonResponse
    {
        $shop = $this->sellerShop($request);
        $variant = DB::transaction(function () use ($product, $shop, $request): ProductVariant {
            $parent = $shop->products()->lockForUpdate()->findOrFail($product);
            $data = $this->validatedVariant($request, $shop, $parent);
            $attributeValues = $data['attributes'] ?? [];
            unset($data['attributes']);
            $variant = $parent->variants()->create($data + ['shop_id' => $shop->id]);
            $this->saveAttributeValues($variant, $parent, $attributeValues);
            return $variant;
        });

        return response()->json($variant, 201);
    }

    public function updateVariant(Request $request, int $product, int $variant): JsonResponse
    {
        $shop = $this->sellerShop($request);
        DB::transaction(function () use ($product, $variant, $shop, $request): void {
            $parent = $shop->products()->lockForUpdate()->findOrFail($product);
            $locked = ProductVariant::query()->where('product_id', $product)->where('shop_id', $shop->id)->lockForUpdate()->findOrFail($variant);
            $data = $this->validatedVariant($request, $shop, $parent, $locked);
            $attributeValues = $data['attributes'] ?? null;
            unset($data['stock'], $data['attributes']);
            $locked->update($data);
            if ($attributeValues !== null) {
                $hasOrders = DB::table('order_items')->where('variant_id', $locked->id)->exists();
                if ($hasOrders) {
                    $currentValues = DB::table('variant_attribute_values')->where('variant_id', $locked->id)->pluck('value', 'attribute_id')->all();
                    $attributes = $parent->attributes()->get();
                    foreach ($attributes as $attribute) {
                        $submitted = $this->attributeValue($attributeValues, $attribute->name);
                        abort_unless(($currentValues[$attribute->id] ?? null) === $submitted, 409, 'Không thể sửa thuộc tính phân loại của biến thể đã có đơn.');
                    }
                }
                $this->saveAttributeValues($locked, $parent, $attributeValues);
            }
        });

        return response()->json(ProductVariant::query()->findOrFail($variant));
    }

    public function stopVariant(Request $request, int $product, int $variant): JsonResponse
    {
        $shop = $this->sellerShop($request);
        $model = ProductVariant::query()->where('product_id', $product)->where('shop_id', $shop->id)->findOrFail($variant);
        $model->update(['discontinued_at' => now()]);

        return response()->json(['message' => 'Biến thể đã ngừng bán.']);
    }

    /** Replace a product's classification schema and all variant values atomically (Q13/BR12). */
    public function setClassification(Request $request, int $product): JsonResponse
    {
        $shop = $this->sellerShop($request);
        $data = $request->validate([
            'attributes' => ['required', 'array', 'max:3'],
            'attributes.*' => ['required', 'string', 'max:50'],
            'variants' => ['required', 'array', 'min:1'],
            'variants.*.variant_id' => ['required', 'integer', 'distinct'],
            'variants.*.values' => ['required', 'array', 'max:3'],
            'variants.*.values.*' => ['required', 'string', 'max:100'],
        ]);

        $result = DB::transaction(function () use ($shop, $product, $data): Product {
            $parent = $shop->products()->lockForUpdate()->findOrFail($product);
            $variantModels = $parent->variants()->lockForUpdate()->orderBy('id')->get();
            $expectedIds = $variantModels->pluck('id')->map(fn ($id) => (int) $id)->all();
            $providedIds = collect($data['variants'])->pluck('variant_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            sort($expectedIds);
            abort_unless($providedIds === $expectedIds, 422, 'Cần cung cấp thuộc tính cho đúng toàn bộ biến thể của sản phẩm.');

            $names = array_map(static fn ($name) => trim($name), $data['attributes']);
            $normalizedNames = array_map(static fn ($name) => mb_strtolower($name), $names);
            abort_if(in_array('', $names, true) || count($normalizedNames) !== count(array_unique($normalizedNames)), 422, 'Tên thuộc tính không được để trống hoặc trùng nhau.');

            $valuesByVariant = [];
            $combinations = [];
            foreach ($data['variants'] as $row) {
                $values = [];
                foreach ($row['values'] as $name => $value) {
                    $values[mb_strtolower(trim((string) $name))] = trim($value);
                }
                $providedNames = array_keys($values);
                $requiredNames = $normalizedNames;
                sort($providedNames);
                sort($requiredNames);
                abort_unless($providedNames === $requiredNames && !in_array('', $values, true), 422, 'Mỗi biến thể cần đúng một giá trị cho từng thuộc tính.');
                $signature = array_map(fn ($name) => mb_strtolower($values[$name]), $normalizedNames);
                $key = json_encode($signature, JSON_UNESCAPED_UNICODE);
                if ($normalizedNames !== []) {
                    abort_if(isset($combinations[$key]), 422, 'Tổ hợp thuộc tính phân loại bị trùng.');
                    $combinations[$key] = true;
                }
                $valuesByVariant[(int) $row['variant_id']] = $values;
            }

            $attributes = $parent->attributes()->orderBy('id')->get();
            $hasOrders = $parent->variants()->whereExists(function ($query): void {
                $query->selectRaw('1')->from('order_items')->whereColumn('order_items.variant_id', 'product_variants.id');
            })->exists();
            if ($hasOrders) {
                $currentNames = $attributes->map(fn ($attribute) => mb_strtolower(trim($attribute->name)))->all();
                $sortedCurrentNames = $currentNames;
                $sortedRequestedNames = $normalizedNames;
                sort($sortedCurrentNames);
                sort($sortedRequestedNames);
                if ($sortedCurrentNames !== $sortedRequestedNames) {
                    abort(409, 'Không thể thay đổi thuộc tính phân loại khi sản phẩm đã có đơn.');
                }
                $attributesByName = $attributes->keyBy(fn ($attribute) => mb_strtolower(trim($attribute->name)));
                foreach ($variantModels as $variant) {
                    $current = DB::table('variant_attribute_values')->where('variant_id', $variant->id)->pluck('value', 'attribute_id')->all();
                    $variantHasOrders = DB::table('order_items')->where('variant_id', $variant->id)->exists();
                    if ($variantHasOrders) {
                        foreach ($normalizedNames as $name) {
                            $attribute = $attributesByName->get($name);
                            $submitted = $valuesByVariant[$variant->id][$name];
                            abort_unless(mb_strtolower(trim((string) ($current[$attribute->id] ?? ''))) === mb_strtolower($submitted), 409, 'Không thể sửa thuộc tính phân loại của biến thể đã có đơn.');
                        }
                    } else {
                        DB::table('variant_attribute_values')->where('variant_id', $variant->id)->delete();
                        $rows = [];
                        foreach ($normalizedNames as $name) {
                            $attribute = $attributesByName->get($name);
                            $rows[] = ['variant_id' => $variant->id, 'attribute_id' => $attribute->id, 'product_id' => $parent->id, 'value' => $valuesByVariant[$variant->id][$name]];
                        }
                        if ($rows !== []) DB::table('variant_attribute_values')->insert($rows);
                    }
                }
                return $parent->load('attributes', 'variants.attributeValues.attribute');
            }

            DB::table('variant_attribute_values')->whereIn('variant_id', $expectedIds)->delete();
            DB::table('product_attributes')->where('product_id', $parent->id)->delete();
            $attributeIds = [];
            foreach ($names as $index => $name) {
                $attributeIds[$normalizedNames[$index]] = (int) $parent->attributes()->create(['name' => $name])->id;
            }
            $rows = [];
            foreach ($variantModels as $variant) {
                foreach ($attributeIds as $name => $attributeId) {
                    $rows[] = ['variant_id' => $variant->id, 'attribute_id' => $attributeId, 'product_id' => $parent->id, 'value' => $valuesByVariant[$variant->id][$name]];
                }
            }
            if ($rows !== []) DB::table('variant_attribute_values')->insert($rows);

            return $parent->fresh()->load('attributes', 'variants.attributeValues.attribute');
        });

        return response()->json($result);
    }

    private function sellerShop(Request $request): Shop
    {
        $user = $request->user();
        abort_unless($user, 401, 'Bạn cần đăng nhập.');
        abort_if($user->locked_at !== null, 403, 'Tài khoản đang bị khóa.');

        $shop = $user->shop;
        abort_unless($shop, 403, 'Tài khoản chưa có gian hàng.');
        abort_unless($shop->status === 'da_duyet', 403, 'Gian hàng chưa được duyệt.');

        return $shop;
    }

    private function ownedProduct(Request $request, int $product): Product
    {
        return $this->sellerShop($request)->products()->with('variants')->findOrFail($product);
    }

    /** @return array<string, mixed> */
    private function validatedProduct(Request $request, Shop $shop, bool $creating): array
    {
        $rules = [
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'specs' => ['nullable', 'array', 'max:20'],
            'specs.*' => ['string', 'max:255'],
        ];

        if ($creating) {
            $rules['attributes'] = ['nullable', 'array', 'max:3'];
            $rules['attributes.*'] = ['required', 'string', 'max:50'];
            $rules['variants'] = ['required', 'array', 'min:1'];
            $rules['variants.*.sku'] = [
                'required', 'string', 'max:100',
                Rule::unique('product_variants', 'sku')->where('shop_id', $shop->id),
            ];
            $rules['variants.*.name'] = ['required', 'string', 'max:255'];
            $rules['variants.*.price'] = ['required', 'integer', 'min:1'];
            $rules['variants.*.stock'] = ['required', 'integer', 'min:0'];
            $rules['variants.*.attributes'] = ['nullable', 'array', 'max:3'];
            $rules['variants.*.attributes.*'] = ['required', 'string', 'max:100'];
        }

        $validator = Validator::make($request->all(), $rules);
        $validator->after(static function ($validator) use ($request, $creating): void {
            $specs = $request->input('specs');
            foreach (is_array($specs) ? array_keys($specs) : [] as $name) {
                if (mb_strlen((string) $name) > 50) {
                    $validator->errors()->add('specs', 'Tên thông số không được vượt quá 50 ký tự.');
                    break;
                }
            }

            if ($creating) {
                $names = array_values(array_map(static fn ($name) => trim((string) $name), (array) $request->input('attributes', [])));
                $normalizedNames = array_map('mb_strtolower', $names);
                if (count($normalizedNames) !== count(array_unique($normalizedNames))) {
                    $validator->errors()->add('attributes', 'Tên thuộc tính phân loại không được trùng nhau.');
                }
                foreach ((array) $request->input('variants', []) as $index => $variant) {
                    $values = (array) ($variant['attributes'] ?? []);
                    $normalizedValues = [];
                    foreach ($values as $name => $value) {
                        $normalizedValues[mb_strtolower(trim((string) $name))] = trim((string) $value);
                        if (trim((string) $value) === '') {
                            $validator->errors()->add("variants.{$index}.attributes", 'Giá trị thuộc tính không được để trống.');
                        }
                    }
                    $providedNames = array_keys($normalizedValues);
                    sort($providedNames);
                    $expectedNames = $normalizedNames;
                    sort($expectedNames);
                    if ($providedNames !== $expectedNames) {
                        $validator->errors()->add("variants.{$index}.attributes", 'Mỗi biến thể cần đúng một giá trị cho từng thuộc tính phân loại.');
                    }
                }
            }
        });

        $validated = $validator->validate();
        if ($creating && !empty($validated['attributes'])) {
            $names = array_map(static fn ($name) => trim($name), $validated['attributes']);
            $combinations = [];
            foreach ($validated['variants'] as $index => $variant) {
                $values = [];
                foreach (($variant['attributes'] ?? []) as $name => $value) {
                    $values[mb_strtolower(trim((string) $name))] = $value;
                }
                $signature = [];
                foreach ($names as $name) $signature[] = mb_strtolower(trim((string) ($values[mb_strtolower($name)] ?? '')));
                $key = json_encode($signature, JSON_UNESCAPED_UNICODE);
                if (isset($combinations[$key])) {
                    abort(422, 'Hai biến thể trong cùng sản phẩm không được trùng tổ hợp thuộc tính phân loại.');
                }
                $combinations[$key] = true;
            }
        }

        return $validated;
    }

    /** @return array<string, mixed> */
    private function validatedVariant(Request $request, Shop $shop, Product $product, ?ProductVariant $current = null): array
    {
        $skuRule = Rule::unique('product_variants', 'sku')->where('shop_id', $shop->id);
        if ($current) {
            $skuRule->ignore($current->id);
        }

        $attributes = $product->attributes()->get();
        $validated = $request->validate([
            'sku' => ['required', 'string', 'max:100', $skuRule],
            'name' => ['required', 'string', 'max:255'],
            'price' => ['required', 'integer', 'min:1'],
            'stock' => [$current ? 'sometimes' : 'required', 'integer', 'min:0', 'max:2147483647'],
            'attributes' => [$attributes->isNotEmpty() ? ($current ? 'sometimes' : 'required') : 'prohibited', 'array'],
            'attributes.*' => ['required', 'string', 'max:100'],
        ]);

        if (array_key_exists('attributes', $validated)) {
            $normalized = [];
            foreach ($validated['attributes'] as $name => $value) {
                $normalized[mb_strtolower(trim((string) $name))] = trim((string) $value);
            }
            $expected = $attributes->map(fn ($attribute) => mb_strtolower(trim($attribute->name)))->all();
            $provided = array_keys($normalized);
            sort($expected);
            sort($provided);
            abort_if($provided !== $expected || in_array('', $normalized, true), 422, 'Mỗi biến thể cần đúng một giá trị hợp lệ cho từng thuộc tính phân loại.');

            $combination = DB::table('product_variants as v')->where('v.product_id', $product->id);
            if ($current) $combination->where('v.id', '<>', $current->id);
            foreach ($attributes as $attribute) {
                $normalizedName = mb_strtolower(trim($attribute->name));
                $value = $normalized[$normalizedName];
                $alias = 'vav_' . (int) $attribute->id;
                $combination->whereExists(function ($query) use ($attribute, $value, $alias): void {
                    $query->selectRaw('1')->from('variant_attribute_values as ' . $alias)
                        ->whereColumn($alias . '.variant_id', 'v.id')
                        ->where($alias . '.attribute_id', $attribute->id)
                        ->whereRaw('LOWER(TRIM(' . $alias . '.value)) = ?', [$value]);
                });
            }
            abort_if($attributes->isNotEmpty() && $combination->exists(), 422, 'Tổ hợp thuộc tính này đã thuộc về một biến thể khác.');
        }

        return $validated;
    }

    private function attributeValue(array $values, string $attributeName): string
    {
        $normalizedName = mb_strtolower(trim($attributeName));
        foreach ($values as $name => $value) {
            if (mb_strtolower(trim((string) $name)) === $normalizedName) return trim((string) $value);
        }
        return '';
    }

    private function saveAttributeValues(ProductVariant $variant, Product $product, array $values): void
    {
        $attributes = $product->attributes()->get();
        if ($attributes->isEmpty()) return;
        $rows = [];
        foreach ($attributes as $attribute) {
            $rows[] = [
                'variant_id' => $variant->id,
                'attribute_id' => $attribute->id,
                'product_id' => $product->id,
                'value' => $this->attributeValue($values, $attribute->name),
            ];
        }
        DB::table('variant_attribute_values')->where('variant_id', $variant->id)->delete();
        DB::table('variant_attribute_values')->insert($rows);
    }
}
