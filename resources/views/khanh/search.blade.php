@extends('khanh.layout')
@section('title','Tra cứu sản phẩm')
@section('content')
<h1>Tra cứu sản phẩm</h1>
<form method="GET" action="{{ route('search') }}">
<div class="bar">
<input type="search" name="q" aria-label="Từ khóa" placeholder="Tìm theo tên sản phẩm…" maxlength="255" value="{{ $data['q'] ?? '' }}">
<select name="category" aria-label="Danh mục">
<option value="">Tất cả danh mục</option>
@foreach($categories as $category)
<option value="{{ $category->id }}" @selected(($data['category'] ?? '') == $category->id)>{{ str_repeat('— ', $category->depth-1) }}{{ $category->name }}</option>
@endforeach
</select>
<button>Tìm kiếm</button>
</div>
<div class="catalog">
<aside class="panel">
<div class="between"><h2>Bộ lọc</h2><a href="{{ route('search') }}">Xóa lọc</a></div>
<fieldset><legend>Khoảng giá (₫)</legend>
<div class="pair">
<input type="number" min="0" name="min" aria-label="Giá tối thiểu" placeholder="Từ" value="{{ $data['min'] ?? '' }}">
<input type="number" min="0" name="max" aria-label="Giá tối đa" placeholder="Đến" value="{{ $data['max'] ?? '' }}">
</div></fieldset>
@foreach($facets as $name=>$values)
<details @if($loop->first || isset($data['filters'][$name])) open @endif>
<summary>{{ $name }}</summary>
<div class="options">
@foreach($values as $value)
<label><input type="checkbox" name="filters[{{ $name }}][]" value="{{ $value }}" @checked(in_array($value,$data['filters'][$name] ?? [],true))>{{ $value }}</label>
@endforeach
</div></details>
@endforeach
<button class="wide">Áp dụng bộ lọc</button>
</aside>
<section>
<div class="between tools">
<h2>{{ number_format($products->total(),0,',','.') }} sản phẩm</h2>
<select name="sort" aria-label="Sắp xếp" onchange="this.form.requestSubmit()">
@foreach(['new'=>'Mới nhất','asc'=>'Giá thấp đến cao','desc'=>'Giá cao đến thấp'] as $key=>$label)
<option value="{{ $key }}" @selected(($data['sort'] ?? 'new')===$key)>{{ $label }}</option>
@endforeach
</select></div>
<div class="cards">
@forelse($products as $product)
<article class="panel">
<div class="between"><small>{{ $product->category_name }}</small><span @class(['badge','out'=>!$product->available])>{{ $product->available?'Còn hàng':'Hết hàng' }}</span></div>
<h3>{{ $product->product_name }}</h3>
<p class="muted">{{ $product->shop_name }}</p>
<strong>{{ number_format($product->min_price,0,',','.') }} ₫@if($product->max_price!=$product->min_price) – {{ number_format($product->max_price,0,',','.') }} ₫@endif</strong>
<details><summary>{{ count($product->variants) }} biến thể phù hợp</summary>
@foreach($product->variants as $variant)
<p><b>{{ $variant->variant_name }}</b> · {{ number_format($variant->price,0,',','.') }} ₫<br>
<small>{{ $variant->sku }} · {{ $variant->stock ? 'Còn '.$variant->stock : 'Hết hàng' }}</small></p>
@endforeach
<p>{{ $product->description }}</p>
@foreach($product->specs ?? [] as $name=>$value)
<div><small>{{ $name }}</small> {{ is_scalar($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE) }}</div>
@endforeach
</details>
</article>
@empty
<div class="empty panel">Không tìm thấy sản phẩm phù hợp. <a href="{{ route('search') }}">Xem tất cả</a></div>
@endforelse
</div>
@include('khanh.pages',['pages'=>$products])
</section></div></form>
@endsection
