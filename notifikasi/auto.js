(() => {
	if (!window.isSecureContext || !('Notification' in window)) return;

	const scriptUrl = document.currentScript?.src;
	if (!scriptUrl) return;
	const checkUrl = new URL('check.php', scriptUrl);
	const storageKey = 'stokify-low-stock-notified-v1';
	const lockKey = 'stokify-low-stock-check-lock-v1';
	let checking = false;

	function readPreviouslyNotified() {
		try {
			const value = JSON.parse(localStorage.getItem(storageKey) || '[]');
			return new Set(Array.isArray(value) ? value.map(Number) : []);
		} catch {
			return new Set();
		}
	}

	function showNotification(products) {
		const shownProducts = products.slice(0, 4);
		const names = shownProducts.map((product) => `${product.nama_barang}: ${product.stok} ${product.satuan}`).join(', ');
		const remaining = products.length - shownProducts.length;
		const notification = new Notification(`Stok menipis: ${products.length} barang`, {
			body: names + (remaining > 0 ? `, dan ${remaining} lainnya.` : '.'),
			tag: 'stokify-low-stock',
		});
		notification.onclick = () => {
			window.focus();
			window.location.href = new URL('../barang/master_barang.php', checkUrl).href;
		};
	}

	async function checkStock(notifyCurrentStock = false) {
		if (checking) return;
		const now = Date.now();
		const previousCheck = Number(localStorage.getItem(lockKey) || 0);
		if (!notifyCurrentStock && previousCheck && now - previousCheck < 45_000) return;

		checking = true;
		localStorage.setItem(lockKey, String(now));
		try {
			checkUrl.searchParams.set('t', String(now));
			const response = await fetch(checkUrl, { cache: 'no-store' });
			if (!response.ok) return;
			const data = await response.json();
			const products = Array.isArray(data.products) ? data.products : [];
			const previouslyNotified = readPreviouslyNotified();
			const currentIds = new Set(products.map((product) => Number(product.id)));
			const newlyLow = notifyCurrentStock
				? products
				: products.filter((product) => !previouslyNotified.has(Number(product.id)));

			if (newlyLow.length) showNotification(newlyLow);
			localStorage.setItem(storageKey, JSON.stringify([...currentIds]));
		} catch {
			// A failed check is retried on the next page visit or polling interval.
		} finally {
			checking = false;
		}
	}

	async function start() {
		if (Notification.permission === 'default') {
			try {
				await Notification.requestPermission();
			} catch {
				return;
			}
		}
		if (Notification.permission !== 'granted') return;

		checkStock(true);
		window.setInterval(() => checkStock(false), 60_000);
	}

	start();
})();