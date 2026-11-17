const selectAll = document.getElementById('select-all-products');
const productCheckboxes = [...document.querySelectorAll('.product-select')];
const selectionToolbar = document.getElementById('selection-toolbar');
const selectionSummary = document.getElementById('selection-summary');
const printButton = document.getElementById('print-barcodes');

function updateSelection() {
    if (!selectAll || !selectionToolbar || !selectionSummary) return;

    const selected = productCheckboxes.filter((checkbox) => checkbox.checked);
    let labelCount = 0;

    productCheckboxes.forEach((checkbox) => {
        const quantity = checkbox.closest('tr').querySelector('.product-quantity');
        quantity.disabled = !checkbox.checked;
        if (checkbox.checked) {
            labelCount += Math.max(0, Number.parseInt(quantity.value, 10) || 0);
        }
    });

    selectAll.checked = productCheckboxes.length > 0 && selected.length === productCheckboxes.length;
    selectAll.indeterminate = selected.length > 0 && selected.length < productCheckboxes.length;
    selectionToolbar.classList.toggle('hidden', selected.length === 0);
    selectionToolbar.classList.toggle('flex', selected.length > 0);
    selectionSummary.textContent = `${selected.length} barang dipilih · ${labelCount} label`;
}

function getSelectedProducts() {
    const selected = productCheckboxes.filter((checkbox) => checkbox.checked).map((checkbox) => {
        const quantity = checkbox.closest('tr').querySelector('.product-quantity');
        return {
            code: checkbox.dataset.code,
            name: checkbox.dataset.name,
            quantity: Number.parseInt(quantity.value, 10),
        };
    });

    if (!selected.length) return null;
    if (selected.some((item) => !Number.isInteger(item.quantity) || item.quantity < 1)) {
        alert('Masukkan jumlah barcode minimal 1 untuk setiap barang yang dipilih.');
        return null;
    }
    return selected;
}

function createBarcode(item) {
    const barcode = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    JsBarcode(barcode, item.code, {
        format: 'CODE128',
        lineColor: '#111827',
        width: 1.6,
        height: 38,
        margin: 0,
        displayValue: true,
        font: 'monospace',
        fontSize: 11,
        textMargin: 2,
    });
    return new XMLSerializer().serializeToString(barcode);
}

function printSelectedProducts(items) {
    if (typeof JsBarcode !== 'function') {
        alert('Library barcode belum termuat. Periksa koneksi internet lalu coba lagi.');
        return;
    }

    const printWindow = window.open('', '_blank');
    if (!printWindow) {
        alert('Izinkan pop-up browser untuk mencetak barcode.');
        return;
    }

    const escapeHtml = (value) => value.replace(/[&<>"']/g, (character) => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;',
    }[character]));

    try {
        const labels = items.flatMap((item) => Array(item.quantity).fill(item)).map((item) => (
            `<article class="label"><strong>${escapeHtml(item.name)}</strong>${createBarcode(item)}</article>`
        )).join('');

        printWindow.document.write(`<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Label Barcode Barang</title><style>
            @page { size: A4; margin: 10mm; }
            * { box-sizing: border-box; }
            body { margin: 0; color: #0f172a; font-family: Arial, sans-serif; }
            .sheet { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 3mm; }
            .label { height: 30mm; padding: 2mm; border: 1px solid #cbd5e1; border-radius: 2mm; break-inside: avoid; overflow: hidden; }
            .label strong { display: block; overflow: hidden; font-size: 9pt; font-weight: 600; text-overflow: ellipsis; white-space: nowrap; }
            .label svg { display: block; width: 100%; height: 22mm; margin-top: 1mm; }
            @media screen { body { padding: 10mm; } }
        </style></head><body><main class="sheet">${labels}</main><script>window.addEventListener('load', function () { window.print(); });<\/script></body></html>`);
        printWindow.document.close();
    } catch (error) {
        printWindow.close();
        alert(`Barcode gagal dibuat: ${error.message}`);
    }
}

if (selectAll && selectionToolbar && selectionSummary && printButton) {
    productCheckboxes.forEach((checkbox) => checkbox.addEventListener('change', updateSelection));
    document.querySelectorAll('.product-quantity').forEach((quantity) => quantity.addEventListener('input', updateSelection));
    selectAll.addEventListener('change', () => {
        productCheckboxes.forEach((checkbox) => { checkbox.checked = selectAll.checked; });
        updateSelection();
    });
    printButton.addEventListener('click', () => {
        const items = getSelectedProducts();
        if (items) printSelectedProducts(items);
    });
    updateSelection();
}