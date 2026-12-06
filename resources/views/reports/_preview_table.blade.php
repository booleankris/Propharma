{{-- Reusable table renderer for report preview (single sheet) --}}
<div class="overflow-x-auto w-full max-h-[70vh] border border-slate-300 bg-white shadow-sm rounded-lg" style="font-family: Arial, sans-serif;">
    <table class="w-full text-left text-[12px] text-slate-800 whitespace-nowrap border-collapse">
        <tbody class="bg-white">
            @php
                // Cari jumlah kolom terbanyak untuk colspan (abaikan notice row agar tidak melebarkan kolom)
                $maxCols = 1;
                foreach($rows as $r) {
                    if (is_array($r)) {
                        $rowStr = implode(' ', array_filter($r, fn($v) => is_scalar($v)));
                        if (stripos($rowStr, 'Menampilkan ') !== false) {
                            continue;
                        }
                        if (count($r) > $maxCols) {
                            $maxCols = count($r);
                        }
                    }
                }
                $headerMap = [];
                $supplierNameColumn = null;
                $supplierCodeColumn = null;
                foreach ($rows as $candidateRow) {
                    if (!is_array($candidateRow)) continue;
                    $candidateHeaders = array_map(fn($c) => strtolower(trim((string)$c)), $candidateRow);
                    $supplierNameColumn = array_search('nm_kreditur', $candidateHeaders, true);
                    if ($supplierNameColumn !== false) {
                        $supplierCodeColumn = array_search('kd_kreditur', $candidateHeaders, true);
                        break;
                    }
                    $supplierNameColumn = null;
                }
                $mergedCellSpans = [];
                $mergedCellSkips = [];
                if ($supplierNameColumn !== null && $supplierNameColumn !== false) {
                    for ($i = 0; $i < count($rows); $i++) {
                        if (!is_array($rows[$i] ?? null)) continue;
                        $supplierName = trim((string)($rows[$i][$supplierNameColumn] ?? ''));
                        if ($supplierName === '' || stripos($supplierName, 'subtotal') === 0 || strtoupper($supplierName) === 'TOTAL') continue;
                        $span = 1;
                        for ($j = $i + 1; $j < count($rows); $j++) {
                            if (!is_array($rows[$j] ?? null)) break;
                            $nextName = trim((string)($rows[$j][$supplierNameColumn] ?? ''));
                            $nextCode = $supplierCodeColumn !== false && $supplierCodeColumn !== null
                                ? trim((string)($rows[$j][$supplierCodeColumn] ?? ''))
                                : '';
                            if ($nextName !== '' || $nextCode !== '') break;
                            $span++;
                            $mergedCellSkips[$j][$supplierNameColumn] = true;
                            if ($supplierCodeColumn !== false && $supplierCodeColumn !== null) {
                                $mergedCellSkips[$j][$supplierCodeColumn] = true;
                            }
                        }
                        if ($span > 1) {
                            $mergedCellSpans[$i][$supplierNameColumn] = $span;
                            if ($supplierCodeColumn !== false && $supplierCodeColumn !== null) {
                                $mergedCellSpans[$i][$supplierCodeColumn] = $span;
                            }
                        }
                        $i += $span - 1;
                    }
                }
            @endphp
            @foreach($rows as $rowIndex => $row)
                @php
                    $isHeader = false;
                    $isSubTotal = false;
                    $isGrandTotal = false;
                    $isGroupHeader = false;
                    $isTitle = $rowIndex === 0;

                    $rowText = is_array($row) ? implode(' ', array_filter($row, fn($v) => is_scalar($v))) : (string)$row;
                    $isNoticeRow = stripos($rowText, 'Menampilkan ') !== false && (stripos($rowText, 'baris pertama') !== false || stripos($rowText, 'Unduh file Excel') !== false);

                    if (!$isNoticeRow && is_array($row) && count($row) > 1) {
                        $firstCell = trim((string)($row[0] ?? ''));
                        $secondCell = trim((string)($row[1] ?? ''));

                        if (in_array(strtolower($firstCell), ['no', 'no.', 'no ', 'id', 'nm_kreditur', 'kreditur', 'kode', 'kd_kreditur'])) {
                            $isHeader = true;
                            $headerMap = array_map(fn($c) => strtolower(trim((string)$c)), $row);
                        }

                        foreach ($row as $cVal) {
                            if (is_string($cVal) && trim($cVal) !== '') {
                                $cLower = strtolower(trim($cVal));
                                if (str_starts_with($cLower, 'sub total') || str_starts_with($cLower, 'subtotal')) {
                                    $isSubTotal = true;
                                }
                                if ($cLower === 'total' || str_starts_with($cLower, 'grand total') || $cLower === 'jumlah total' || str_starts_with($cLower, 'total ') || str_starts_with($cLower, 'potongan')) {
                                    $isGrandTotal = true;
                                }
                            }
                        }
                        if ($firstCell !== '' && !in_array(strtolower($firstCell), ['no', 'no.', 'no ', 'id', 'nm_kreditur', 'kreditur', 'kode', 'kd_kreditur']) && $secondCell === '') {
                            $isGroupHeader = true;
                        }
                    }
                    $isReturRow = !$isHeader && !$isGrandTotal && !$isSubTotal && (
                        str_contains($rowText, '(RETUR)')
                        || (is_array($row) && in_array(trim((string) ($row[2] ?? '')), ['RT'], true))
                        || (is_array($row) && str_starts_with(trim((string) ($row[3] ?? '')), 'RT'))
                    );
                @endphp
                
                @if($isNoticeRow)
                    <tr class="bg-amber-50/80 border-y border-amber-200 text-amber-900">
                        <td class="px-4 py-3 text-center text-xs font-medium italic" colspan="{{ $maxCols }}">
                            <div class="flex items-center justify-center gap-2">
                                <svg class="w-4 h-4 text-amber-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                <span>{{ is_array($row) ? (collect($row)->first(fn($v) => stripos((string)$v, 'Menampilkan') !== false) ?? ($row[0] ?? '')) : $row }}</span>
                            </div>
                        </td>
                    </tr>
                @elseif(empty($row))
                    <tr class="{{ $isTitle ? 'font-bold text-[14px] text-slate-900' : '' }}">
                        <td class="px-2 py-1 border border-slate-200" colspan="{{ $maxCols }}"></td>
                    </tr>
                @else
                    <tr class="{{ $isHeader ? 'bg-slate-100 font-bold text-slate-900 border-b border-slate-300 sticky top-0' : '' }} {{ $isSubTotal || $isGrandTotal ? 'bg-slate-50 font-bold text-slate-900 border-t-2 border-slate-400' : '' }} {{ $isGroupHeader ? 'bg-slate-50 font-bold text-slate-800' : '' }} {{ $isReturRow ? 'bg-rose-50/40 text-red-700' : '' }} {{ $isTitle ? 'font-bold text-[14px] text-slate-900' : '' }}">
                        @if(!is_array($row) || count($row) === 1)
                            @php
                                $singleText = trim((string) (is_array($row) ? ($row[0] ?? '') : $row));
                                $isNoteLine = str_starts_with($singleText, '* Catatan:');
                            @endphp
                            <td class="px-3 py-1.5 border border-slate-200 {{ $isNoteLine ? 'italic text-slate-500 bg-slate-50/70 text-[11px]' : '' }}" colspan="{{ $maxCols }}">
                                {{ $singleText }}
                            </td>
                        @else
                            @foreach($row as $colIndex => $col)
                                @if(isset($mergedCellSkips[$rowIndex][$colIndex]))
                                    @continue
                                @endif
                                @php
                                    $colStr = trim((string)$col);
                                    $colHeader = $headerMap[$colIndex] ?? '';

                                    // Kolom yang merupakan kode/ID/teks tidak boleh diformat angka:
                                    $isCodeOrTextHeader = false;
                                    $codeKeywords = [
                                        'kode', 'code', 'struk', 'faktur', 'nomor', 'no.', 'no ', 'batch',
                                        'rekening', 'telepon', 'telp', 'hp', 'nik', 'transaksi', 'waktu',
                                        'tanggal', 'tgl', 'shift', 'tipe', 'jenis', 'nama', 'pasien', 'dokter',
                                        'kasir', 'user', 'resep', 'ed', 'barcode', 'satuan', 'kategori', 'pabrik', 'alamat'
                                    ];
                                    $numericKeywords = [
                                        'total', 'diskon', 'discount', 'disc', 'value', 'potongan', 'harga', 'price', 'qty', 'jumlah',
                                        'nominal', 'subtotal', 'sub total', 'bayar', 'kembali', 'netto', 'bruto',
                                        'dpp', 'ppn', 'lembar', 'r/', 'jasa', 'embalase', 'nilai', 'omzet', 'saldo',
                                        'uang', 'kurang', 'masuk', 'keluar', 'awal', 'fisik', 'selisih', 'kredit', 'penjualan', 'pembelian'
                                    ];

                                    foreach ($codeKeywords as $ck) {
                                        if (stripos($colHeader, $ck) !== false) {
                                            $isNum = false;
                                            foreach ($numericKeywords as $nk) {
                                                if (stripos($colHeader, $nk) !== false) {
                                                    $isNum = true;
                                                    break;
                                                }
                                            }
                                            if (!$isNum) {
                                                $isCodeOrTextHeader = true;
                                                break;
                                            }
                                        }
                                    }

                                    // Cek apakah string memiliki leading zero (seperti "000100012") yang bukan angka desimal 0.x
                                    $hasLeadingZero = (strlen($colStr) > 1 && $colStr[0] === '0' && $colStr[1] !== '.');

                                    $shouldNotFormat = $isHeader || $isCodeOrTextHeader || $hasLeadingZero;
                                    $isNumeric = is_numeric($col) && $colStr !== '' && !$shouldNotFormat;
                                    $isNoCol = ($colIndex === 0 && !$isHeader && $colStr !== '' && in_array(strtolower($headerMap[0] ?? ''), ['no', 'no.', 'no ', 'id']));
                                    $isCenterCol = $isHeader || $isNoCol || stripos($colHeader, 'struk') !== false || stripos($colHeader, 'tanggal') !== false || stripos($colHeader, 'tgl') !== false || stripos($colHeader, 'shift') !== false || stripos($colHeader, 'tempo') !== false || stripos($colHeader, 'wkt') !== false || stripos($colHeader, 'jns') !== false || stripos($colHeader, 'no_terima') !== false || stripos($colHeader, 'no terima') !== false;
                                    $isRightCol = $isNumeric || stripos($colHeader, 'faktur') !== false || str_starts_with($colStr, 'Jasa:') || str_starts_with($colStr, 'Ongkir:') || ($colStr === '-' && (stripos($colHeader, 'jasa') !== false || stripos($colHeader, 'ongkir') !== false || stripos($colHeader, 'total') !== false || stripos($colHeader, 'subtotal') !== false || stripos($colHeader, 'diskon') !== false));
                                @endphp
                                <td @if(isset($mergedCellSpans[$rowIndex][$colIndex])) rowspan="{{ $mergedCellSpans[$rowIndex][$colIndex] }}" @endif class="px-3 py-1.5 border border-slate-200 align-middle {{ $isCenterCol ? 'text-center' : ($isRightCol ? 'text-right' : 'text-left') }} {{ $isNumeric && (float)$col < 0 ? 'text-red-600' : '' }}">
                                    @if($shouldNotFormat)
                                        {{ $col }}
                                    @elseif($isNumeric)
                                        {{ number_format((float)$col, str_contains($colStr, '.') && fmod((float)$col, 1) !== 0.0 ? 2 : 0, ',', '.') }}
                                    @else
                                        {{ $col }}
                                    @endif
                                </td>
                            @endforeach
                        @endif
                    </tr>
                @endif
            @endforeach
            @if(count($rows) === 0)
                <tr>
                    <td class="px-4 py-8 text-center text-slate-500" colspan="100%">Tidak ada data.</td>
                </tr>
            @endif
        </tbody>
    </table>
</div>
