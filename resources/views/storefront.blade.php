<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>DT05 — Sàn thương mại nhiều người bán</title>
    <style>
        :root { color-scheme: light; font-family: system-ui, sans-serif; color: #142235; background: #f4f7fb; }
        body { max-width: 1120px; margin: 0 auto; padding: 24px; }
        header, section { background: white; border: 1px solid #dce4ef; border-radius: 12px; padding: 20px; margin-bottom: 16px; }
        h1, h2, h3 { margin: 0 0 14px; } h1 { font-size: 1.55rem; } h3 { font-size: 1.05rem; }
        p { line-height: 1.45; } a { color: #175b91; }
        .row { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }
        input, textarea, select, button { font: inherit; padding: 9px 11px; border: 1px solid #b9c7d8; border-radius: 8px; }
        input, select { min-width: 170px; } textarea { min-width: min(100%, 420px); }
        button { background: #175b91; color: white; border: 0; cursor: pointer; }
        button.secondary { background: #526578; } button.danger { background: #a72c37; }
        button:disabled { opacity: .55; cursor: not-allowed; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit,minmax(250px,1fr)); gap: 12px; }
        article { border: 1px solid #dce4ef; border-radius: 10px; padding: 14px; margin: 8px 0; }
        small, .muted { color: #526578; }
        .muted { margin: 6px 0 12px; }
        .stack { display: grid; gap: 10px; }
        .line { border-top: 1px solid #e4eaf2; padding-top: 10px; margin-top: 10px; }
        .toolbar { display: flex; gap: 8px; flex-wrap: wrap; margin: 10px 0; }
        pre { white-space: pre-wrap; overflow-wrap: anywhere; background: #101b2a; color: #dce9f7; padding: 14px; border-radius: 8px; }
        #notice { position: sticky; top: 8px; padding: 10px; background: #fff4cf; border-radius: 8px; display: none; z-index: 2; }
        .hidden { display: none !important; }
        .status { display: inline-block; border-radius: 999px; background: #eaf1f8; padding: 3px 9px; font-size: .9rem; }
        .wide { flex: 1; min-width: min(100%, 300px); }
        @media (max-width: 600px) { body { padding: 12px; } header, section { padding: 15px; } }
    </style>
</head>
<body>
<div id="notice" role="status"></div>
<header>
    <h1>DT05 · Sàn thương mại nhiều người bán</h1>
    <p id="session-state" class="muted">Đang kiểm tra phiên đăng nhập…</p>
    <div class="row"><a href="/openapi.yaml">Tài liệu OpenAPI</a><span class="muted">·</span><span class="muted">Giao diện thử các luồng GĐ6</span></div>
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
    <form id="search" class="stack">
        <div class="row">
            <input name="q" placeholder="Từ khóa">
            <select id="category-filter" name="category_id"><option value="">Tất cả danh mục</option></select>
            <input name="min_price" type="number" min="1" placeholder="Giá từ">
            <input name="max_price" type="number" min="1" placeholder="Giá đến">
            <select name="sort"><option value="newest">Mới nhất</option><option value="price_asc">Giá tăng</option><option value="price_desc">Giá giảm</option></select>
        </div>
        <div class="row">
            <textarea name="attribute_filters" class="wide" rows="2" placeholder='Lọc thuộc tính dạng JSON, ví dụ: [{"name":"Màu sắc","values":["Đen","Trắng"]}]'></textarea>
            <button>Tìm sản phẩm</button>
        </div>
    </form>
    <div id="products" class="grid" style="margin-top:14px"></div>
</section>

<section>
    <h2>Giỏ hàng và đặt hàng</h2>
    <button id="load-cart" class="secondary">Tải giỏ</button>
    <div id="cart" class="grid" style="margin-top:14px"></div>
    <form id="checkout" class="row" style="margin-top:14px">
        <input name="receiver_name" placeholder="Người nhận" required>
        <input name="receiver_phone" placeholder="Số điện thoại" pattern="[0-9]{10,11}" required>
        <input name="receiver_address" class="wide" placeholder="Địa chỉ nhận" required>
        <input name="coupon_code" placeholder="Mã giảm giá (không bắt buộc)">
        <button>Đặt hàng</button>
    </form>
    <div id="order-result" class="stack"></div>
</section>

<section>
    <div class="row"><h2 style="margin-right:auto">Đơn hàng của tôi</h2><button id="load-orders" class="secondary">Tải đơn hàng</button></div>
    <div id="buyer-orders" class="stack"></div>
</section>

<section>
    <h2>Gian hàng của tôi</h2>
    <div id="shop-info" class="muted">Đăng nhập để xem trạng thái gian hàng.</div>
    <form id="shop-apply" class="row hidden">
        <input name="name" placeholder="Tên gian hàng" required>
        <input name="phone" placeholder="Số điện thoại" pattern="[0-9]{10,11}" required>
        <input name="address" class="wide" placeholder="Địa chỉ gian hàng" required>
        <textarea name="description" class="wide" rows="2" placeholder="Mô tả gian hàng" required></textarea>
        <button>Gửi hồ sơ xin bán hàng</button>
    </form>
</section>

<section id="seller-orders-section" class="hidden">
    <div class="row"><h2 style="margin-right:auto">Đơn của gian hàng</h2><button id="load-seller-orders" class="secondary">Tải đơn người bán</button></div>
    <div id="seller-orders" class="stack"></div>
</section>

<section id="revenue-section" class="hidden">
    <h2>Doanh thu</h2>
    <form id="revenue-form" class="row">
        <label>Từ ngày <input name="from" type="date" required></label>
        <label>Đến ngày <input name="to" type="date" required></label>
        <button>Xem doanh thu</button>
    </form>
    <div id="revenue-result" class="grid"></div>
</section>

<section>
    <h2>Thao tác quản trị và CRUD nâng cao</h2>
    <p class="muted">Chọn mẫu thao tác để điền sẵn endpoint và JSON. Thay các mã <code>{id}</code> bằng ID thật, lấy category ID từ danh sách danh mục và đổi SKU mẫu thành mã chưa dùng. Các yêu cầu tự gửi CSRF token phiên hiện tại.</p>
    <form id="api-console">
        <div class="row">
            <select id="api-preset" class="wide" aria-label="Mẫu thao tác">
                <option value="">Chọn thao tác API…</option>
            </select>
        </div>
        <div class="row">
            <select name="method"><option>GET</option><option>POST</option><option>PUT</option><option>PATCH</option><option>DELETE</option></select>
            <input name="url" class="wide" value="/my-shop" required>
        </div>
        <textarea name="body" style="width:100%;height:120px;margin-top:10px" placeholder='{"name":"..."}'></textarea>
        <button style="margin-top:8px">Gửi yêu cầu</button>
    </form>
    <pre id="api-result" aria-live="polite">Phản hồi sẽ hiện ở đây.</pre>
</section>

<script>
let csrfToken = document.querySelector('meta[name="csrf-token"]').content;
let currentCartItems = [];
let currentUser = null;

const apiPresets = [
    { label: 'Người bán · xem sản phẩm', method: 'GET', url: '/seller/products' },
    { label: 'Người bán · tạo sản phẩm + biến thể mẫu', method: 'POST', url: '/seller/products', body: { category_id: 1, name: 'Sản phẩm thử', description: 'Có thể chỉnh sửa hoặc ngừng bán.', specs: {}, attributes: [], variants: [{ sku: 'SKU-THU-DOI-MA-NAY', name: 'Mặc định', price: 100000, stock: 10, attributes: {} }] } },
    { label: 'Người bán · xem một sản phẩm', method: 'GET', url: '/seller/products/{product}' },
    { label: 'Người bán · cập nhật thông tin sản phẩm', method: 'PUT', url: '/seller/products/{product}', body: { category_id: 1, name: 'Tên sản phẩm đã sửa', description: 'Mô tả', specs: {} } },
    { label: 'Người bán · thêm biến thể', method: 'POST', url: '/seller/products/{product}/variants', body: { sku: 'SKU-THU-DOI-MA-NAY', name: 'Biến thể mới', price: 120000, stock: 5, attributes: {} } },
    { label: 'Người bán · cập nhật biến thể', method: 'PUT', url: '/seller/products/{product}/variants/{variant}', body: { sku: 'SKU-THU-DOI-MA-NAY', name: 'Tên biến thể đã sửa', price: 120000, attributes: {} } },
    { label: 'Người bán · điều chỉnh tồn kho', method: 'PATCH', url: '/seller/products/{product}/variants/{variant}/stock', body: { delta: 1 } },
    { label: 'Người bán · ngừng bán biến thể', method: 'DELETE', url: '/seller/products/{product}/variants/{variant}' },
    { label: 'Người bán · ngừng bán sản phẩm', method: 'DELETE', url: '/seller/products/{product}' },
    { label: 'Admin · danh sách shop chờ duyệt', method: 'GET', url: '/admin/shops' },
    { label: 'Admin · duyệt shop', method: 'PATCH', url: '/admin/shops/{shop}/review', body: { status: 'da_duyet' } },
    { label: 'Admin · từ chối shop', method: 'PATCH', url: '/admin/shops/{shop}/review', body: { status: 'tu_choi' } },
    { label: 'Admin · tạm khóa shop', method: 'PATCH', url: '/admin/shops/{shop}/suspension', body: { is_suspended: true } },
    { label: 'Admin · mở bán lại shop', method: 'PATCH', url: '/admin/shops/{shop}/suspension', body: { is_suspended: false } },
    { label: 'Admin · xem danh mục', method: 'GET', url: '/admin/categories' },
    { label: 'Admin · tạo danh mục gốc', method: 'POST', url: '/admin/categories', body: { name: 'Danh mục thử', parent_id: null } },
    { label: 'Admin · sửa danh mục', method: 'PUT', url: '/admin/categories/{category}', body: { name: 'Tên danh mục mới', parent_id: null } },
    { label: 'Admin · xóa danh mục rỗng', method: 'DELETE', url: '/admin/categories/{category}' },
    { label: 'Admin · danh sách mã giảm giá', method: 'GET', url: '/admin/coupons' },
    { label: 'Admin · tạo mã giảm giá mẫu', method: 'POST', url: '/admin/coupons', body: { code: 'THU-DOI-MA-NAY', type: 'tien_co_dinh', value: 10000, max_discount: null, min_order_amount: 50000, usage_limit: 100, expires_at: '2030-12-31 23:59:59' } },
    { label: 'Admin · sửa mã giảm giá', method: 'PUT', url: '/admin/coupons/{coupon}', body: { code: 'THU-DOI-MA-NAY', type: 'tien_co_dinh', value: 10000, max_discount: null, min_order_amount: 50000, usage_limit: 100, expires_at: '2030-12-31 23:59:59' } },
    { label: 'Admin · bật mã giảm giá', method: 'PATCH', url: '/admin/coupons/{coupon}/active', body: { is_active: true } },
    { label: 'Admin · tắt mã giảm giá', method: 'PATCH', url: '/admin/coupons/{coupon}/active', body: { is_active: false } },
    { label: 'Admin · danh sách tài khoản', method: 'GET', url: '/admin/users' },
    { label: 'Admin · khóa tài khoản', method: 'PATCH', url: '/admin/users/{user}/lock', body: { reason: 'Lý do kiểm thử' } },
    { label: 'Admin · mở khóa tài khoản', method: 'PATCH', url: '/admin/users/{user}/unlock' },
];

async function call(url, method = 'GET', body = null) {
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            'Accept': 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
        },
        body: body === null ? null : JSON.stringify(body),
    });
    const data = await response.json().catch(() => ({}));
    if (data.csrf_token) {
        csrfToken = data.csrf_token;
        document.querySelector('meta[name="csrf-token"]').content = csrfToken;
    }
    if (!response.ok) {
        throw new Error(data.message || Object.values(data.errors || {}).flat().join(' ') || 'HTTP ' + response.status);
    }
    return data;
}

function report(message) {
    const notice = document.querySelector('#notice');
    notice.textContent = message;
    notice.style.display = 'block';
    window.setTimeout(() => { notice.style.display = 'none'; }, 4500);
}

function formData(form) {
    return Object.fromEntries(new FormData(form).entries());
}

function currency(value) {
    return Number(value || 0).toLocaleString('vi-VN') + ' ₫';
}

function makeButton(label, action, className = '') {
    const button = document.createElement('button');
    button.type = 'button';
    button.textContent = label;
    if (className) button.className = className;
    button.addEventListener('click', action);
    return button;
}

function makeArticle(title, subtitle = '') {
    const card = document.createElement('article');
    const heading = document.createElement('h3');
    heading.textContent = title;
    card.append(heading);
    if (subtitle) {
        const note = document.createElement('p');
        note.className = 'muted';
        note.textContent = subtitle;
        card.append(note);
    }
    return card;
}

function statusLabel(status) {
    return ({
        cho_thanh_toan: 'Chờ thanh toán',
        cho_xu_ly: 'Chờ xử lý',
        dang_giao: 'Đang giao',
        da_nhan: 'Đã nhận',
        da_huy: 'Đã hủy',
        cho_duyet: 'Chờ duyệt',
        da_duyet: 'Đã duyệt',
        tu_choi: 'Từ chối',
    })[status] || status || '—';
}

function renderSession() {
    const label = document.querySelector('#session-state');
    const shopForm = document.querySelector('#shop-apply');
    if (!currentUser) {
        label.textContent = 'Chưa đăng nhập · Bạn có thể tìm sản phẩm công khai; đăng nhập để dùng giỏ và đặt hàng.';
        shopForm.classList.add('hidden');
        document.querySelector('#seller-orders-section').classList.add('hidden');
        document.querySelector('#revenue-section').classList.add('hidden');
        return;
    }
    label.textContent = 'Đang đăng nhập: ' + currentUser.name + ' (' + currentUser.email + ') · vai trò ' + (currentUser.role === 'admin' ? 'quản trị' : 'người dùng') + '.';
    if (currentUser.role === 'admin') {
        document.querySelector('#shop-info').textContent = 'Tài khoản quản trị: dùng bảng thao tác API để duyệt shop, quản lý danh mục, mã giảm giá và tài khoản.';
        shopForm.classList.add('hidden');
        document.querySelector('#seller-orders-section').classList.add('hidden');
        document.querySelector('#revenue-section').classList.add('hidden');
    } else {
        loadShop();
    }
}

async function refreshSession() {
    try {
        currentUser = await call('/me');
    } catch {
        currentUser = null;
    }
    renderSession();
}

async function loadCategories() {
    try {
        const categories = await call('/categories');
        const select = document.querySelector('#category-filter');
        select.replaceChildren(new Option('Tất cả danh mục', ''));
        const addTree = (nodes, depth = 0) => {
            for (const category of nodes) {
                select.add(new Option('　'.repeat(depth) + category.name, category.id));
                if (category.children?.length) addTree(category.children, depth + 1);
            }
        };
        addTree(categories);
    } catch (error) {
        report(error.message);
    }
}

async function searchProducts() {
    const values = formData(document.querySelector('#search'));
    const params = new URLSearchParams();
    for (const key of ['q', 'category_id', 'min_price', 'max_price', 'sort']) {
        if (values[key]) params.set(key, values[key]);
    }
    if (values.attribute_filters.trim()) {
        let filters;
        try {
            filters = JSON.parse(values.attribute_filters);
            if (!Array.isArray(filters)) throw new Error('Bộ lọc thuộc tính phải là một mảng JSON.');
        } catch (error) {
            report(error.message);
            return;
        }
        try {
            filters.forEach((filter, index) => {
                if (!filter.name || !Array.isArray(filter.values) || filter.values.length === 0) {
                    throw new Error('Mỗi bộ lọc cần có name và mảng values không rỗng.');
                }
                params.set('attribute_filters[' + index + '][name]', filter.name);
                filter.values.forEach((value, valueIndex) => params.set('attribute_filters[' + index + '][values][' + valueIndex + ']', value));
            });
        } catch (error) {
            report(error.message);
            return;
        }
    }

    try {
        const data = await call('/products?' + params.toString());
        const host = document.querySelector('#products');
        host.replaceChildren();
        if (!data.data.length) {
            host.textContent = 'Không tìm thấy sản phẩm phù hợp.';
            return;
        }
        for (const product of data.data) {
            const card = makeArticle(product.name, product.shop_name + ' · từ ' + currency(product.min_matching_price));
            if (product.description) {
                const description = document.createElement('p');
                description.textContent = product.description;
                card.append(description);
            }
            if (product.specs && Object.keys(product.specs).length) {
                const specs = document.createElement('small');
                specs.textContent = Object.entries(product.specs).map(([name, value]) => name + ': ' + value).join(' · ');
                card.append(specs);
            }
            for (const variant of product.variants) {
                const row = document.createElement('div');
                row.className = 'line row';
                const detail = document.createElement('span');
                detail.className = 'wide';
                detail.textContent = variant.name + ' · ' + currency(variant.price) + ' · kho ' + variant.stock;
                row.append(detail);
                if (variant.stock > 0) {
                    row.append(makeButton('Thêm giỏ', async () => {
                        try {
                            await call('/cart/items', 'POST', { variant_id: variant.id, quantity: 1 });
                            report('Đã thêm vào giỏ.');
                            await loadCart();
                        } catch (error) {
                            report(error.message);
                        }
                    }));
                } else {
                    const soldOut = document.createElement('span');
                    soldOut.className = 'status';
                    soldOut.textContent = 'Hết hàng';
                    row.append(soldOut);
                }
                card.append(row);
            }
            host.append(card);
        }
    } catch (error) {
        report(error.message);
    }
}

async function loadCart() {
    try {
        const data = await call('/cart/items');
        currentCartItems = data.items;
        const host = document.querySelector('#cart');
        host.replaceChildren();
        if (!data.items.length) {
            host.textContent = 'Giỏ hàng đang trống.';
            return;
        }
        for (const item of data.items) {
            const card = makeArticle(item.product_name + ' · ' + item.variant_name, item.shop_name + ' · ' + currency(item.price) + ' · tồn kho ' + item.stock);
            const row = document.createElement('div');
            row.className = 'row';
            const quantity = document.createElement('input');
            quantity.type = 'number';
            quantity.min = '1';
            quantity.max = '999';
            quantity.value = item.quantity;
            quantity.setAttribute('aria-label', 'Số lượng');
            row.append(quantity);
            row.append(makeButton('Cập nhật', async () => {
                try {
                    await call('/cart/items/' + item.variant_id, 'PUT', { quantity: Number(quantity.value) });
                    await loadCart();
                } catch (error) {
                    report(error.message);
                }
            }, 'secondary'));
            row.append(makeButton('Xóa', async () => {
                try {
                    await call('/cart/items/' + item.variant_id, 'DELETE');
                    await loadCart();
                } catch (error) {
                    report(error.message);
                }
            }, 'danger'));
            card.append(row);
            host.append(card);
        }
    } catch (error) {
        currentCartItems = [];
        document.querySelector('#cart').textContent = 'Đăng nhập để xem giỏ hàng.';
        report(error.message);
    }
}

function renderPaymentActions(order, host) {
    if (order.payment || !order.sub_orders?.some(item => item.status === 'cho_thanh_toan')) return;
    const row = document.createElement('div');
    row.className = 'toolbar';
    for (const result of ['thanh_cong', 'that_bai']) {
        row.append(makeButton(result === 'thanh_cong' ? 'Thanh toán thành công' : 'Thanh toán thất bại', async () => {
            try {
                const payment = await call('/orders/' + order.id + '/payment', 'POST', { result });
                report('Kết quả thanh toán: ' + payment.result + ' · ' + currency(payment.amount));
                await loadOrders();
                await loadCart();
            } catch (error) {
                report(error.message);
            }
        }, result === 'that_bai' ? 'secondary' : ''));
    }
    host.append(row);
}

function renderReviewForm(item, host) {
    if (item.review) {
        const done = document.createElement('p');
        done.className = 'muted';
        done.textContent = 'Đã đánh giá ' + item.review.rating + '/5' + (item.review.comment ? ' · ' + item.review.comment : '');
        host.append(done);
        return;
    }
    const form = document.createElement('form');
    form.className = 'row line';
    const rating = document.createElement('select');
    rating.setAttribute('aria-label', 'Số sao');
    for (let value = 5; value >= 1; value--) rating.add(new Option(value + ' sao', String(value)));
    const comment = document.createElement('input');
    comment.placeholder = 'Bình luận (không bắt buộc)';
    comment.maxLength = 500;
    comment.className = 'wide';
    const submit = document.createElement('button');
    submit.textContent = 'Gửi đánh giá';
    form.append(rating, comment, submit);
    form.addEventListener('submit', async event => {
        event.preventDefault();
        try {
            await call('/order-items/' + item.id + '/reviews', 'POST', { rating: Number(rating.value), comment: comment.value || null });
            report('Đã gửi đánh giá.');
            await loadOrders();
        } catch (error) {
            report(error.message);
        }
    });
    host.append(form);
}

async function loadOrders() {
    try {
        const page = await call('/orders');
        const host = document.querySelector('#buyer-orders');
        host.replaceChildren();
        if (!page.data.length) {
            host.textContent = 'Chưa có đơn hàng.';
            return;
        }
        for (const order of page.data) {
            const total = order.sub_orders.flatMap(sub => sub.items).reduce((sum, item) => sum + Number(item.unit_price) * Number(item.quantity), 0);
            const card = makeArticle('Đơn #' + order.id + ' · ' + currency(total - order.discount_amount), 'Ngày đặt ' + order.created_at + ' · giảm ' + currency(order.discount_amount) + (order.payment ? ' · thanh toán ' + order.payment.result : ''));
            renderPaymentActions(order, card);
            for (const sub of order.sub_orders) {
                const subCard = makeArticle(sub.shop.name + ' · ' + statusLabel(sub.status));
                for (const item of sub.items) {
                    const line = document.createElement('p');
                    line.textContent = (item.variant?.name || 'Sản phẩm') + ' · SL ' + item.quantity + ' · ' + currency(item.unit_price) + ' / món';
                    subCard.append(line);
                    if (sub.status === 'da_nhan') renderReviewForm(item, subCard);
                }
                if (sub.status === 'cho_xu_ly') {
                    subCard.append(makeButton('Hủy đơn con', async () => {
                        try {
                            await call('/orders/sub-orders/' + sub.id, 'DELETE');
                            report('Đã hủy đơn con; hệ thống đã xử lý hoàn kho.');
                            await loadOrders();
                        } catch (error) {
                            report(error.message);
                        }
                    }, 'danger'));
                } else if (sub.status === 'dang_giao') {
                    subCard.append(makeButton('Xác nhận đã nhận', async () => {
                        try {
                            await call('/orders/sub-orders/' + sub.id + '/received', 'PATCH', {});
                            report('Đã xác nhận nhận hàng.');
                            await loadOrders();
                        } catch (error) {
                            report(error.message);
                        }
                    }));
                }
                card.append(subCard);
            }
            host.append(card);
        }
    } catch (error) {
        document.querySelector('#buyer-orders').textContent = 'Đăng nhập để xem đơn hàng.';
        report(error.message);
    }
}

async function loadShop() {
    try {
        const shop = await call('/my-shop');
        const info = document.querySelector('#shop-info');
        const form = document.querySelector('#shop-apply');
        if (!shop) {
            info.textContent = 'Bạn chưa có gian hàng. Gửi hồ sơ để xin bán hàng.';
            form.classList.remove('hidden');
            document.querySelector('#seller-orders-section').classList.add('hidden');
            document.querySelector('#revenue-section').classList.add('hidden');
            return;
        }
        info.textContent = shop.name + ' · ' + statusLabel(shop.status) + (shop.is_suspended ? ' · đang tạm ẩn' : '');
        form.classList.toggle('hidden', shop.status !== 'tu_choi');
        const isApproved = shop.status === 'da_duyet';
        document.querySelector('#seller-orders-section').classList.toggle('hidden', !isApproved);
        document.querySelector('#revenue-section').classList.toggle('hidden', !isApproved);
    } catch {
        document.querySelector('#shop-info').textContent = 'Đăng nhập để xem hoặc đăng ký gian hàng.';
        document.querySelector('#shop-apply').classList.add('hidden');
        document.querySelector('#seller-orders-section').classList.add('hidden');
        document.querySelector('#revenue-section').classList.add('hidden');
    }
}

async function loadSellerOrders() {
    try {
        const page = await call('/seller/orders');
        const host = document.querySelector('#seller-orders');
        host.replaceChildren();
        if (!page.data.length) {
            host.textContent = 'Gian hàng chưa có đơn.';
            return;
        }
        for (const order of page.data) {
            const card = makeArticle('Đơn con #' + order.id + ' · ' + statusLabel(order.status), 'Đơn tổng #' + order.order_id + ' · người nhận ' + order.order.receiver_name + ' · ' + order.order.receiver_phone);
            for (const item of order.items) {
                const line = document.createElement('p');
                line.textContent = (item.variant?.name || 'Sản phẩm') + ' · SL ' + item.quantity;
                card.append(line);
            }
            if (order.status === 'cho_xu_ly') {
                card.append(makeButton('Bàn giao vận chuyển', async () => {
                    try {
                        await call('/orders/sub-orders/' + order.id + '/ship', 'PATCH', {});
                        report('Đã chuyển đơn sang đang giao.');
                        await loadSellerOrders();
                    } catch (error) {
                        report(error.message);
                    }
                }));
            }
            host.append(card);
        }
    } catch (error) {
        document.querySelector('#seller-orders').textContent = 'Đăng nhập bằng tài khoản có gian hàng đã duyệt để xem đơn.';
        report(error.message);
    }
}

async function loadRevenue(event) {
    if (event) event.preventDefault();
    const values = formData(document.querySelector('#revenue-form'));
    try {
        const data = await call('/revenue?' + new URLSearchParams(values));
        const host = document.querySelector('#revenue-result');
        host.replaceChildren();
        for (const row of data.shops) {
            const card = makeArticle(row.shop_name, 'Mã gian hàng #' + row.shop_id);
            const amount = document.createElement('strong');
            amount.textContent = currency(row.gross_revenue);
            card.append(amount);
            host.append(card);
        }
        if (!data.shops.length) host.textContent = 'Không có doanh thu trong khoảng ngày này.';
    } catch (error) {
        report(error.message);
    }
}

document.querySelector('#login').addEventListener('submit', async event => {
    event.preventDefault();
    try {
        await call('/login', 'POST', formData(event.currentTarget));
        await refreshSession();
        report('Đăng nhập thành công.');
        await Promise.all([loadCart(), loadOrders()]);
    } catch (error) {
        report(error.message);
    }
});

document.querySelector('#register').addEventListener('submit', async event => {
    event.preventDefault();
    try {
        await call('/register', 'POST', formData(event.currentTarget));
        await refreshSession();
        report('Đăng ký thành công.');
        await loadCart();
    } catch (error) {
        report(error.message);
    }
});

document.querySelector('#logout').addEventListener('click', async () => {
    try {
        await call('/logout', 'POST', {});
        currentUser = null;
        renderSession();
        currentCartItems = [];
        document.querySelector('#cart').textContent = 'Đăng nhập để xem giỏ hàng.';
        document.querySelector('#buyer-orders').textContent = 'Đăng nhập để xem đơn hàng.';
        document.querySelector('#shop-info').textContent = 'Đăng nhập để xem trạng thái gian hàng.';
        report('Đã đăng xuất.');
    } catch (error) {
        report(error.message);
    }
});

document.querySelector('#search').addEventListener('submit', async event => {
    event.preventDefault();
    await searchProducts();
});

document.querySelector('#load-cart').addEventListener('click', loadCart);
document.querySelector('#load-orders').addEventListener('click', loadOrders);
document.querySelector('#load-seller-orders').addEventListener('click', loadSellerOrders);
document.querySelector('#revenue-form').addEventListener('submit', loadRevenue);

document.querySelector('#checkout').addEventListener('submit', async event => {
    event.preventDefault();
    if (!currentCartItems.length) {
        report('Giỏ hàng đang trống. Hãy tải giỏ và thêm sản phẩm trước.');
        return;
    }
    const body = formData(event.currentTarget);
    if (!body.coupon_code) delete body.coupon_code;
    body.expected_prices = currentCartItems.map(item => ({ variant_id: item.variant_id, price: item.price }));
    try {
        await call('/orders', 'POST', body);
        document.querySelector('#order-result').replaceChildren();
        const title = document.createElement('p');
        title.textContent = 'Đã tạo đơn. Chọn kết quả thanh toán giả lập ở phần Đơn hàng của tôi.';
        document.querySelector('#order-result').append(title);
        report('Đặt hàng thành công.');
        await Promise.all([loadCart(), loadOrders()]);
    } catch (error) {
        report(error.message);
    }
});

document.querySelector('#shop-apply').addEventListener('submit', async event => {
    event.preventDefault();
    try {
        await call('/my-shop', 'POST', formData(event.currentTarget));
        report('Đã gửi hồ sơ gian hàng để duyệt.');
        await loadShop();
    } catch (error) {
        report(error.message);
    }
});

document.querySelector('#api-console').addEventListener('submit', async event => {
    event.preventDefault();
    const values = formData(event.currentTarget);
    try {
        const body = values.body.trim() ? JSON.parse(values.body) : null;
        const result = await call(values.url, values.method, body);
        document.querySelector('#api-result').textContent = JSON.stringify(result, null, 2);
    } catch (error) {
        document.querySelector('#api-result').textContent = error.message;
        report(error.message);
    }
});

const apiPreset = document.querySelector('#api-preset');
for (const [index, preset] of apiPresets.entries()) {
    apiPreset.add(new Option(preset.label, String(index + 1)));
}
apiPreset.addEventListener('change', () => {
    if (!apiPreset.value) return;
    const preset = apiPresets[Number(apiPreset.value) - 1];
    if (!preset) return;
    const form = document.querySelector('#api-console');
    form.elements.method.value = preset.method;
    form.elements.url.value = preset.url;
    form.elements.body.value = preset.body ? JSON.stringify(preset.body, null, 2) : '';
});

function setLocalDateDefaults() {
    const date = new Date();
    const localDate = date.getFullYear() + '-' + String(date.getMonth() + 1).padStart(2, '0') + '-' + String(date.getDate()).padStart(2, '0');
    document.querySelector('#revenue-form [name="from"]').value = localDate;
    document.querySelector('#revenue-form [name="to"]').value = localDate;
}

setLocalDateDefaults();
loadCategories();
refreshSession().then(() => searchProducts());
</script>
</body>
</html>
