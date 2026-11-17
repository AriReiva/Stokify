(() => {
	const button = document.getElementById('notification-enable');
	const status = document.getElementById('notification-status');
	const storageKey = 'stokify-low-stock-notified-v1';
	const checkInterval = 60_000;
	let pollTimer = null;
	let checking = false;

	if (!button || !status) return;

	function readPreviouslyNotified() {
		try {
			const value = JSON.parse(localStorage.getItem(storageKey) || '[]');
			return new Set(Array.isArray(value) ? value.map(Number) : []);
		} catch {
			return new Set();
		}
	}

	function notifyLowStock(products) {
		const shownProducts = products.slice(0, 4);
		const description = shownProducts.map((product) => `${product.nama_barang}: ${product.stok} ${product.satuan}`).join(', ');
		const remaining = products.length - shownProducts.length;
		const notification = new Notification(`Stok menipis: ${products.length} barang`, {
			body: description + (remaining > 0 ? `, dan ${remaining} lainnya.` : '.'),
			tag: 'stokify-low-stock',
		});
		notification.onclick = () => {
			window.focus();
			window.location.href = '../barang/master_barang.php';
		};
	}

	async function checkStock(notifyCurrentStock = false) {
		if (checking || Notification.permission !== 'granted') return;
		checking = true;
		try {
			const response = await fetch(`check.php?t=${Date.now()}`, { cache: 'no-store' });
			if (!response.ok) throw new Error('Pengecekan stok gagal.');
			const data = await response.json();
			const products = Array.isArray(data.products) ? data.products : [];
			const previouslyNotified = readPreviouslyNotified();
			const currentIds = new Set(products.map((product) => Number(product.id)));
			const newlyLow = notifyCurrentStock
				? products
				: products.filter((product) => !previouslyNotified.has(Number(product.id)));

			if (newlyLow.length) notifyLowStock(newlyLow);
			localStorage.setItem(storageKey, JSON.stringify([...currentIds]));
			status.textContent = `Notifikasi aktif. Pemeriksaan terakhir ${new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })}.`;
		} catch {
			status.textContent = 'Stok belum dapat diperiksa. Periksa koneksi aplikasi dan database.';
		} finally {
			checking = false;
		}
	}

	function startChecking(notifyCurrentStock = false) {
		if (pollTimer) window.clearInterval(pollTimer);
		button.textContent = 'Periksa stok sekarang';
		checkStock(notifyCurrentStock);
		pollTimer = window.setInterval(() => checkStock(false), checkInterval);
	}

	if (!window.isSecureContext || !('Notification' in window)) {
		button.disabled = true;
		button.classList.add('cursor-not-allowed', 'opacity-50');
		status.textContent = 'Notifikasi browser tidak didukung. Buka aplikasi melalui localhost atau HTTPS.';
	} else if (Notification.permission === 'granted') {
		status.textContent = 'Izin notifikasi sudah aktif.';
		startChecking();
	} else if (Notification.permission === 'denied') {
		status.textContent = 'Izin ditolak. Ubah izin notifikasi untuk situs ini dari setelan Chrome.';
	} else {
		status.textContent = 'Chrome akan meminta izin notifikasi. Izinkan agar stok rendah dapat diberitahukan.';
	}

	button.addEventListener('click', async () => {
		if (Notification.permission === 'granted') {
			await checkStock(true);
			return;
		}

		const permission = await Notification.requestPermission();
		if (permission === 'granted') {
			status.textContent = 'Izin diberikan. Pemeriksaan stok dimulai.';
			startChecking(true);
		} else {
			status.textContent = 'Izin notifikasi belum diberikan. Izinkan notifikasi dari pengaturan situs Chrome.';
		}
	});

	if (Notification.permission === 'default') {
		Notification.requestPermission().then((permission) => {
			if (permission === 'granted') {
				status.textContent = 'Izin diberikan. Pemeriksaan stok dimulai.';
				startChecking(true);
			} else if (permission === 'denied') {
				status.textContent = 'Izin ditolak. Ubah izin notifikasi untuk situs ini dari setelan Chrome.';
			}
		}).catch(() => {
			status.textContent = 'Chrome perlu izin notifikasi dari interaksi pengguna atau setelan situs.';
		});
	}
})();