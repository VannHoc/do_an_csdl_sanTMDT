<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title') · DT05</title>
<link rel="stylesheet" href="{{ asset('dt05.css') }}">
</head>
<body>
<header><nav>
<a class="brand" href="{{ route('search') }}"><svg width="32" height="32" viewBox="0 0 32 32" fill="none" aria-hidden="true"><rect width="32" height="32" rx="9" fill="#116557"/><path d="M7 14L10 8H22L25 14M9 16V24H23V16M15 24V18H19V24M7 14Q10 19 13 14Q16 19 19 14Q22 19 25 14" stroke="white" stroke-width="1.8" stroke-linejoin="round"/></svg>DT05</a>
<a @class(['active'=>request()->is('/','tim-kiem')]) href="{{ route('search') }}">Sản phẩm</a>
<a @class(['active'=>request()->is('doanh-thu*')]) href="{{ route('revenue') }}">Doanh thu</a>
@auth
<form class="account" method="POST" action="{{ route('revenue.logout') }}">@csrf<span>{{ auth()->user()->name }}</span><button class="link">Đăng xuất</button></form>
@endauth
</nav></header>
<main>
@if($errors->any())<p class="error" role="alert">{{ $errors->first() }}</p>@endif
@yield('content')
</main>
</body>
</html>
