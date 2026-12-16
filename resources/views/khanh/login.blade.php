@extends('khanh.layout')
@section('title','Đăng nhập')
@section('content')
<form class="panel login" method="POST" action="{{ route('revenue.login') }}">
@csrf
<div class="login-icon"><svg class="icon" aria-hidden="true"><use href="#chart"/></svg></div><h1>Đăng nhập</h1><p class="muted">Dùng tài khoản chủ gian hàng hoặc quản trị viên để xem doanh thu.</p>
<label>Email<input required type="email" autocomplete="username" name="email" placeholder="ten@example.com"></label>
<label>Mật khẩu<input required type="password" name="password" placeholder="Nhập mật khẩu" autocomplete="current-password"></label>
<button class="wide">Xem doanh thu</button></form>
@endsection
