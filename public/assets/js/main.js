/**
 * Publiprim Store - Main JavaScript
 */
(() => {
    'use strict';

    const meta = (name) => document.querySelector(`meta[name="${name}"]`)?.content || '';
    const APP_URL = meta('app-url');
    const CSRF = meta('csrf-token');

    const fmt = (n, cur = 'Q') => cur + ' ' + Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const round2 = (n) => Math.round((n + Number.EPSILON) * 100) / 100;

    async function cartApi(payload) {
        const res = await fetch(`${APP_URL}/api/cart.php`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF, 'Accept': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify(payload),
        });
        let data;
        try { data = await res.json(); } catch { data = { ok: false, error: 'Error de conexión. Intenta de nuevo.' }; }
        if (data.cart) updateCartBadge(data.cart);
        return data;
    }

    function updateCartBadge(cart) {
        document.querySelectorAll('.cart-count').forEach(el => {
            el.textContent = cart.count;
            el.style.display = cart.count > 0 ? '' : 'none';
        });
        document.querySelectorAll('.cart-total').forEach(el => { el.textContent = cart.subtotal_label; });
    }

    document.addEventListener('DOMContentLoaded', () => {

        // --- Hero Swiper Carousel (3D Coverflow) ---
        if (document.querySelector('.hero-swiper') && window.Swiper) {
            const slides = document.querySelectorAll('.hero-swiper .swiper-slide').length;
            new Swiper('.hero-swiper', {
                effect: 'coverflow',
                grabCursor: true,
                centeredSlides: true,
                slidesPerView: 'auto',
                loop: slides > 3,
                speed: 800,
                autoplay: { delay: 3000, disableOnInteraction: false, pauseOnMouseEnter: true },
                coverflowEffect: { rotate: 20, stretch: 80, depth: 200, modifier: 1, slideShadows: false },
                pagination: { el: '.hero-pagination', clickable: true },
            });
        }

        initProductsFilters();
        initProductDetail();
        initCartPage();
        initCheckout();
    });

    // =====================================================
    // Listado de productos
    // =====================================================
    function initProductsFilters() {
        const form = document.getElementById('filters-form');
        if (!form) return;
        const all = document.getElementById('cat-all');
        const cats = form.querySelectorAll('.cat-filter');
        all?.addEventListener('change', () => { if (all.checked) cats.forEach(c => { c.checked = false; }); });
        cats.forEach(c => c.addEventListener('change', () => {
            if (all) all.checked = ![...cats].some(x => x.checked);
        }));
        document.getElementById('sort-products')?.addEventListener('change', () => form.submit());
    }

    // =====================================================
    // Detalle de producto: estimado de precio + agregar
    // (replica app/src/Pricing.php — el servidor recalcula siempre)
    // =====================================================
    function initProductDetail() {
        // Galería
        document.querySelectorAll('.product-thumb').forEach(btn => btn.addEventListener('click', () => {
            const main = document.getElementById('main-image');
            if (main) main.src = btn.dataset.src;
            document.querySelectorAll('.product-thumb').forEach(b => b.classList.toggle('active', b === btn));
        }));

        const form = document.getElementById('product-config');
        const cfgEl = document.getElementById('pricing-config');
        if (!form || !cfgEl) return;
        const cfg = JSON.parse(cfgEl.textContent);
        const $ = (id) => document.getElementById(id);
        const qty = $('input-quantity');
        const errorBox = $('config-error');
        const btn = $('btn-add-cart');

        $('btn-qty-minus')?.addEventListener('click', () => { qty.value = Math.max(1, (parseInt(qty.value, 10) || 1) - 1); recalc(); });
        $('btn-qty-plus')?.addEventListener('click', () => { qty.value = Math.min(cfg.maxQty, (parseInt(qty.value, 10) || 0) + 1); recalc(); });
        form.addEventListener('input', recalc);
        form.addEventListener('change', recalc);

        function current() {
            const matId = parseInt($('select-material')?.value || '', 10);
            return {
                material: cfg.materials.find(m => m.id === matId) || null,
                materialId: Number.isNaN(matId) ? null : matId,
                width: parseFloat($('input-width')?.value || ''),
                height: parseFloat($('input-height')?.value || ''),
                finishes: [...form.querySelectorAll('.finish-check:checked')].map(c => parseInt(c.value, 10)),
                quantity: parseInt(qty.value, 10),
            };
        }

        function calculate(s) {
            const isArea = cfg.mode === 'area';
            if (!Number.isInteger(s.quantity) || s.quantity < 1 || s.quantity > cfg.maxQty) {
                return { error: `La cantidad debe estar entre 1 y ${cfg.maxQty}.` };
            }
            if (cfg.materials.length && !s.material) return { error: 'Selecciona un material.' };
            let w = null, h = null, billable = null;
            if (isArea) {
                if (!(s.width > 0) || !(s.height > 0)) return { pending: true };
                w = round2(s.width); h = round2(s.height);
                if (w < cfg.minWidth || w > cfg.maxWidth) return { error: `El ancho debe estar entre ${cfg.minWidth.toFixed(2)} m y ${cfg.maxWidth.toFixed(2)} m.` };
                if (h < cfg.minHeight || h > cfg.maxHeight) return { error: `El alto debe estar entre ${cfg.minHeight.toFixed(2)} m y ${cfg.maxHeight.toFixed(2)} m.` };
                billable = Math.max(Math.round(w * h * 1000) / 1000, cfg.minArea);
            }
            let material = s.material ? s.material.surcharge : 0;
            if (isArea) material += billable * s.material.pricePerM2;
            material = round2(material);

            let finishes = 0;
            s.finishes.forEach(id => {
                const f = cfg.finishes.find(x => x.id === id);
                if (!f) return;
                let amount = f.price;
                if (isArea && f.type === 'm2') amount = f.price * billable;
                else if (isArea && f.type === 'linear_m') amount = f.price * 2 * (w + h);
                finishes += round2(amount);
            });
            const unit = round2(cfg.basePrice + material + round2(finishes));
            return { billable, material, finishes: round2(finishes), unit, total: round2(unit * s.quantity) };
        }

        function recalc() {
            const s = current();
            const r = calculate(s);
            const set = (id, v) => { const el = $(id); if (el) el.textContent = v; };
            set('summary-qty', Number.isInteger(s.quantity) ? s.quantity : '—');
            errorBox.classList.add('d-none');
            if (r.error || r.pending) {
                ['price-material', 'price-finishes', 'price-unit'].forEach(id => set(id, '—'));
                set('summary-area', '—');
                set('price-total', '—');
                if (r.error) { errorBox.textContent = r.error; errorBox.classList.remove('d-none'); }
                return null;
            }
            set('summary-area', r.billable !== null ? `${r.billable.toFixed(3).replace(/\.?0+$/, '')} m²` : '—');
            set('price-material', fmt(r.material, cfg.currency));
            set('price-finishes', fmt(r.finishes, cfg.currency));
            set('price-unit', fmt(r.unit, cfg.currency));
            set('price-total', fmt(r.total, cfg.currency));
            return r;
        }
        recalc();

        form.addEventListener('submit', async (ev) => {
            ev.preventDefault();
            const s = current();
            const r = calculate(s);
            if (r.pending) {
                errorBox.textContent = 'Ingresa el ancho y el alto en metros.';
                errorBox.classList.remove('d-none');
                return;
            }
            if (r.error) return;

            btn.disabled = true;
            const original = btn.innerHTML;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Agregando...';
            const data = await cartApi({
                action: 'add',
                product_id: cfg.id,
                material_id: s.materialId,
                width: cfg.mode === 'area' ? s.width : null,
                height: cfg.mode === 'area' ? s.height : null,
                finishes: s.finishes,
                quantity: s.quantity,
                notes: $('input-notes')?.value || '',
            });
            btn.disabled = false;
            if (!data.ok) {
                btn.innerHTML = original;
                errorBox.textContent = data.error || 'No se pudo agregar al carrito.';
                errorBox.classList.remove('d-none');
                return;
            }
            btn.innerHTML = '<i class="bi bi-check-lg me-2"></i>Agregado al Carrito';
            btn.classList.replace('btn-primary', 'btn-success');
            showCartToast();
            setTimeout(() => {
                btn.innerHTML = original;
                btn.classList.replace('btn-success', 'btn-primary');
            }, 2000);
        });
    }

    function showCartToast() {
        let toast = document.getElementById('cart-toast');
        if (!toast) {
            toast = document.createElement('div');
            toast.id = 'cart-toast';
            toast.className = 'toast align-items-center text-bg-dark border-0 position-fixed bottom-0 start-50 translate-middle-x mb-4';
            toast.setAttribute('role', 'status');
            toast.style.zIndex = 1080;
            toast.innerHTML = `<div class="d-flex"><div class="toast-body">Producto agregado al carrito.
                <a href="${APP_URL}/cart.php" class="text-white fw-bold ms-2">Ver carrito</a></div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Cerrar"></button></div>`;
            document.body.appendChild(toast);
        }
        window.bootstrap?.Toast.getOrCreateInstance(toast, { delay: 3500 }).show();
    }

    // =====================================================
    // Carrito
    // =====================================================
    function initCartPage() {
        const body = document.getElementById('cart-items-body');
        if (!body) return;
        const timers = {};

        function applyResponse(data) {
            if (!data.cart) return;
            document.getElementById('summary-count').textContent = data.cart.count;
            document.getElementById('summary-subtotal').textContent = data.cart.subtotal_label;
            document.getElementById('summary-total').textContent = data.cart.subtotal_label;
            Object.entries(data.lines || {}).forEach(([key, line]) => {
                const row = body.querySelector(`tr[data-key="${key}"]`);
                if (!row) return;
                row.querySelector('.line-unit').textContent = line.unit_price_label;
                row.querySelector('.line-total').textContent = line.line_total_label;
                row.querySelector('.cart-qty').value = line.quantity;
            });
            if (data.cart.count === 0) {
                document.getElementById('cart-content').classList.add('d-none');
                document.getElementById('empty-cart').classList.remove('d-none');
            }
        }

        function queueUpdate(row) {
            const key = row.dataset.key;
            const input = row.querySelector('.cart-qty');
            clearTimeout(timers[key]);
            timers[key] = setTimeout(async () => {
                const data = await cartApi({ action: 'update', key, quantity: parseInt(input.value, 10) });
                if (!data.ok) alert(data.error);
                applyResponse(data);
            }, 400);
        }

        body.addEventListener('click', async (ev) => {
            const row = ev.target.closest('tr[data-key]');
            if (!row) return;
            const input = row.querySelector('.cart-qty');
            if (ev.target.closest('.btn-qty-minus')) {
                input.value = Math.max(1, (parseInt(input.value, 10) || 1) - 1);
                queueUpdate(row);
            } else if (ev.target.closest('.btn-qty-plus')) {
                input.value = Math.min(1000, (parseInt(input.value, 10) || 0) + 1);
                queueUpdate(row);
            } else if (ev.target.closest('.btn-remove-line')) {
                row.style.opacity = '0.4';
                const data = await cartApi({ action: 'remove', key: row.dataset.key });
                if (data.ok) row.remove(); else row.style.opacity = '';
                applyResponse(data);
            }
        });
        body.addEventListener('change', (ev) => {
            if (ev.target.classList.contains('cart-qty')) queueUpdate(ev.target.closest('tr'));
        });
    }

    // =====================================================
    // Checkout
    // =====================================================
    function initCheckout() {
        const form = document.getElementById('checkout-form');
        if (!form) return;

        // Entrega
        const address = document.getElementById('address-fields');
        const shippingEl = document.getElementById('checkout-shipping');
        const totalEl = document.getElementById('checkout-total');
        const subtotal = parseFloat(totalEl.dataset.subtotal);
        form.querySelectorAll('.delivery-radio').forEach(r => r.addEventListener('change', () => {
            const cost = parseFloat(r.dataset.cost) || 0;
            address.classList.toggle('d-none', r.value !== 'delivery');
            shippingEl.textContent = fmt(cost);
            totalEl.textContent = fmt(subtotal + cost);
        }));

        // Archivos (con arrastrar y soltar)
        const input = document.getElementById('input-files');
        const zone = document.getElementById('upload-zone');
        const list = document.getElementById('uploaded-files');
        const maxBytes = (parseInt(input.dataset.maxMb, 10) || 40) * 1024 * 1024;
        const maxFiles = parseInt(input.dataset.maxFiles, 10) || 10;
        const icon = (name) => {
            const ext = name.split('.').pop().toLowerCase();
            if (ext === 'pdf') return 'bi-file-earmark-pdf text-danger';
            if (['png', 'jpg', 'jpeg', 'tif', 'tiff', 'svg'].includes(ext)) return 'bi-file-earmark-image text-primary';
            if (ext === 'zip') return 'bi-file-earmark-zip text-warning';
            return 'bi-file-earmark text-secondary';
        };

        function renderFiles() {
            list.innerHTML = '';
            const files = [...input.files];
            const total = files.reduce((a, f) => a + f.size, 0);
            files.forEach((f, i) => {
                const div = document.createElement('div');
                div.className = 'd-flex align-items-center justify-content-between bg-light rounded p-2 mb-2';
                div.innerHTML = `<div class="d-flex align-items-center text-truncate">
                        <i class="bi ${icon(f.name)} me-2 fs-5"></i>
                        <div class="text-truncate"><small class="fw-bold file-name"></small><br>
                        <small class="text-muted">${(f.size / 1048576).toFixed(1)} MB</small></div></div>
                    <button type="button" class="btn btn-sm btn-outline-danger" data-index="${i}" aria-label="Quitar"><i class="bi bi-x"></i></button>`;
                div.querySelector('.file-name').textContent = f.name;
                list.appendChild(div);
            });
            if (total > maxBytes || files.length > maxFiles) {
                const warn = document.createElement('div');
                warn.className = 'alert alert-warning py-2 small';
                warn.textContent = files.length > maxFiles
                    ? `Máximo ${maxFiles} archivos.`
                    : `Los archivos suman ${(total / 1048576).toFixed(1)} MB y el máximo es ${input.dataset.maxMb} MB. Comparte un enlace (Drive, WeTransfer) en los comentarios.`;
                list.appendChild(warn);
            }
        }

        function setFiles(fileList) {
            const dt = new DataTransfer();
            [...fileList].forEach(f => dt.items.add(f));
            input.files = dt.files;
            renderFiles();
        }

        input.addEventListener('change', renderFiles);
        list.addEventListener('click', (ev) => {
            const b = ev.target.closest('button[data-index]');
            if (!b) return;
            const files = [...input.files];
            files.splice(parseInt(b.dataset.index, 10), 1);
            setFiles(files);
        });
        ['dragenter', 'dragover'].forEach(t => zone.addEventListener(t, (e) => { e.preventDefault(); zone.classList.add('dragover'); }));
        ['dragleave', 'drop'].forEach(t => zone.addEventListener(t, (e) => { e.preventDefault(); zone.classList.remove('dragover'); }));
        zone.addEventListener('drop', (e) => {
            if (e.dataTransfer?.files?.length) setFiles([...input.files, ...e.dataTransfer.files]);
        });

        // Envío
        form.addEventListener('submit', (ev) => {
            const total = [...input.files].reduce((a, f) => a + f.size, 0);
            if (total > maxBytes || input.files.length > maxFiles) {
                ev.preventDefault();
                renderFiles();
                zone.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return;
            }
            const btn = document.getElementById('btn-place-order');
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Enviando pedido...';
        });
    }
})();
