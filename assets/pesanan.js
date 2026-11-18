(() => {
    const form = document.querySelector('[data-order-builder]');
    if (!form) return;

    const products = [...form.querySelectorAll('[data-product-card]')];
    const productMap = new Map(products.map((card) => [card.dataset.code, card]));
    const searchInput = form.querySelector('[data-product-search]');
    const categorySelect = form.querySelector('[data-product-category]');
    const productCount = form.querySelector('[data-product-count]');
    const emptyProducts = form.querySelector('[data-products-empty]');
    const cartList = form.querySelector('[data-cart-list]');
    const emptyCart = form.querySelector('[data-cart-empty]');
    const cartCount = form.querySelector('[data-cart-count]');
    const itemsInput = form.querySelector('[data-order-items]');
    const submitButton = form.querySelector('[data-submit-order]');
    const cart = new Map();

    const renderProducts = () => {
        const query = searchInput.value.trim().toLocaleLowerCase();
        const category = categorySelect.value;
        let visible = 0;
        products.forEach((card) => {
            const matchesQuery = `${card.dataset.name} ${card.dataset.code}`.toLocaleLowerCase().includes(query);
            const matchesCategory = !category || card.dataset.category === category;
            const show = matchesQuery && matchesCategory;
            card.hidden = !show;
            if (show) visible += 1;
        });
        productCount.textContent = `${visible} barang`;
        emptyProducts.classList.toggle('hidden', products.length === 0 || visible !== 0);
    };

    const renderCart = () => {
        cartList.replaceChildren();
        let totalQuantity = 0;
        cart.forEach((quantity, code) => {
            const product = productMap.get(code);
            if (!product) return;
            totalQuantity += quantity;

            const item = document.createElement('li');
            item.className = 'grid grid-cols-[minmax(0,1fr)_auto_2rem] items-center gap-2 py-3';
            const description = document.createElement('div');
            description.className = 'min-w-0';
            const name = document.createElement('p');
            name.className = 'truncate text-sm font-semibold text-slate-800';
            name.textContent = product.dataset.name;
            const meta = document.createElement('p');
            meta.className = 'mt-1 truncate font-mono text-[11px] text-slate-500';
            meta.textContent = `${code} · ${product.dataset.stock} ${product.dataset.unit} tersedia`;
            description.append(name, meta);

            const quantityControls = document.createElement('div');
            quantityControls.className = 'flex items-center gap-1';
            const minusButton = document.createElement('button');
            minusButton.type = 'button';
            minusButton.className = 'grid h-8 w-8 place-items-center rounded-md border border-slate-300 text-base font-semibold text-slate-700 transition hover:border-emerald-700 hover:text-emerald-800 disabled:cursor-not-allowed disabled:opacity-40';
            minusButton.textContent = '-';
            minusButton.disabled = quantity <= 1;
            minusButton.setAttribute('aria-label', `Kurangi jumlah ${product.dataset.name}`);
            minusButton.addEventListener('click', () => {
                cart.set(code, quantity - 1);
                renderCart();
            });

            const quantityValue = document.createElement('span');
            quantityValue.className = 'min-w-7 text-center text-sm font-semibold tabular-nums text-slate-800';
            quantityValue.textContent = String(quantity);
            quantityValue.setAttribute('aria-label', `Jumlah ${product.dataset.name}`);

            const plusButton = document.createElement('button');
            plusButton.type = 'button';
            plusButton.className = 'grid h-8 w-8 place-items-center rounded-md border border-slate-300 text-base font-semibold text-slate-700 transition hover:border-emerald-700 hover:text-emerald-800 disabled:cursor-not-allowed disabled:opacity-40';
            plusButton.textContent = '+';
            plusButton.disabled = quantity >= 2147483647;
            plusButton.setAttribute('aria-label', `Tambah jumlah ${product.dataset.name}`);
            plusButton.addEventListener('click', () => {
                if (quantity < 2147483647) {
                    cart.set(code, quantity + 1);
                    renderCart();
                }
            });

            const removeButton = document.createElement('button');
            removeButton.type = 'button';
            removeButton.className = 'grid h-8 w-8 place-items-center rounded-md text-slate-500 hover:bg-rose-50 hover:text-rose-700';
            removeButton.setAttribute('aria-label', `Hapus ${product.dataset.name} dari pesanan`);
            removeButton.title = 'Hapus barang';
            removeButton.textContent = '×';
            removeButton.addEventListener('click', () => {
                cart.delete(code);
                renderCart();
            });
            quantityControls.append(minusButton, quantityValue, plusButton);
            item.append(description, quantityControls, removeButton);
            cartList.append(item);
        });

        emptyCart.classList.toggle('hidden', cart.size !== 0);
        cartCount.textContent = `${cart.size} jenis · ${totalQuantity} unit`;
        itemsInput.value = JSON.stringify([...cart].map(([kode_barang, jumlah]) => ({ kode_barang, jumlah })));
        submitButton.disabled = cart.size === 0;
    };

    products.forEach((card) => {
        card.querySelector('[data-add-product]').addEventListener('click', () => {
            const code = card.dataset.code;
            cart.set(code, (cart.get(code) || 0) + 1);
            renderCart();
        });
    });
    searchInput.addEventListener('input', renderProducts);
    categorySelect.addEventListener('change', renderProducts);

    try {
        const initialCart = JSON.parse(form.dataset.initialCart || '[]');
        initialCart.forEach((item) => {
            const quantity = Number.parseInt(item.jumlah, 10);
            if (productMap.has(item.kode_barang) && Number.isInteger(quantity) && quantity > 0 && quantity <= 2147483647) {
                cart.set(item.kode_barang, quantity);
            }
        });
    } catch {
        cart.clear();
    }

    renderProducts();
    renderCart();
})();
