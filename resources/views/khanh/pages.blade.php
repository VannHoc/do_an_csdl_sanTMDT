@if($pages->hasPages())
<nav class="pager" aria-label="Phân trang">
@if($pages->previousPageUrl())<a href="{{ $pages->previousPageUrl() }}">← Trước</a>@endif
<span>Trang {{ $pages->currentPage() }} / {{ $pages->lastPage() }}</span>
@if($pages->nextPageUrl())<a href="{{ $pages->nextPageUrl() }}">Tiếp →</a>@endif
</nav>
@endif
