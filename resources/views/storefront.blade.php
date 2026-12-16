<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>DT05 — Sàn thương mại điện tử</title>
    <style>
        :root { color-scheme: light; font-family: system-ui, sans-serif; color: #142235; background: #f4f7fb; }
        body { max-width: 1080px; margin: 0 auto; padding: 24px; }
        header, section { background: white; border: 1px solid #dce4ef; border-radius: 12px; padding: 20px; margin-bottom: 16px; }
        h1, h2 { margin: 0 0 14px; } h1 { font-size: 1.55rem; }
        .row { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }
        input, textarea, select, button { font: inherit; padding: 9px 11px; border: 1px solid #b9c7d8; border-radius: 8px; }
        input, textarea { min-width: 180px; } button { background: #175b91; color: white; border: 0; cursor: pointer; }
        button.secondary { background: #526578; } .grid { display: grid; grid-template-columns: repeat(auto-fit,minmax(240px,1fr)); gap: 12px; }
        article { border: 1px solid #dce4ef; border-radius: 10px; padding: 14px; } small, .muted { color: #526578; }
        pre { white-space: pre-wrap; overflow-wrap: anywhere; background: #101b2a; color: #dce9f7; padding: 14px; border-radius: 8px; }
        #notice { position: sticky; top: 8px; padding: 10px; background: #fff4cf; border-radius: 8px; display: none; z-index: 2; }
    </style>
</head>
<body>
<div id="notice" role="status"></div>
<header>
    <h1>DT05 · Sàn thương mại nhiều người bán</h1>
    <p class="muted">Tìm hàng, quản lý giỏ và thử đặt đơn. API được mô tả trong OpenAPI.</p>
    <a href="/openapi.yaml">Tải tài liệu OpenAPI</a>
</header>
<section>
    <h2>Tài khoản</h2>
    <div class="row">
        <form id="login" class="row">
            <input name="email" type="email" placeholder="Email" required>
            <input name="password" type="password" placeholder="Mật khẩu" required>
            <button>Đăng nhập</button>
        </form>
        <form id="register" class="row">
            <input name="name" placeholder="Tên" required>
            <input name="email" type="email" placeholder="Email mới" required>
            <input name="password" type="password" placeholder="Mật khẩu (≥ 8 ký tự)" required>
            <input name="password_confirmation" type="password" placeholder="Nhập lại mật khẩu" required>
            <button class="secondary">Đăng ký</button>
        </form>
        <button id="logout" class="secondary">Đăng xuất</button>
    </div>
</section>
<section>
    <h2>Tìm sản phẩm</h2>
    <form id="search" class="row">
        <input name="q" placeholder="Từ khóa">
        <input name="category_id" type="number" min="1" placeholder="ID danh mục">
        <input name="min_price" type="number" min="1" placeholder="Giá từ">
        <input name="max_price" type="number" min="1" placeholder="Giá đến">
        <select name="sort"><option value="newest">Mới nhất</option><option value="price_asc">Giá tăng</option><option value="price_desc">Giá giảm</option></select>
        <button>Tìm</button>
    </form>
    <div id="products" class="grid" style="margin-top:14px"></div>
</section>
<section>
    <h2>Giỏ hàng</h2>
    <button id="load-cart" class="secondary">Tải giỏ</button>
    <div id="cart" class="grid" style="margin-top:14px"></div>
    <form id="checkout" class="row" style="margin-top:14px">
        <input name="receiver_name" placeholder="Người nhận" required>
        <input name="receiver_phone" placeholder="Số điện thoại" pattern="[0-9]{10,11}" required>
        <input name="receiver_address" placeholder="Địa chỉ nhận" required>
        <input name="coupon_code" placeholder="Mã giảm giá (không bắt buộc)">
        <button>Đặt hàng</button>
    </form>
    <div id="order"></div>
</section>
<section>
    <h2>Bảng gọi API để thử các vai trò</h2>
    <p class="muted">Đăng nhập bằng tài khoản buyer, seller hoặc admin rồi gọi endpoint cùng origin. Body nhận JSON; GET/DELETE có thể để trống.</p>
    <form id="api-console">
        <div class="row">
            <select name="method"><option>GET</option><option>POST</option><option>PUT</option><option>PATCH</option><option>DELETE</option></select>
            <input name="url" style="flex:1" value="/my-shop" required>
        </div>
        <textarea name="body" style="width:100%;height:120px;margin-top:10px" placeholder='{"name":"..."}'></textarea>
        <button style="margin-top:8px">Gửi yêu cầu</button>
    </form>
    <pre id="api-result" aria-live="polite">Phản hồi sẽ hiện ở đây.</pre>
</section>
<script>
const csrf = document.querySelector('meta[name="csrf-token"]').content;
const notice = document.querySelector('#notice');
let currentCartItems = [];
async function call(url, method='GET', body=null) {
    const response = await fetch(url, {method, credentials:'same-origin', headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':csrf}, body:body ? JSON.stringify(body) : null});
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(data.message || Object.values(data.errors || {}).flat().join(' ') || `HTTP ${response.status}`);
    return data;
}
function report(message) { notice.textContent = message; notice.style.display = 'block'; setTimeout(() => notice.style.display='none', 4500); }
function formData(form) { return Object.fromEntries(new FormData(form).entries()); }
document.querySelector('#login').addEventListener('submit', async e => { e.preventDefault(); try { await call('/login','POST',formData(e.currentTarget)); report('Đăng nhập thành công.'); await loadCart(); } catch (err) { report(err.message); } });
document.querySelector('#register').addEventListener('submit', async e => { e.preventDefault(); try { await call('/register','POST',formData(e.currentTarget)); report('Đăng ký thành công.'); await loadCart(); } catch (err) { report(err.message); } });
document.querySelector('#logout').addEventListener('click', async () => { try { await call('/logout','POST',{}); document.querySelector('#cart').replaceChildren(); report('Đã đăng xuất.'); } catch (err) { report(err.message); } });
document.querySelector('#search').addEventListener('submit', async e => { e.preventDefault(); const params = new URLSearchParams(Object.entries(formData(e.currentTarget)).filter(([,v]) => v !== '')); try { const data = await call('/products?'+params); const host = document.querySelector('#products'); host.replaceChildren(); data.data.forEach(p => { const card = document.createElement('article'); card.innerHTML = `<strong></strong><p class="muted"></p><div></div>`; card.querySelector('strong').textContent = p.name; card.querySelector('p').textContent = `${p.shop_name} · từ ${Number(p.min_matching_price).toLocaleString('vi-VN')} ₫`; const variants = card.querySelector('div'); p.variants.forEach(v => { const row = document.createElement('p'); row.textContent = `${v.name} · ${Number(v.price).toLocaleString('vi-VN')} ₫ · kho ${v.stock} `; if (v.stock > 0) { const btn = document.createElement('button'); btn.textContent='Thêm giỏ'; btn.onclick=async()=>{try{await call('/cart/items','POST',{variant_id:v.id,quantity:1}); report('Đã thêm vào giỏ.'); await loadCart();}catch(err){report(err.message);}}; row.append(btn); } variants.append(row); }); host.append(card); }); } catch(err) { report(err.message); } });
async function loadCart(){ try{ const data=await call('/cart/items'); currentCartItems=data.items; const host=document.querySelector('#cart'); host.replaceChildren(); data.items.forEach(item=>{const card=document.createElement('article'); card.textContent=`${item.product_name} · ${item.variant_name} · SL ${item.quantity} · ${Number(item.price).toLocaleString('vi-VN')} ₫`; host.append(card);}); }catch(err){report(err.message);} }
document.querySelector('#load-cart').addEventListener('click',loadCart);
document.querySelector('#checkout').addEventListener('submit',async e=>{e.preventDefault();const body=formData(e.currentTarget);if(!body.coupon_code)delete body.coupon_code;body.expected_prices=currentCartItems.map(item=>({variant_id:item.variant_id,price:item.price}));try{const order=await call('/orders','POST',body);const host=document.querySelector('#order');host.replaceChildren();const title=document.createElement('p');title.textContent=`Đơn #${order.id} · tổng giảm ${Number(order.discount_amount).toLocaleString('vi-VN')} ₫`;host.append(title);for(const result of ['thanh_cong','that_bai']){const btn=document.createElement('button');btn.textContent=result==='thanh_cong'?'Thanh toán thành công':'Thanh toán thất bại';btn.className=result==='that_bai'?'secondary':'';btn.onclick=async()=>{try{const payment=await call(`/orders/${order.id}/payment`,'POST',{result});report(`Kết quả: ${payment.result} · ${Number(payment.amount).toLocaleString('vi-VN')} ₫`);await loadCart();}catch(err){report(err.message);}};host.append(btn);}report('Đặt hàng thành công. Chọn kết quả thanh toán giả lập.');await loadCart();}catch(err){report(err.message);}});
document.querySelector('#api-console').addEventListener('submit',async e=>{e.preventDefault();const values=formData(e.currentTarget);try{const body=values.body.trim()?JSON.parse(values.body):null;const result=await call(values.url,values.method,body);document.querySelector('#api-result').textContent=JSON.stringify(result,null,2);}catch(err){document.querySelector('#api-result').textContent=err.message;report(err.message);}});
</script>
</body>
</html>
