@extends('khanh.layout')
@section('title','Đăng nhập')
@section('content')
<form class="panel login" method="POST" action="{{ route('revenue.login') }}">
@csrf
<h1>Đăng nhập</h1><p class="muted">Dùng tài khoản chủ gian hàng hoặc quản trị viên để xem doanh thu.</p>
<label>Email<input required type="email" autocomplete="username" name="email"></label>
<label>Mật khẩu<input required type="password" name="password" autocomplete="current-password"></label>
<button class="wide">Xem doanh thu</button></form>
@endsection
