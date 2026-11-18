<?php

function master_data_excel_escape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function master_data_excel_handle(PDO $pdo, array $config): void
{
    $table = (string) ($config['table'] ?? '');
    $columns = $config['columns'] ?? [];
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table) || !$columns) {
        throw new InvalidArgumentException('Konfigurasi import/export tidak valid.');
    }
    foreach (array_keys($columns) as $column) {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', (string) $column)) {
            throw new InvalidArgumentException('Nama kolom import/export tidak valid.');
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['excel_action'] ?? '') === 'export_json') {
        if (!empty($config['export_query'])) {
            $rows = $pdo->query($config['export_query'])->fetchAll(PDO::FETCH_NUM);
            $exportHeaders = $config['export_headers'] ?? array_values($columns);
        } else {
            $selectColumns = implode(', ', array_map(static fn($column) => '`' . $column . '`', array_keys($columns)));
            $rows = $pdo->query('SELECT ' . $selectColumns . ' FROM `' . $table . '`')->fetchAll(PDO::FETCH_NUM);
            $exportHeaders = array_values($columns);
        }
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
        echo json_encode(['headers' => $exportHeaders, 'rows' => $rows], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_POST['action'] ?? '') !== 'import_excel') {
        return;
    }

    header('Content-Type: application/json; charset=UTF-8');
    if (!hash_equals((string) ($_SESSION['csrf_token'] ?? ''), (string) ($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'message' => 'Permintaan tidak valid. Muat ulang halaman lalu coba kembali.']);
        exit;
    }

    $headers = json_decode((string) ($_POST['headers'] ?? ''), true);
    $expectedHeaders = array_values($columns);
    if ($headers !== $expectedHeaders) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'message' => 'Header file tidak sesuai. Unduh template terbaru lalu isi kolom yang tersedia.']);
        exit;
    }

    $rows = json_decode((string) ($_POST['rows'] ?? ''), true);
    if (!is_array($rows) || count($rows) > 2000) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'message' => 'Data tidak valid atau melebihi batas 2.000 baris.']);
        exit;
    }

    $inputColumns = array_keys($columns);
    $insertColumns = $config['insert_columns'] ?? $inputColumns;
    foreach ($insertColumns as $column) {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', (string) $column)) {
            throw new InvalidArgumentException('Nama kolom tujuan import tidak valid.');
        }
    }
    $quotedColumns = implode(', ', array_map(static fn($column) => '`' . $column . '`', $insertColumns));
    $placeholders = implode(', ', array_fill(0, count($insertColumns), '?'));
    $insertSql = 'INSERT INTO `' . $table . '` (' . $quotedColumns . ') VALUES (' . $placeholders . ')';
    $upsertUpdateColumns = $config['upsert_update_columns'] ?? [];
    foreach ($upsertUpdateColumns as $column) {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', (string) $column) || !in_array($column, $insertColumns, true)) {
            throw new InvalidArgumentException('Nama kolom pembaruan import tidak valid.');
        }
    }
    if ($upsertUpdateColumns) {
        $updates = array_map(static fn($column) => '`' . $column . '` = VALUES(`' . $column . '`)', $upsertUpdateColumns);
        $insertSql .= ' ON DUPLICATE KEY UPDATE ' . implode(', ', $updates);
    }
    $insert = $pdo->prepare($insertSql);
    $required = $config['required'] ?? $inputColumns;
    $maxLengths = $config['max_lengths'] ?? [];
    $validator = $config['validate_row'] ?? null;
    $transformRow = $config['transform_row'] ?? null;
    $imported = 0;
    $skipped = 0;
    $errors = [];

    foreach ($rows as $index => $row) {
        $line = $index + 2;
        if (!is_array($row) || count($row) !== count($inputColumns)) {
            $skipped++;
            if (count($errors) < 10) {
                $errors[] = 'Baris ' . $line . ': jumlah kolom tidak sesuai.';
            }
            continue;
        }

        $record = [];
        $values = [];
        $rowError = '';
        foreach ($inputColumns as $columnIndex => $column) {
            $value = trim((string) ($row[$columnIndex] ?? ''));
            $record[$column] = $value;
            $values[] = $value;
            if (in_array($column, $required, true) && $value === '') {
                $rowError = 'Kolom ' . $columns[$column] . ' wajib diisi.';
                break;
            }
            if (isset($maxLengths[$column]) && function_exists('mb_strlen') && mb_strlen($value, 'UTF-8') > $maxLengths[$column]) {
                $rowError = 'Kolom ' . $columns[$column] . ' melebihi ' . (int) $maxLengths[$column] . ' karakter.';
                break;
            }
        }
        if ($rowError === '' && is_callable($validator)) {
            $rowError = (string) ($validator($record) ?? '');
        }
        if ($rowError === '' && is_callable($transformRow)) {
            $transformed = $transformRow($record);
            if (is_string($transformed)) {
                $rowError = $transformed;
            } elseif (!is_array($transformed)) {
                $rowError = 'Data tidak dapat diproses.';
            } else {
                $values = [];
                foreach ($insertColumns as $column) {
                    if (!array_key_exists($column, $transformed)) {
                        $rowError = 'Data hasil pemetaan tidak lengkap.';
                        break;
                    }
                    $values[] = $transformed[$column];
                }
            }
        }
        if ($rowError !== '') {
            $skipped++;
            if (count($errors) < 10) {
                $errors[] = 'Baris ' . $line . ': ' . $rowError;
            }
            continue;
        }

        try {
            $insert->execute($values);
            $imported++;
        } catch (PDOException $exception) {
            $skipped++;
            if (count($errors) < 10) {
                $errors[] = 'Baris ' . $line . ': data duplikat atau tidak sesuai aturan database.';
            }
        }
    }

    echo json_encode([
        'ok' => true,
        'message' => 'Impor selesai: ' . $imported . ' berhasil, ' . $skipped . ' dilewati.',
        'imported' => $imported,
        'skipped' => $skipped,
        'errors' => $errors,
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function master_data_excel_render_tools(string $pageUrl, array $headers, string $filename, string $csrfToken, ?string $templateUrl = null): void
{
    $exportUrl = $pageUrl . (str_contains($pageUrl, '?') ? '&' : '?') . 'excel_action=export_json';
    ?>
    <section class="mb-5 flex flex-col gap-4 border-y border-slate-200 bg-white px-4 py-4 sm:flex-row sm:items-end sm:justify-between sm:px-5" data-master-excel data-export-url="<?= master_data_excel_escape($exportUrl); ?>" data-headers="<?= master_data_excel_escape(json_encode(array_values($headers), JSON_UNESCAPED_UNICODE)); ?>" data-filename="<?= master_data_excel_escape($filename); ?>">
        <div class="flex flex-wrap gap-2">
            <?php if ($templateUrl !== null): ?>
                <a href="<?= master_data_excel_escape($templateUrl); ?>" download class="inline-flex items-center gap-2 rounded-md border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 transition hover:border-emerald-700 hover:text-emerald-800">Unduh template</a>
            <?php else: ?>
            <button type="button" data-template-button class="inline-flex items-center gap-2 rounded-md border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 transition hover:border-emerald-700 hover:text-emerald-800">Unduh template</button>
            <?php endif; ?>
            <button type="button" data-export-button class="inline-flex items-center gap-2 rounded-md border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 transition hover:border-emerald-700 hover:text-emerald-800">Export Excel</button>
        </div>
        <form data-import-form data-import-url="<?= master_data_excel_escape($pageUrl); ?>" class="flex flex-col gap-2 sm:flex-row sm:items-end">
            <input type="hidden" name="action" value="import_excel">
            <input type="hidden" name="csrf_token" value="<?= master_data_excel_escape($csrfToken); ?>">
            <label class="text-xs font-medium text-slate-600">Import Excel (.xlsx, .xls, .csv)
                <input type="file" name="excel_file" accept=".xlsx,.xls,.csv" required class="mt-1 block max-w-full text-xs text-slate-600 file:mr-3 file:rounded-md file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-slate-700 hover:file:bg-slate-200">
            </label>
            <button type="submit" data-import-button class="rounded-md bg-emerald-700 px-4 py-2 text-sm font-semibold text-white transition hover:bg-emerald-800">Import</button>
        </form>
        <p data-excel-result class="hidden basis-full text-sm" role="status" aria-live="polite"></p>
    </section>
    <?php
}