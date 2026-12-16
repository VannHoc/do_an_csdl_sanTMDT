<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>@yield('title') · DT05</title>
<link rel="stylesheet" href="{{ asset('dt05.css').'?v='.filemtime(public_path('dt05.css')) }}">
</head>
<body>
<svg class="symbols" aria-hidden="true"><defs>
<symbol id="grid" viewBox="0 0 24 24"><path d="M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z"/></symbol>
<symbol id="chart" viewBox="0 0 24 24"><path d="M3 3v18h18M8 16v-5m5 5V5m5 11V8"/></symbol>
<symbol id="exit" viewBox="0 0 24 24"><path d="M10 4H4v16h6m5-13 5 5-5 5m5-5H9"/></symbol>
<symbol id="search" viewBox="0 0 24 24"><path d="M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0ZM16 16l5 5"/></symbol>
<symbol id="filter" viewBox="0 0 24 24"><path d="M3 7h3m4 0h11M3 17h11m4 0h3M10 7a2 2 0 1 1-4 0 2 2 0 1 1 4 0m8 10a2 2 0 1 1-4 0 2 2 0 1 1 4 0"/></symbol>
<symbol id="store" viewBox="0 0 24 24"><path d="M3 10l2-6h14l2 6q-3 5-6 0-3 5-6 0-3 5-6 0M5 13v7h14v-7M10 20v-5h4v5"/></symbol>
<symbol id="box" viewBox="0 0 24 24"><path d="M3 7l9-5 9 5v10l-9 5-9-5z M3 7l9 5 9-5M12 12v10M7.5 4.5l9 5"/></symbol>
<symbol id="order" viewBox="0 0 24 24"><path d="M5 3h14v18l-3-2-4 2-4-2-3 2zM9 8h6m-6 4h5"/></symbol>
<symbol id="money" viewBox="0 0 24 24"><path d="M3 6h18v12H3zM15 12a3 3 0 1 1-6 0 3 3 0 1 1 6 0M6 12h.1m11.9 0h.1"/></symbol>
</defs></svg>
<header><nav>
<a class="brand" href="{{ route('search') }}"><svg width="36" height="36" viewBox="0 0 32 32" fill="none" aria-hidden="true"><rect width="32" height="32" rx="9" fill="#354dde"/><path d="M7 14L10 8H22L25 14M9 16V24H23V16M15 24V18H19V24M7 14Q10 19 13 14Q16 19 19 14Q22 19 25 14" stroke="white" stroke-width="1.8" stroke-linejoin="round"/></svg>DT05</a>
<a @class(['active'=>request()->is('/','tim-kiem')]) href="{{ route('search') }}"><svg class="icon" aria-hidden="true"><use href="#grid"/></svg>Sản phẩm</a>
<a @class(['active'=>request()->is('doanh-thu*')]) href="{{ route('revenue') }}"><svg class="icon" aria-hidden="true"><use href="#chart"/></svg>Doanh thu</a>
@auth
<form class="account" method="POST" action="{{ route('revenue.logout') }}">@csrf<span class="avatar">{{ mb_substr(auth()->user()->name, 0, 1) }}</span><span class="user">{{ auth()->user()->name }}</span><button class="link" aria-label="Đăng xuất" title="Đăng xuất"><svg class="icon" aria-hidden="true"><use href="#exit"/></svg></button></form>
@else
<a class="signin" href="{{ route('revenue') }}">Đăng nhập</a>
@endauth
</nav></header>
<main>
@if($errors->any())<p class="error" role="alert">{{ $errors->first() }}</p>@endif
@yield('content')
</main>
</body>
</html>
