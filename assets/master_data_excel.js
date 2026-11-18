(() => {
    const root = document.querySelector('[data-master-excel]');
    if (!root) return;

    const headers = JSON.parse(root.dataset.headers || '[]');
    const result = root.querySelector('[data-excel-result]');
    const importForm = root.querySelector('[data-import-form]');
    const importButton = root.querySelector('[data-import-button]');
    const normalizeHeader = (value) => String(value ?? '').replace(/^\uFEFF/, '').trim().toLocaleLowerCase();

    const templateButton = root.querySelector('[data-template-button]');
    if (templateButton) {
        templateButton.addEventListener('click', () => {
            const worksheet = XLSX.utils.aoa_to_sheet([headers]);
            const workbook = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(workbook, worksheet, 'Data');
            XLSX.writeFile(workbook, `${root.dataset.filename || 'data-master'}_template.xlsx`);
        });
    }

    const showResult = (message, isSuccess, details = []) => {
        result.classList.remove('hidden', 'border-red-600', 'bg-red-50', 'text-red-800', 'border-emerald-600', 'bg-emerald-50', 'text-emerald-900');
        result.classList.add('border-l-4', 'px-4', 'py-3', isSuccess ? 'border-emerald-600' : 'border-red-600', isSuccess ? 'bg-emerald-50' : 'bg-red-50', isSuccess ? 'text-emerald-900' : 'text-red-800');
        result.replaceChildren();
        const summary = document.createElement('p');
        summary.textContent = message;
        result.append(summary);
        if (details.length) {
            const list = document.createElement('ul');
            list.className = 'mt-2 list-inside list-disc text-xs';
            details.forEach((detail) => {
                const item = document.createElement('li');
                item.textContent = detail;
                list.append(item);
            });
            result.append(list);
        }
    };

    root.querySelector('[data-export-button]').addEventListener('click', async (event) => {
        const button = event.currentTarget;
        button.disabled = true;
        try {
            const response = await fetch(root.dataset.exportUrl, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('Data export tidak dapat dimuat.');
            const data = await response.json();
            const worksheet = XLSX.utils.aoa_to_sheet([data.headers, ...data.rows]);
            const workbook = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(workbook, worksheet, 'Data');
            const now = new Date();
            const timestampSuffix = [
                now.getDate(), now.getMonth() + 1, now.getFullYear() % 100,
                '_', now.getHours(), now.getMinutes(), now.getSeconds(),
            ]
                .map((part) => typeof part === 'number' ? String(part).padStart(2, '0') : part)
                .join('');
            XLSX.writeFile(workbook, `${root.dataset.filename || 'data-master'}_${timestampSuffix}.xlsx`);
        } catch (error) {
            showResult(error.message || 'Export gagal.', false);
        } finally {
            button.disabled = false;
        }
    });

    importForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        const fileInput = importForm.querySelector('input[type="file"]');
        const file = fileInput.files[0];
        if (!file) return;
        importButton.disabled = true;

        try {
            const workbook = XLSX.read(await file.arrayBuffer(), { type: 'array' });
            const sheet = workbook.Sheets[workbook.SheetNames[0]];
            if (!sheet) throw new Error('Workbook tidak memiliki sheet yang dapat dibaca.');
            const sheetRows = XLSX.utils.sheet_to_json(sheet, { header: 1, defval: '', raw: false });
            const uploadedHeaders = (sheetRows.shift() || []).map(normalizeHeader);
            const expectedHeaders = headers.map(normalizeHeader);

            if (uploadedHeaders.length !== expectedHeaders.length || new Set(uploadedHeaders).size !== uploadedHeaders.length || expectedHeaders.some((header) => !uploadedHeaders.includes(header))) {
                throw new Error('Header file tidak sesuai. Unduh template terbaru lalu isi kolom yang tersedia.');
            }
            const indexes = expectedHeaders.map((header) => uploadedHeaders.indexOf(header));
            const rows = sheetRows
                .filter((row) => row.some((value) => String(value ?? '').trim() !== ''))
                .map((row) => indexes.map((index) => row[index] ?? ''));
            if (rows.length > 2000) throw new Error('Maksimal 2.000 baris dapat diimpor sekaligus.');

            const body = new FormData(importForm);
            body.set('headers', JSON.stringify(headers));
            body.set('rows', JSON.stringify(rows));
            const response = await fetch(importForm.dataset.importUrl, { method: 'POST', body, headers: { Accept: 'application/json' } });
            const data = await response.json();
            if (!response.ok) throw new Error(data.message || 'Import gagal.');
            showResult(data.message, data.skipped === 0, data.errors || []);
            if (data.imported > 0) window.setTimeout(() => window.location.reload(), 1600);
        } catch (error) {
            showResult(error.message || 'File tidak dapat dibaca.', false);
        } finally {
            importButton.disabled = false;
        }
    });
})();