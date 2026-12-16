@extends('khanh.layout')
@section('title','Tra cứu sản phẩm')
@section('content')
<h1>Khám phá sản phẩm</h1>
<form method="GET" action="{{ route('search') }}">
<div class="bar">
<div class="query"><svg class="icon" aria-hidden="true"><use href="#search"/></svg><input type="search" name="q" aria-label="Từ khóa" placeholder="Tìm theo tên sản phẩm…" maxlength="255" value="{{ $data['q'] ?? '' }}">
</div>
<select name="category" aria-label="Danh mục">
<option value="">Tất cả danh mục</option>
@foreach($groups as $rootId => $branch)
<optgroup label="{{ $categories->firstWhere('id',$rootId)->name }}">
@foreach($branch as $category)
<option value="{{ $category->id }}" @selected($selected?->id === $category->id)>{{ $category->depth === 1 ? 'Tất cả · ' : str_repeat('　', $category->depth-2) }}{{ $category->name }} ({{ $categoryTotals[$category->id] }})</option>
@endforeach
</optgroup>
@endforeach
</select>
<button>Tìm kiếm</button>
</div>
<div class="quick" role="navigation" aria-label="Nhóm danh mục">
<a href="{{ route('search',request()->only('q','sort')) }}" @if(!$selected) aria-current="page" @endif>Tất cả</a>
@foreach($categories->where('depth',1) as $root)
@if($categoryTotals[$root->id])
<a href="{{ route('search', ['category'=>$root->id]+request()->only('q','sort')) }}" @if($selected && (int)explode('/',$selected->path)[0]===$root->id) aria-current="page" @endif>{{ $root->name }}</a>
@endif
@endforeach
</div>
<div class="catalog">
<details class="panel filters" open><summary class="mobile">Bộ lọc tìm kiếm</summary>
<div class="between"><h2><svg class="icon" aria-hidden="true"><use href="#filter"/></svg>Bộ lọc</h2><a href="{{ route('search') }}">Xóa lọc</a></div>
<fieldset><legend>Khoảng giá (₫)</legend>
<div class="pair">
<input type="number" min="0" name="min" aria-label="Giá tối thiểu" placeholder="Từ" value="{{ $data['min'] ?? '' }}">
<input type="number" min="0" name="max" aria-label="Giá tối đa" placeholder="Đến" value="{{ $data['max'] ?? '' }}">
</div></fieldset>
@foreach($facets->sortBy(fn($values,$name) => match($name){'Màu sắc'=>0,'Kích cỡ'=>1,default=>2}) as $name=>$values)
<details @if(($loop->index<2) || isset($data['filters'][$name])) open @endif>
<summary>{{ $name }}</summary>
<div class="options">
@foreach($values as $value)
<label><input type="checkbox" name="filters[{{ $name }}][]" value="{{ $value }}" @checked(in_array($value,$data['filters'][$name] ?? [],true))>
@if($name === 'Màu sắc')
@php
    $swatch = [
        'Bạc'=>'#c5ccd6','Be kem'=>'#f1dfbe','Đen'=>'#191d26','Đen nhám'=>'#35383f',
        'Đen trắng'=>'linear-gradient(120deg,#111 50%,white 50%)','Đen tuyền'=>'#050505',
        'Hồng phấn'=>'#fac1d2','Nâu cổ điển'=>'#89513c','Trắng cổ điển'=>'#fff',
        'Trắng ngà'=>'#fffbe6','Trắng sữa'=>'#fff9f0','Xám bạc'=>'#a0a8b0',
        'Xám khói'=>'#717986','Xám nhạt'=>'#d9dce2','Xanh cổ vịt'=>'#137885',
        'Xanh navy'=>'#142e61','Xanh pastel'=>'#92c7ed'
    ][$value] ?? null;
@endphp
@if($swatch)<i class="swatch" style="background:{{ $swatch }}"></i>@endif
@endif
{{ $value }}</label>
@endforeach
</div></details>
@endforeach
<div class="apply"><button class="wide">Áp dụng bộ lọc</button></div>
</details>
<section>
<div class="between tools">
<h2>{{ number_format($products->total(),0,',','.') }} sản phẩm</h2>
<label class="sort">Sắp xếp theo <select name="sort" aria-label="Sắp xếp" onchange="this.form.requestSubmit()">
@foreach(['new'=>'Mới nhất','asc'=>'Giá thấp đến cao','desc'=>'Giá cao đến thấp'] as $key=>$label)
<option value="{{ $key }}" @selected(($data['sort'] ?? 'new')===$key)>{{ $label }}</option>
@endforeach
</select></label></div>
<div class="cards">
@forelse($products as $product)
@php
    // Dữ liệu mẫu chưa có ảnh. Các ô trong ảnh minh họa được đánh số theo hàng.
    $photo = match (true) {
        str_starts_with($product->product_name, 'Sổ tay') => $product->product_id % 4 === 3 ? 0 : 10,
        str_starts_with($product->product_name, 'Nồi cơm') => 1,
        str_starts_with($product->product_name, 'Giày') => $product->product_id % 4 === 3 ? 2 : 11,
        str_starts_with($product->product_name, 'Áo thun') => 3,
        str_starts_with($product->product_name, 'Tai nghe') => 4,
        str_starts_with($product->product_name, 'Bàn phím') => 5,
        str_starts_with($product->product_name, 'Bình giữ nhiệt') => 6,
        str_starts_with($product->product_name, 'Chuột') => 7,
        str_starts_with($product->product_name, 'Bộ chăn') => 8,
        str_starts_with($product->product_name, 'Sách') => 9,
        default => null
    };
@endphp
<article class="panel">
<div class="visual" title="Ảnh minh họa">
@if($photo !== null)
<div class="photo" style="--col:{{ $photo % 4 }};--row:{{ intdiv($photo,4) }}"></div>
@else
<svg class="icon" aria-hidden="true"><use href="#box"/></svg>
@endif
<span @class(['badge','out'=>!$product->available])>{{ $product->available?'Còn hàng':'Hết hàng' }}</span></div>
<div class="info">
<a class="category" href="{{ route('search',['category'=>$product->category_id]) }}">{{ $product->category_name }}</a>
<h3>{{ $product->product_name }}</h3>
<p class="muted"><svg class="icon" aria-hidden="true"><use href="#store"/></svg>{{ $product->shop_name }}</p>
<strong>{{ number_format($product->min_price,0,',','.') }} ₫@if($product->max_price!=$product->min_price) – {{ number_format($product->max_price,0,',','.') }} ₫@endif</strong>
<details><summary>{{ count($product->variants) }} sản phẩm cùng loại</summary>
@foreach($product->variants as $variant)
<p><b>{{ $variant->variant_name }}</b> · {{ number_format($variant->price,0,',','.') }} ₫<br>
<small>{{ $variant->sku }} · {{ $variant->stock ? 'Còn '.$variant->stock : 'Hết hàng' }}</small></p>
@endforeach
<p>{{ $product->description }}</p>
@foreach($product->specs ?? [] as $name=>$value)
<div><small>{{ $name }}</small> {{ is_scalar($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE) }}</div>
@endforeach
</details>
</div></article>
@empty
<div class="empty panel">Không tìm thấy sản phẩm phù hợp. <a href="{{ route('search') }}">Xem tất cả</a></div>
@endforelse
</div>
@include('khanh.pages',['pages'=>$products])
</section></div></form>
<p class="footnote">Ảnh minh họa theo loại sản phẩm.</p>
<script>
const filters = document.querySelector('.filters');
const compact = matchMedia('(max-width: 760px)');
function updateFilters() { filters.open = !compact.matches; }
compact.addEventListener('change', updateFilters);
updateFilters();
</script>
@endsection
