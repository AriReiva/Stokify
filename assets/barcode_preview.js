const skuInput = document.getElementById('kode_barang');
const barcodePreview = document.getElementById('barcode-preview');
const barcodePlaceholder = document.getElementById('barcode-placeholder');
const barcodeStatus = document.getElementById('barcode-status');

if (skuInput && barcodePreview && barcodePlaceholder && barcodeStatus) {
    function updateBarcodePreview() {
        const code = skuInput.value.trim();
        barcodePreview.replaceChildren();

        if (!code) {
            barcodePreview.classList.add('hidden');
            barcodePlaceholder.classList.remove('hidden');
            barcodePlaceholder.textContent = 'Barcode akan tampil di sini setelah kode barang diisi.';
            barcodeStatus.textContent = '';
            return;
        }

        if (typeof JsBarcode !== 'function') {
            barcodePreview.classList.add('hidden');
            barcodePlaceholder.classList.remove('hidden');
            barcodePlaceholder.textContent = 'Preview barcode perlu koneksi internet untuk memuat library.';
            barcodeStatus.textContent = '';
            return;
        }

        try {
            JsBarcode(barcodePreview, code, {
                format: 'CODE128',
                lineColor: '#0f172a',
                width: 2,
                height: 64,
                margin: 8,
                displayValue: true,
                font: 'monospace',
                fontSize: 12,
                textMargin: 4,
            });
            const width = Number.parseFloat(barcodePreview.getAttribute('width'));
            const height = Number.parseFloat(barcodePreview.getAttribute('height'));
            barcodePreview.setAttribute('viewBox', `0 0 ${width} ${height}`);
            barcodePreview.setAttribute('preserveAspectRatio', 'xMidYMid meet');
            barcodePreview.setAttribute('aria-label', `Barcode untuk ${code}`);
            barcodePreview.classList.remove('hidden');
            barcodePlaceholder.classList.add('hidden');
            barcodeStatus.textContent = code;
        } catch (error) {
            barcodePreview.classList.add('hidden');
            barcodePlaceholder.classList.remove('hidden');
            barcodePlaceholder.textContent = 'Kode ini tidak dapat dibuat menjadi barcode CODE128.';
            barcodeStatus.textContent = '';
        }
    }

    skuInput.addEventListener('input', updateBarcodePreview);
    updateBarcodePreview();
}