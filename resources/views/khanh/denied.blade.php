@extends('khanh.layout')
@section('title','Quyền xem doanh thu')
@section('content')
<div class="panel login"><h2>Tài khoản chưa có gian hàng</h2>
<p>Chỉ chủ gian hàng và quản trị viên được xem báo cáo.</p><a href="{{ route('search') }}">Tra cứu sản phẩm</a></div>
@endsection
