@extends('khanh.layout')
@section('title','Đối soát doanh thu')
@section('content')
<h1>Đối soát doanh thu</h1>
<p class="muted">Tính theo ngày khách xác nhận đã nhận hàng (giờ Việt Nam). Mã giảm giá do sàn chi trả.</p>
<form class="panel period" action="{{ route('revenue') }}">
@if($admin)
<label>Gian hàng<select name="shop"><option value="">Toàn sàn</option>
@foreach($shops as $id=>$name)<option value="{{ $id }}" @selected($shop===$id)>{{ $name }}</option>@endforeach
</select></label>
@else
<h2>{{ $shops[$shop] }}</h2>
@endif
<label>Từ ngày<input type="date" name="from" value="{{ $from }}" required></label>
<label>Đến ngày<input type="date" name="to" value="{{ $to }}" required></label>
<button>Xem báo cáo</button>
</form>
<div class="cards metrics">
@foreach(['revenue'=>'Doanh thu','orders'=>'Đơn con đã nhận','units'=>'Sản phẩm đã bán'] as $key=>$label)
<div class="panel"><span><svg class="icon" aria-hidden="true"><use href="#{{ ['revenue'=>'money','orders'=>'order','units'=>'box'][$key] }}"/></svg>{{ $label }}</span><strong>{{ number_format($totals[$key],0,',','.') }}{{ $key==='revenue'?' ₫':'' }}</strong></div>
@endforeach
</div>
@if(!$shop && $admin)
<details class="panel breakdown">
<summary>Doanh thu theo gian hàng</summary>
<div class="scroll"><table>
<thead><tr><th>Gian hàng</th><th>Đơn con</th><th>Số lượng</th><th>Doanh thu</th></tr></thead>
<tbody>
@foreach($shops as $id=>$name)
<tr><td><a href="{{ route('revenue',compact('from','to')+['shop'=>$id]) }}">{{ $name }}</a></td><td>{{ $summary[$id]->orders ?? 0 }}</td><td>{{ $summary[$id]->units ?? 0 }}</td><td>{{ number_format($summary[$id]->revenue ?? 0,0,',','.') }} ₫</td></tr>
@endforeach
</tbody></table></div></details>
@endif
<section class="panel"><h2><svg class="icon" aria-hidden="true"><use href="#order"/></svg>Chi tiết đơn đã nhận</h2>
<div class="scroll"><table>
<thead><tr><th>Đơn con</th><th>Đơn tổng</th><th>Gian hàng</th><th>Ngày nhận</th><th>Số lượng</th><th>Tiền hàng</th></tr></thead>
<tbody>
@forelse($details as $row)
<tr><td>#{{ $row->id }}</td><td>#{{ $row->order_id }}</td><td>{{ $row->shop_name }}</td><td>{{ date('d/m/Y H:i:s',strtotime($row->completed_at)) }}</td><td>{{ $row->units }}</td><td>{{ number_format($row->revenue,0,',','.') }} ₫</td></tr>
@empty
<tr><td colspan="6">Không có đơn đã nhận trong kỳ.</td></tr>
@endforelse
</tbody></table></div>
@include('khanh.pages',['pages'=>$details])
</section>
@endsection
