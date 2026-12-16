<?php

namespace App\Http\Controllers;

use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(Category::query()->with('children.children.children')->orderBy('name')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $this->requireAdmin($request);
        $data = $this->validated($request);
        $this->assertUniqueAtParent($data['name'], $data['parent_id'] ?? null);
        $this->assertDepth($data['parent_id'] ?? null, 1);

        return response()->json(Category::query()->create($data), 201);
    }

    public function update(Request $request, int $category): JsonResponse
    {
        $this->requireAdmin($request);
        $model = Category::query()->findOrFail($category);
        $data = $this->validated($request);
        $parentId = array_key_exists('parent_id', $data) ? $data['parent_id'] : $model->parent_id;
        $data['parent_id'] = $parentId;
        abort_if($parentId !== null && (int) $parentId === $model->id, 422, 'Danh mục không thể tự làm cha của chính nó.');
        $this->assertUniqueAtParent($data['name'], $parentId, $model->id);
        $this->assertNoCycle($model->id, $parentId);
        $this->assertDepth($parentId, $this->subtreeHeight($model->id));
        $model->update($data);

        return response()->json($model->fresh());
    }

    public function destroy(Request $request, int $category): JsonResponse
    {
        $this->requireAdmin($request);
        $model = Category::query()->findOrFail($category);
        abort_if($model->children()->exists() || $model->products()->exists(), 409, 'Danh mục còn danh mục con hoặc sản phẩm.');
        $model->delete();

        return response()->json(['message' => 'Đã xóa danh mục.']);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:255'],
        ]);
        $data['name'] = trim($data['name']);
        abort_if($data['name'] === '', 422, 'Tên danh mục không được để trống.');
        return $data;
    }

    private function assertUniqueAtParent(string $name, ?int $parentId, ?int $ignore = null): void
    {
        $query = Category::query()->where('name', trim($name));
        $parentId === null ? $query->whereNull('parent_id') : $query->where('parent_id', $parentId);
        if ($ignore !== null) $query->where('id', '<>', $ignore);
        abort_if($query->exists(), 422, 'Tên danh mục đã tồn tại cùng cấp.');
    }

    private function assertDepth(?int $parentId, int $subtreeHeight): void
    {
        if ($parentId === null) {
            abort_if($subtreeHeight > 4, 422, 'Cây danh mục không được vượt quá 4 cấp.');
            return;
        }

        $ancestors = DB::select(
            'WITH RECURSIVE ancestors AS (
                SELECT id, parent_id, 1 AS depth FROM categories WHERE id = ?
                UNION ALL SELECT c.id, c.parent_id, a.depth + 1 FROM categories c
                INNER JOIN ancestors a ON c.id = a.parent_id WHERE a.depth < 5
            ) SELECT MAX(depth) AS depth FROM ancestors', [$parentId],
        );
        $depth = (int) ($ancestors[0]->depth ?? 0) + $subtreeHeight;
        abort_if($depth > 4, 422, 'Cây danh mục không được vượt quá 4 cấp.');
    }

    private function subtreeHeight(int $categoryId): int
    {
        $rows = DB::select(
            'WITH RECURSIVE descendants AS (
                SELECT id, 1 AS depth FROM categories WHERE id = ?
                UNION ALL SELECT c.id, d.depth + 1 FROM categories c
                INNER JOIN descendants d ON c.parent_id = d.id WHERE d.depth < 5
            ) SELECT MAX(depth) AS height FROM descendants', [$categoryId],
        );

        return (int) ($rows[0]->height ?? 1);
    }

    private function assertNoCycle(int $categoryId, ?int $parentId): void
    {
        if ($parentId === null) return;
        $rows = DB::select(
            'WITH RECURSIVE descendants AS (
                SELECT id FROM categories WHERE id = ?
                UNION ALL SELECT c.id FROM categories c INNER JOIN descendants d ON c.parent_id = d.id
            ) SELECT id FROM descendants WHERE id = ?', [$categoryId, $parentId],
        );
        abort_if($rows !== [], 422, 'Không thể chuyển danh mục xuống dưới chính nó.');
    }

    private function requireAdmin(Request $request): void
    {
        abort_unless($request->user()?->role === 'admin', 403, 'Chỉ quản trị viên được phép thực hiện thao tác này.');
    }
}
