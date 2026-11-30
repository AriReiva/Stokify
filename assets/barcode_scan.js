(() => {
	const barcodeInput = document.getElementById('kode_barang');
	const expectedCode = barcodeInput?.dataset.expectedCode?.trim();
	const countedInput = document.getElementById('jumlah') || document.getElementById('stok_fisik');
	const scanButton = document.getElementById('open-barcode-scan');
	const scanDialog = document.getElementById('barcode-scan-dialog');
	const scanTarget = document.getElementById('barcode-camera');
	const scanStatus = document.getElementById('barcode-scan-status');
	const scanSupport = document.getElementById('barcode-scan-support');
	const flipCameraButton = document.getElementById('flip-scan-camera');
	if (!barcodeInput || !countedInput || !scanButton || !scanDialog || !scanTarget) return;

	let scannerStarted = false;
	let scanCompleted = false;
	let scanSession = 0;
	let rearCameraId = null;
	let frontCameraId = null;
	let activeCameraId = null;
	let cameraNotice = '';

	barcodeInput.addEventListener('keydown', (event) => {
		if (event.key === 'Enter') {
			event.preventDefault();
			countedInput.focus();
		}
	});

	function stopScanner() {
		if (scannerStarted) {
			Quagga.offDetected(handleDetected);
			Quagga.stop();
			scannerStarted = false;
		}
		scanTarget.replaceChildren();
	}

	function stopCamera(closeDialog = true) {
		scanSession++;
		stopScanner();
		if (flipCameraButton) flipCameraButton.disabled = true;
		if (closeDialog && scanDialog.open) scanDialog.close();
	}

	function handleDetected(result) {
		const code = result?.codeResult?.code;
		if (!code || scanCompleted) return;

		// Filter akurasi: abaikan bacaan jika tingkat error rata-rata garis terlalu tinggi
		const errors = result.codeResult.decodedCodes
			?.filter((x) => x.error !== undefined)
			.map((x) => x.error) || [];
		const avgError = errors.reduce((a, b) => a + b, 0) / (errors.length || 1);
		if (avgError > 0.15) return;

		const scannedCode = code.trim();
		if (expectedCode && scannedCode !== expectedCode) {
			scanStatus.textContent = 'Barcode tidak cocok dengan barang pesanan. Arahkan barcode yang benar ke kamera.';
			return;
		}
		scanCompleted = true;
		barcodeInput.value = scannedCode;
		barcodeInput.dispatchEvent(new Event('input', { bubbles: true }));
		stopCamera();
		countedInput.focus();
	}

	function updateFlipButton() {
		if (!flipCameraButton) return;
		if (!rearCameraId) {
			flipCameraButton.textContent = 'Kamera belakang tidak tersedia';
		} else if (!frontCameraId) {
			flipCameraButton.textContent = 'Kamera depan tidak tersedia';
		} else {
			flipCameraButton.textContent = activeCameraId === rearCameraId ? 'Pakai kamera depan' : 'Pakai kamera belakang';
		}
		flipCameraButton.disabled = !scannerStarted || !rearCameraId || !frontCameraId;
	}

	function startScanner(deviceId, sessionId) {
		if (sessionId !== scanSession || !scanDialog.open) return;
		stopScanner();
		scanStatus.textContent = 'Mengaktifkan kamera...';
		const constraints = deviceId
			? { deviceId: { exact: deviceId }, width: { ideal: 1280 }, height: { ideal: 720 } }
			: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } };

		Quagga.init({
			numOfWorkers: 2,
			frequency: 15,
			locate: true,
			locator: {
				patchSize: 'medium',
				halfSample: true,
			},
			inputStream: {
				name: 'Stock Opname Camera',
				type: 'LiveStream',
				target: scanTarget,
				size: 1280,
				constraints,
			},
			decoder: {
				readers: [
					'ean_reader',
					'ean_8_reader',
					'upc_reader',
					'upc_e_reader',
					'code_128_reader',
					'code_39_reader',
				],
				multiple: false,
			},
		}, (error) => {
			if (sessionId !== scanSession || !scanDialog.open) {
				Quagga.stop();
				return;
			}
			if (error) {
				scanStatus.textContent = error.name === 'NotAllowedError'
					? 'Izin kamera ditolak. Izinkan akses kamera di pengaturan browser.'
					: 'Kamera tidak dapat dibuka. Pastikan kamera tersedia dan halaman memakai localhost atau HTTPS.';
				return;
			}

			Quagga.offDetected();
			Quagga.onDetected(handleDetected);
			Quagga.start();
			scannerStarted = true;
			activeCameraId = deviceId;
			scanStatus.textContent = `${cameraNotice} Arahkan barcode ke kamera.`.trim();
			updateFlipButton();
		});
	}

	async function discoverCameras() {
		const probe = await navigator.mediaDevices.getUserMedia({
			video: { facingMode: { ideal: 'environment' } },
			audio: false,
		});
		const preferredDeviceId = probe.getVideoTracks()[0]?.getSettings().deviceId;
		probe.getTracks().forEach((track) => track.stop());

		const cameras = (await navigator.mediaDevices.enumerateDevices())
			.filter((device) => device.kind === 'videoinput');
		if (!cameras.length) throw new Error('NoCamera');

		const namedRearCamera = cameras.find((camera) => /back|rear|environment|belakang/i.test(camera.label));
		const namedFrontCamera = cameras.find((camera) => /front|user|facetime|depan/i.test(camera.label));
		const preferredCamera = cameras.find((camera) => camera.deviceId === preferredDeviceId)
			|| namedRearCamera
			|| cameras[0];
		if (namedRearCamera) {
			rearCameraId = namedRearCamera.deviceId;
			frontCameraId = namedFrontCamera?.deviceId
				|| cameras.find((camera) => camera.deviceId !== rearCameraId)?.deviceId
				|| null;
		} else if (cameras.length > 1) {
			rearCameraId = preferredCamera.deviceId;
			frontCameraId = namedFrontCamera?.deviceId
				|| cameras.find((camera) => camera.deviceId !== rearCameraId)?.deviceId
				|| null;
		} else {
			rearCameraId = null;
			frontCameraId = preferredCamera.deviceId;
		}
		cameraNotice = rearCameraId
			? ''
			: 'Kamera belakang tidak tersedia. Menggunakan kamera yang ada.';
		return rearCameraId || preferredCamera.deviceId;
	}

	scanButton.addEventListener('click', async () => {
		if (!window.isSecureContext) {
			scanSupport.textContent = 'Browser memblokir kamera pada alamat HTTP ini. Buka aplikasi lewat HTTPS agar kamera bisa digunakan.';
			return;
		}
		if (!window.Quagga?.init || !navigator.mediaDevices?.getUserMedia) {
			scanSupport.textContent = 'Pemindai kamera tidak tersedia. Buka halaman melalui localhost atau HTTPS dan periksa koneksi internet.';
			return;
		}

		scanCompleted = false;
		if (flipCameraButton) flipCameraButton.disabled = true;
		scanDialog.showModal();
		scanStatus.textContent = 'Meminta izin kamera...';
		const sessionId = ++scanSession;
		try {
			const deviceId = await discoverCameras();
			if (sessionId !== scanSession || !scanDialog.open) return;
			startScanner(deviceId, sessionId);
		} catch (error) {
			scanStatus.textContent = error.name === 'NotAllowedError'
				? 'Izin kamera ditolak. Izinkan akses kamera di pengaturan browser.'
				: 'Kamera tidak dapat dibuka. Pastikan kamera tersedia dan halaman memakai localhost atau HTTPS.';
		}
	});

	flipCameraButton?.addEventListener('click', () => {
		if (!rearCameraId || !frontCameraId || !scanDialog.open) {
			scanStatus.textContent = 'Kamera belakang tidak tersedia pada perangkat ini.';
			return;
		}
		flipCameraButton.disabled = true;
		const nextCameraId = activeCameraId === rearCameraId ? frontCameraId : rearCameraId;
		startScanner(nextCameraId, scanSession);
	});

	document.getElementById('close-barcode-scan').addEventListener('click', () => stopCamera());
	scanDialog.addEventListener('close', () => stopCamera(false));
	scanDialog.addEventListener('cancel', () => stopCamera(false));
})();