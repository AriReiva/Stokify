(() => {
	const tables = document.querySelectorAll('table[data-table-tools]');
	const collator = new Intl.Collator('id', { numeric: true, sensitivity: 'base' });

	function makeElement(tag, className, text) {
		const element = document.createElement(tag);
		if (className) element.className = className;
		if (text !== undefined) element.textContent = text;
		return element;
	}

	function initializeTable(table) {
		const body = table.tBodies[0];
		if (!body) return;

		const emptyRow = Array.from(body.rows).find((row) => row.cells.length === 1 && row.cells[0].colSpan > 1) || null;
		const rows = Array.from(body.rows).filter((row) => row !== emptyRow);
		const pageSizes = (table.dataset.pageSizes || '10,25,50,100')
			.split(',')
			.map((size) => Number.parseInt(size.trim(), 10))
			.filter((size) => Number.isInteger(size) && size > 0);
		const initialPageSize = Number.parseInt(table.dataset.pageSize || '10', 10);
		const sizes = [...new Set([...(pageSizes.length ? pageSizes : [10, 25, 50, 100]), initialPageSize])]
			.sort((first, second) => first - second);
		const monthColumn = Number.parseInt(table.dataset.monthColumn || '', 10) - 1;
		let pageSize = Number.isInteger(initialPageSize) && initialPageSize > 0 ? initialPageSize : 10;
		let currentPage = 1;
		let sortColumn = -1;
		let sortDirection = 1;

		const toolbar = makeElement('div', 'flex flex-col gap-4 border-b border-slate-200 px-4 py-4 sm:px-5');
		const toolbarRow = makeElement('div', 'grid min-w-0 grid-cols-1 gap-3 md:grid-cols-[minmax(0,1fr)_auto] md:items-end');
		const filters = makeElement('div', 'flex min-w-0 flex-col gap-3 sm:flex-row sm:items-end');
		const searchLabel = makeElement('label', 'block min-w-0 flex-1 text-xs font-medium text-slate-600', 'Cari data');
		const search = makeElement('input', 'mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 text-sm font-normal text-slate-800 outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100');
		search.type = 'search';
		search.placeholder = 'Cari di tabel...';
		search.setAttribute('aria-label', 'Cari di tabel');
		searchLabel.append(search);
		filters.append(searchLabel);

		let monthFrom = null;
		let monthTo = null;
		if (Number.isInteger(monthColumn) && monthColumn >= 0) {
			const monthFilters = makeElement('div', 'grid grid-cols-2 gap-2 sm:w-64');
			const fromLabel = makeElement('label', 'block text-xs font-medium text-slate-600', 'Dari bulan');
			const toLabel = makeElement('label', 'block text-xs font-medium text-slate-600', 'Sampai bulan');
			monthFrom = makeElement('input', 'mt-1 block w-full rounded-lg border border-slate-300 px-2.5 py-2 text-sm font-normal text-slate-800 outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100');
			monthTo = makeElement('input', 'mt-1 block w-full rounded-lg border border-slate-300 px-2.5 py-2 text-sm font-normal text-slate-800 outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100');
			monthFrom.type = 'month';
			monthTo.type = 'month';
			monthFrom.setAttribute('aria-label', 'Filter dari bulan');
			monthTo.setAttribute('aria-label', 'Filter sampai bulan');
			fromLabel.append(monthFrom);
			toLabel.append(monthTo);
			monthFilters.append(fromLabel, toLabel);
			filters.append(monthFilters);
		}

		const actions = makeElement('div', 'flex min-w-0 justify-start md:justify-end');
		const pageSizeLabel = makeElement('label', 'block whitespace-nowrap text-xs font-medium text-slate-600', 'Baris per halaman');
		const pageSizeSelect = makeElement('select', 'mt-1 block rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm font-normal text-slate-800 outline-none focus:border-emerald-700 focus:ring-2 focus:ring-emerald-100');
		pageSizeSelect.setAttribute('aria-label', 'Baris per halaman');
		for (const size of sizes) {
			const option = makeElement('option', '', String(size));
			option.value = String(size);
			pageSizeSelect.append(option);
		}
		pageSizeSelect.value = String(sizes.includes(pageSize) ? pageSize : sizes[0]);
		pageSize = Number(pageSizeSelect.value);
		pageSizeLabel.append(pageSizeSelect);

		const pagination = makeElement('div', 'flex items-center justify-between gap-3 border-t border-slate-200 px-4 py-3 sm:px-5');
		const count = makeElement('span', 'whitespace-nowrap text-xs text-slate-500');
		count.setAttribute('aria-live', 'polite');
		const pageNavigation = makeElement('div', 'flex items-center gap-2');
		const previous = makeElement('button', 'grid h-9 w-9 shrink-0 place-items-center rounded-lg border border-slate-300 text-xl leading-none text-slate-700 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40', '‹');
		const pageLabel = makeElement('span', 'min-w-16 text-center text-xs tabular-nums text-slate-600');
		const next = makeElement('button', 'grid h-9 w-9 shrink-0 place-items-center rounded-lg border border-slate-300 text-xl leading-none text-slate-700 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40', '›');
		previous.type = 'button';
		next.type = 'button';
		previous.setAttribute('aria-label', 'Halaman sebelumnya');
		next.setAttribute('aria-label', 'Halaman berikutnya');
		previous.title = 'Halaman sebelumnya';
		next.title = 'Halaman berikutnya';
		pageNavigation.append(previous, pageLabel, next);
		pagination.append(count, pageNavigation);
		actions.append(pageSizeLabel);
		toolbarRow.append(filters, actions);
		toolbar.append(toolbarRow);

		const horizontalScroll = table.closest('.overflow-x-auto');
		const tableContainer = horizontalScroll || table;
		tableContainer.insertAdjacentElement('beforebegin', toolbar);
		tableContainer.insertAdjacentElement('afterend', pagination);

		const headers = Array.from(table.tHead?.rows[0]?.cells || []);
		for (const [columnIndex, header] of headers.entries()) {
			if (header.hasAttribute('data-no-sort') || header.querySelector('input, button, select, a')) continue;

			const label = header.textContent.trim();
			if (!label) continue;
			const sortButton = makeElement('button', 'inline-flex items-center gap-1 text-left');
			sortButton.type = 'button';
			sortButton.style.font = 'inherit';
			sortButton.style.color = 'inherit';
			sortButton.style.textTransform = 'inherit';
			sortButton.append(makeElement('span', '', label));
			const indicator = makeElement('span', 'text-slate-400', '↕');
			indicator.setAttribute('aria-hidden', 'true');
			sortButton.append(indicator);
			sortButton.setAttribute('aria-label', `Urutkan berdasarkan ${label}`);
			header.replaceChildren(sortButton);
			sortButton.addEventListener('click', () => {
				if (sortColumn === columnIndex) {
					sortDirection *= -1;
				} else {
					sortColumn = columnIndex;
					sortDirection = 1;
				}
				currentPage = 1;
				render();
			});
			header.dataset.sortIndicator = '';
			header._sortIndicator = indicator;
		}

		function rowMatches(row) {
			const query = search.value.trim().toLocaleLowerCase('id');
			if (query && !row.textContent.toLocaleLowerCase('id').includes(query)) return false;
			if (monthFrom?.value || monthTo?.value) {
				const month = row.cells[monthColumn]?.dataset.month || '';
				if (!month || (monthFrom.value && month < monthFrom.value) || (monthTo.value && month > monthTo.value)) return false;
			}
			return true;
		}

		function compareRows(first, second) {
			const firstCell = first.cells[sortColumn];
			const secondCell = second.cells[sortColumn];
			const headerLabel = headers[sortColumn]?.textContent.trim() || '';
			const numericColumn = /^(stok|fisik|selisih|jumlah)\b/i.test(headerLabel);
			const getValue = (cell) => {
				if (cell?.dataset.sortValue !== undefined) {
					const numericValue = Number(cell.dataset.sortValue);
					return Number.isFinite(numericValue) ? numericValue : cell.dataset.sortValue;
				}
				if (numericColumn) {
					const text = cell?.querySelector('span')?.textContent.trim() || cell?.textContent.trim() || '';
					const match = text.replace(/,/g, '').match(/^[-+]?\d+(?:\.\d+)?/);
					if (match) return Number(match[0]);
				}
				return cell?.textContent.trim() || '';
			};
			const firstValue = getValue(firstCell);
			const secondValue = getValue(secondCell);
			const bothNumeric = typeof firstValue === 'number' && typeof secondValue === 'number';
			const comparison = bothNumeric ? firstValue - secondValue : collator.compare(String(firstValue), String(secondValue));
			return comparison * sortDirection;
		}

		function render() {
			let matchingRows = rows.filter(rowMatches);
			if (sortColumn >= 0) matchingRows.sort(compareRows);

			const totalPages = Math.max(1, Math.ceil(matchingRows.length / pageSize));
			currentPage = Math.min(currentPage, totalPages);
			const firstIndex = (currentPage - 1) * pageSize;
			const pageRows = new Set(matchingRows.slice(firstIndex, firstIndex + pageSize));

			for (const row of rows) {
				row.hidden = !pageRows.has(row);
			}
			for (const row of matchingRows) body.append(row);
			if (emptyRow) emptyRow.hidden = rows.length > 0;

			const shownStart = matchingRows.length ? firstIndex + 1 : 0;
			const shownEnd = Math.min(firstIndex + pageSize, matchingRows.length);
			count.textContent = `${shownStart}-${shownEnd} dari ${matchingRows.length}`;
			pageLabel.textContent = `${currentPage} / ${totalPages}`;
			previous.disabled = currentPage <= 1;
			next.disabled = currentPage >= totalPages;
			if (rows.length > 0 && matchingRows.length === 0) {
				count.textContent = 'Tidak ada data yang cocok';
			}

			for (const [columnIndex, header] of headers.entries()) {
				if (!header._sortIndicator) continue;
				const active = sortColumn === columnIndex;
				header._sortIndicator.textContent = active ? (sortDirection === 1 ? '↑' : '↓') : '↕';
				header.setAttribute('aria-sort', active ? (sortDirection === 1 ? 'ascending' : 'descending') : 'none');
			}
		}

		search.addEventListener('input', () => {
			currentPage = 1;
			render();
		});
		pageSizeSelect.addEventListener('change', () => {
			pageSize = Number(pageSizeSelect.value);
			currentPage = 1;
			render();
		});
		monthFrom?.addEventListener('change', () => {
			currentPage = 1;
			render();
		});
		monthTo?.addEventListener('change', () => {
			currentPage = 1;
			render();
		});
		previous.addEventListener('click', () => {
			currentPage--;
			render();
		});
		next.addEventListener('click', () => {
			currentPage++;
			render();
		});
		render();
	}

	tables.forEach(initializeTable);
})();