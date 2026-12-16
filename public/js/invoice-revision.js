(function () {
    'use strict';

    const config = JSON.parse(document.getElementById('revision-page-data').textContent);
    const ORDER_ID = config.orderId;
    const SEARCH_MEDICINE_URL = config.searchMedicineUrl;
    const ALL_DETAILS = config.details;
    const BPBA_ITEMS = config.orderItems;
    const ALL_ITEMS = config.items;

        function parseRupiah(value) {
            if (!value) return 0;
            return parseInt(value.toString().replace(/[^\d]/g, ''), 10) || 0;
        }

        function formatRupiah(value) {
            const number = Number(value) || 0;
            return new Intl.NumberFormat('id-ID', {
                style: 'currency',
                currency: 'IDR',
                minimumFractionDigits: 0
            }).format(number);
        }

        function formatInputRupiah(e) {
            let val = parseRupiah(e.target.value);
            e.target.value = val ? formatRupiah(val) : '';
        }

        // ================== RECALC TOTALS ==================
        function nominalDiscount(gross, value) {
            return (value <= 100 && value > 0) ? (gross * value / 100) : value;
        }

        function recalcEditTotal() {
            const qtyEl = document.getElementById('edit_qty_received');
            const priceEl = document.getElementById('edit_raw_price');
            const discEl = document.getElementById('edit_discount');
            const extraDiscEl = document.getElementById('edit_extra_discount');
            const totalEl = document.getElementById('edit_total');

            const qty = qtyEl ? (parseFloat(qtyEl.value) || 0) : 0;
            const price = priceEl ? parseRupiah(priceEl.value) : 0;
            const disc = discEl ? (parseFloat(discEl.value) || 0) : 0;
            const extraDisc = extraDiscEl ? (parseFloat(extraDiscEl.value) || 0) : 0;
            const gross = qty * price;
            const net = Math.max(0, gross - nominalDiscount(gross, disc) - nominalDiscount(gross, extraDisc));
            if (totalEl) totalEl.value = formatRupiah(net);
        }

        function recalcAddTotal() {
            const qtyEl = document.getElementById('add_qty_received');
            const priceEl = document.getElementById('add_raw_price');
            const discEl = document.getElementById('add_discount');
            const extraDiscEl = document.getElementById('add_extra_discount');
            const totalEl = document.getElementById('add_total');

            const qty = qtyEl ? (parseFloat(qtyEl.value) || 0) : 0;
            const price = priceEl ? parseRupiah(priceEl.value) : 0;
            const disc = discEl ? (parseFloat(discEl.value) || 0) : 0;
            const extraDisc = extraDiscEl ? (parseFloat(extraDiscEl.value) || 0) : 0;
            const gross = qty * price;
            const net = Math.max(0, gross - nominalDiscount(gross, disc) - nominalDiscount(gross, extraDisc));
            if (totalEl) totalEl.value = formatRupiah(net);
        }

        document.addEventListener('DOMContentLoaded', function() {
            const bindRecalc = (id, event, fn) => {
                const el = document.getElementById(id);
                if (el) el.addEventListener(event, fn);
            };

            bindRecalc('edit_qty_received', 'input', recalcEditTotal);
            bindRecalc('edit_raw_price', 'input', e => { formatInputRupiah(e); recalcEditTotal(); });
            bindRecalc('edit_discount', 'input', recalcEditTotal);
            bindRecalc('edit_extra_discount', 'input', recalcEditTotal);
            bindRecalc('edit_qty_received', 'input', updateEditQuantityEquivalence);

            bindRecalc('add_qty_received', 'input', () => { recalcAddTotal(); updateAddQuantityEquivalence(); });
            bindRecalc('add_raw_price', 'input', e => { formatInputRupiah(e); recalcAddTotal(); });
            bindRecalc('add_discount', 'input', recalcAddTotal);
            bindRecalc('add_extra_discount', 'input', recalcAddTotal);

            const receivingInput = document.getElementById('revisionFilterReceiving');
            const medicineInput = document.getElementById('revisionFilterMedicine');
            const pbfSelect = document.getElementById('revisionFilterPbf');
            const resetButton = document.getElementById('revisionFilterReset');
            const countLabel = document.getElementById('revisionFilterCount');
            const emptyState = document.getElementById('revisionFilterEmpty');

            const normalizeSearch = value => (value || '').toLocaleLowerCase('id-ID').trim();
            const applyRevisionFilters = () => {
                if (!receivingInput || !medicineInput || !pbfSelect) return;

                const receivingQuery = normalizeSearch(receivingInput.value);
                const medicineQuery = normalizeSearch(medicineInput.value);
                const selectedPbf = pbfSelect.value;
                let visibleItems = 0;
                let visibleEmptyDetails = 0;
                const detailItemsById = new Map();
                document.querySelectorAll('[data-revision-detail-item]').forEach(row => {
                    const detailId = row.dataset.detailId;
                    if (!detailItemsById.has(detailId)) detailItemsById.set(detailId, []);
                    detailItemsById.get(detailId).push(row);
                });

                document.querySelectorAll('[data-revision-detail-header]').forEach(header => {
                    const detailId = header.dataset.detailId;
                    const receivingMatches = normalizeSearch(header.dataset.receivingCode).includes(receivingQuery);
                    const detailItems = detailItemsById.get(detailId) || [];
                    const emptyRow = document.querySelector(`[data-revision-detail-empty][data-detail-id="${detailId}"]`);

                    let matchedItems = 0;
                    detailItems.forEach(row => {
                        const medicineMatches = normalizeSearch(row.dataset.medicineName).includes(medicineQuery);
                        const pbfMatches = !selectedPbf || row.dataset.pbfCode === selectedPbf;
                        const visible = receivingMatches && medicineMatches && pbfMatches;
                        row.classList.toggle('hidden', !visible);
                        if (visible) matchedItems++;
                    });

                    const emptyPbfMatches = !selectedPbf || header.dataset.pbfCode === selectedPbf;
                    const showEmpty = Boolean(emptyRow) && receivingMatches && !medicineQuery && emptyPbfMatches;
                    if (emptyRow) emptyRow.classList.toggle('hidden', !showEmpty);

                    const showHeader = matchedItems > 0 || showEmpty;
                    header.classList.toggle('hidden', !showHeader);
                    visibleItems += matchedItems;
                    if (showEmpty) visibleEmptyDetails++;
                });

                let visibleOrphans = 0;
                document.querySelectorAll('[data-revision-orphan-item]').forEach(row => {
                    const medicineMatches = normalizeSearch(row.dataset.medicineName).includes(medicineQuery);
                    const pbfMatches = !selectedPbf || row.dataset.pbfCode === selectedPbf;
                    const visible = !receivingQuery && medicineMatches && pbfMatches;
                    row.classList.toggle('hidden', !visible);
                    if (visible) visibleOrphans++;
                });
                const orphanHeader = document.querySelector('[data-revision-orphan-header]');
                if (orphanHeader) orphanHeader.classList.toggle('hidden', visibleOrphans === 0);

                const totalVisibleItems = visibleItems + visibleOrphans;
                const hasVisibleRows = totalVisibleItems > 0 || visibleEmptyDetails > 0;
                if (emptyState) emptyState.classList.toggle('hidden', hasVisibleRows);
                const noDetailsRow = document.querySelector('[data-revision-no-details]');
                if (noDetailsRow) {
                    const hasOrphanRows = document.querySelectorAll('[data-revision-orphan-item]').length > 0;
                    noDetailsRow.classList.toggle('hidden', hasOrphanRows);
                }
                if (countLabel) {
                    countLabel.textContent = `${totalVisibleItems} item tampil` +
                        (visibleEmptyDetails ? ` · ${visibleEmptyDetails} nomor terima kosong` : '');
                }
            };

            if (receivingInput && medicineInput && pbfSelect) {
                receivingInput.addEventListener('input', applyRevisionFilters);
                medicineInput.addEventListener('input', applyRevisionFilters);
                pbfSelect.addEventListener('change', applyRevisionFilters);
                if (resetButton) {
                    resetButton.addEventListener('click', () => {
                        receivingInput.value = '';
                        medicineInput.value = '';
                        pbfSelect.value = '';
                        applyRevisionFilters();
                    });
                }
                applyRevisionFilters();
            }
        });

        // ================== MODAL TAMBAH OBAT ==================
        function populateInvoiceMedicineOptions(detailsId) {
            const select = document.getElementById('add_order_items_id');
            const invoiceItemIds = new Set(ALL_ITEMS
                .filter(item => String(item.details_id) === String(detailsId))
                .map(item => String(item.order_items_id)));
            const items = BPBA_ITEMS.filter(item => invoiceItemIds.has(String(item.id)));

            select.options.length = 0;
            select.add(new Option(items.length
                ? '-- Pilih Obat dari Faktur Ini --'
                : '-- Tidak ada obat pada faktur ini --', ''));
            select.disabled = items.length === 0;

            items.forEach(item => {
                const option = new Option(
                    `${item.medicine_name} (Pesan: ${item.ordered_qty}, Diterima: ${item.received_qty}, Sisa: ${item.remaining_qty})`,
                    item.id
                );
                option.dataset.price = item.price;
                option.dataset.rawPrice = item.raw_price;
                option.dataset.content = item.content;
                option.dataset.disc = item.discount;
                option.dataset.rem = item.remaining_qty;
                option.dataset.pack = item.pack ? '1' : '0';
                option.dataset.unit = item.unit || '';
                option.dataset.packaging = item.packaging || '';
                select.add(option);
            });
        }

        function openAddModal(detailsId, detailsCode) {
            document.getElementById('add_receiving_details_id').value = detailsId;
            document.getElementById('add_target_code').innerText = detailsCode;

            populateInvoiceMedicineOptions(detailsId);

            // Reset inputs
            document.getElementById('add_order_items_id').value = '';
            document.getElementById('add_batch').value = '';
            document.getElementById('add_expired_date').value = '';
            document.getElementById('add_qty_received').value = '';
            document.getElementById('add_raw_price').value = '';
            document.getElementById('add_discount').value = '';
            document.getElementById('add_extra_discount').value = '';
            document.getElementById('add_total').value = '';
            document.getElementById('add_status').value = '1';
            document.getElementById('add_content').value = '';
            document.getElementById('add_pack').checked = false;
            document.getElementById('add_pack').disabled = false;
            addBasePrice = 0;
            addContent = 1;
            setQuantityUnitLabel('add', '', '', 1, false);
            setAddMode('bpba');

            document.getElementById('addModal').classList.remove('hidden');
            document.getElementById('addModal').classList.add('flex');
        }

        function closeAddModal() {
            document.getElementById('addModal').classList.add('hidden');
            document.getElementById('addModal').classList.remove('flex');
        }

        function onSelectOrderItem() {
            const select = document.getElementById('add_order_items_id');
            const opt = select.options[select.selectedIndex];
            if (!opt || !opt.value) return;

            const basePrice = parseFloat(opt.dataset.rawPrice) || 0;
            const disc = parseFloat(opt.dataset.disc) || 0;
            const rem = parseFloat(opt.dataset.rem) || 0;

            addBasePrice = basePrice;
            addContent = parseFloat(opt.dataset.content) || 1;
            document.getElementById('add_content').value = addContent;
            document.getElementById('add_pack').checked = opt.dataset.pack === '1';
            document.getElementById('add_pack').disabled = true;
            setQuantityUnitLabel('add', opt.dataset.unit, opt.dataset.packaging, addContent, opt.dataset.pack === '1');
            applyAddPackPrice();

            if (rem > 0) {
                document.getElementById('add_qty_received').value = rem;
            }
            if (disc > 0) {
                document.getElementById('add_discount').value = disc;
            }
            recalcAddTotal();
        }

        function applyAddPackPrice() {
            const pack = document.getElementById('add_pack').checked;
            const price = pack && addContent > 1 ? (addBasePrice * addContent) : addBasePrice;
            document.getElementById('add_raw_price').value = formatRupiah(price);

            const boxInfo = document.getElementById('add_box_price_info');
            if (boxInfo) {
                boxInfo.textContent = pack && addContent > 1 ? `(Box: ${formatRupiah(price)})` : '';
            }
            if (addMode === 'master') {
                const selected = masterCache[document.getElementById('add_medicine_id').value];
                setQuantityUnitLabel('add', selected?.unit, selected?.packaging, addContent, pack);
            }
        }

        function formatQty(value) {
            return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(Number(value) || 0);
        }

        function setQuantityUnitLabel(prefix, unit, packaging, content, isPack) {
            const qty = parseFloat(document.getElementById(`${prefix}_qty_received`)?.value) || 0;
            const quantityUnit = isPack ? (packaging || 'kemasan') : (unit || 'unit');
            const label = document.getElementById(`${prefix}_qty_label`);
            const info = document.getElementById(`${prefix}_quantity_equivalence`);
            if (label) label.textContent = `QTY Diterima (${quantityUnit})${prefix === 'add' ? ' *' : ''}`;
            if (info) {
                const factor = isPack ? Math.max(1, parseInt(content, 10) || 1) : 1;
                if (isPack && factor > 1) {
                    info.textContent = `${formatQty(qty)} ${quantityUnit} = ${formatQty(qty * factor)} ${unit || 'unit'} stok`;
                    info.classList.remove('hidden');
                } else {
                    info.textContent = '';
                    info.classList.add('hidden');
                }
            }
        }

        function updateAddQuantityEquivalence() {
            if (addMode === 'bpba') {
                const select = document.getElementById('add_order_items_id');
                const opt = select?.options[select.selectedIndex];
                if (opt?.value) setQuantityUnitLabel('add', opt.dataset.unit, opt.dataset.packaging, addContent, opt.dataset.pack === '1');
                else setQuantityUnitLabel('add', '', '', 1, false);
            } else {
                const selected = masterCache[document.getElementById('add_medicine_id').value];
                if (selected) setQuantityUnitLabel('add', selected.unit, selected.packaging, addContent, document.getElementById('add_pack').checked);
                else setQuantityUnitLabel('add', '', '', 1, false);
            }
        }

        function updateEditQuantityEquivalence() {
            const data = window.currentRevisionEditItem;
            if (!data) return;
            const medicine = data.order_items?.medicines || {};
            const isPack = data.receipt_is_pack !== null && data.receipt_is_pack !== undefined
                ? Boolean(Number(data.receipt_is_pack))
                : Number(data.order_items?.pack) === 1;
            const factor = data.stock_unit_factor || (isPack ? medicine.content : 1);
            setQuantityUnitLabel('edit', medicine.unit, medicine.packaging, factor, isPack);
        }

        function onAddPackChange() {
            applyAddPackPrice();
            recalcAddTotal();
        }

        // ================== MODE TAMBAH OBAT DARI MASTER ==================
        let addMode = 'bpba';
        let masterCache = {};
        let masterSearchTimer = null;
        let addBasePrice = 0;
        let addContent = 1;

        function setAddMode(mode) {
            addMode = mode;
            const bpbaBtn = document.getElementById('add_mode_bpba_btn');
            const masterBtn = document.getElementById('add_mode_master_btn');
            const bpbaSection = document.getElementById('section_bpba_select');
            const masterSection = document.getElementById('section_master_select');

            const active = 'px-3 py-2 rounded-lg text-xs font-semibold transition-all bg-blue-600 text-white shadow-sm';
            const inactive = 'px-3 py-2 rounded-lg text-xs font-semibold transition-all bg-white text-gray-700';

            if (mode === 'master') {
                bpbaBtn.className = inactive;
                masterBtn.className = active;
                bpbaSection.classList.add('hidden');
                masterSection.classList.remove('hidden');
                document.getElementById('add_order_items_id').value = '';
                document.getElementById('add_pack').disabled = false;
                updateAddQuantityEquivalence();
            } else {
                masterBtn.className = inactive;
                bpbaBtn.className = active;
                masterSection.classList.add('hidden');
                bpbaSection.classList.remove('hidden');
                resetMasterSelection();
                const selected = document.getElementById('add_order_items_id');
                const opt = selected?.options[selected.selectedIndex];
                document.getElementById('add_pack').disabled = Boolean(opt?.value);
                updateAddQuantityEquivalence();
            }
        }

        function resetMasterSelection() {
            document.getElementById('add_medicine_id').value = '';
            document.getElementById('master_search_input').value = '';
            document.getElementById('master_selected_medicine_name').textContent = '-';
            document.getElementById('master_selected_medicine').classList.add('hidden');
            document.getElementById('master_search_dropdown').classList.add('hidden');
            masterCache = {};
        }

        function searchMasterMedicine(value) {
            clearTimeout(masterSearchTimer);
            const dropdown = document.getElementById('master_search_dropdown');
            const keyword = (value || '').trim();

            if (keyword.length < 2) {
                dropdown.classList.add('hidden');
                return;
            }

            dropdown.innerHTML = '<div class="p-3 text-xs text-gray-400 italic text-center">Mencari...</div>';
            dropdown.classList.remove('hidden');

            masterSearchTimer = setTimeout(() => fetchMasterMedicine(keyword), 300);
        }

        async function fetchMasterMedicine(keyword) {
            const dropdown = document.getElementById('master_search_dropdown');
            try {
                const res = await axios.get(SEARCH_MEDICINE_URL, {
                    params: { search: keyword }
                });
                const items = res.data.data || [];

                items.forEach(item => {
                    masterCache[item.id] = item;
                });

                if (items.length === 0) {
                    dropdown.innerHTML = '<div class="p-3 text-xs text-gray-400 italic text-center">Tidak ditemukan</div>';
                } else {
                    dropdown.innerHTML = items.map(item => {
                        const sub = [item.code, item.factory_name].filter(Boolean).join(' &bull; ');
                        return `
                            <button type="button" onclick="selectMasterMedicine(${item.id})"
                                class="w-full text-left px-3 py-2 hover:bg-blue-50 flex items-center justify-between gap-2 border-b border-gray-50 last:border-0">
                                <div class="min-w-0">
                                    <div class="text-xs font-semibold text-gray-800 truncate">${item.name}</div>
                                    <div class="text-[11px] text-gray-500">${sub}</div>
                                </div>
                                <span class="text-[11px] font-bold text-gray-700 whitespace-nowrap">${formatRupiah(item.raw_price)}</span>
                            </button>
                        `;
                    }).join('');
                }
                dropdown.classList.remove('hidden');
            } catch (err) {
                dropdown.innerHTML = '<div class="p-3 text-xs text-red-500 italic text-center">Gagal memuat data</div>';
                dropdown.classList.remove('hidden');
            }
        }

        function selectMasterMedicine(id) {
            const item = masterCache[id];
            if (!item) return;

            addBasePrice = parseFloat(item.raw_price) || 0;
            addContent = parseInt(item.content) || 1;

            document.getElementById('add_medicine_id').value = item.id;
            document.getElementById('master_selected_medicine_name').textContent = `${item.name} (${item.code})`;
            document.getElementById('master_selected_medicine').classList.remove('hidden');
            document.getElementById('master_search_input').value = item.name;
            document.getElementById('master_search_dropdown').classList.add('hidden');
            document.getElementById('add_content').value = addContent;
            document.getElementById('add_pack').checked = false;
            document.getElementById('add_pack').disabled = false;
            setQuantityUnitLabel('add', item.unit, item.packaging, addContent, false);
            applyAddPackPrice();
            recalcAddTotal();
        }

        document.addEventListener('click', function (e) {
            const wrapper = document.getElementById('section_master_select');
            if (wrapper && !wrapper.contains(e.target)) {
                const dropdown = document.getElementById('master_search_dropdown');
                if (dropdown) dropdown.classList.add('hidden');
            }
        }, true);

        async function submitAddMedicine() {
            const detailsId = document.getElementById('add_receiving_details_id').value;
            const batch = document.getElementById('add_batch').value.trim();
            const expDate = document.getElementById('add_expired_date').value;
            const qty = parseFloat(document.getElementById('add_qty_received').value) || 0;
            const rawPrice = parseRupiah(document.getElementById('add_raw_price').value);

            if (!batch) {
                alert('Harap isi No. Batch.');
                return;
            }
            if (!expDate) {
                alert('Harap pilih Exp Date.');
                return;
            }
            if (qty <= 0) {
                alert('Kuantitas diterima harus lebih dari 0.');
                return;
            }
            if (rawPrice <= 0) {
                alert('HNA / Raw Price harus diisi.');
                return;
            }

            const payload = {
                receiving_details_id: detailsId,
                batch: batch,
                expired_date: expDate,
                qty_received: qty,
                raw_price: rawPrice,
                discount: parseFloat(document.getElementById('add_discount').value) || 0,
                extra_discount: parseFloat(document.getElementById('add_extra_discount').value) || 0,
                status: document.getElementById('add_status').value || 1,
                pack: document.getElementById('add_pack').checked ? 1 : 0,
                total: parseRupiah(document.getElementById('add_total').value),
            };

            if (addMode === 'master') {
                const medicineId = document.getElementById('add_medicine_id').value;
                if (!medicineId) {
                    alert('Pilih obat dari master terlebih dahulu.');
                    return;
                }
                payload.medicine_id = medicineId;
            } else {
                const oiId = document.getElementById('add_order_items_id').value;
                if (!oiId) {
                    alert('Pilih obat dari faktur ini terlebih dahulu.');
                    return;
                }
                payload.order_items_id = oiId;
            }

            try {
                const res = await axios.post(`/orders/${ORDER_ID}/revision/add-item`, payload, {
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    }
                });

                if (res.data.success) {
                    if (typeof Swal !== 'undefined') {
                        await Swal.fire({
                            icon: 'success',
                            title: 'Berhasil',
                            text: res.data.message,
                            confirmButtonColor: '#2563eb'
                        });
                    } else {
                        alert(res.data.message);
                    }
                    location.reload();
                }
            } catch (err) {
                const msg = err.response?.data?.message || 'Gagal menambahkan obat ke nomor terima.';
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'error',
                        title: 'Gagal',
                        text: msg,
                        confirmButtonColor: '#2563eb'
                    });
                } else {
                    alert(msg);
                }
            }
        }

        // ================== EDIT MODAL ==================
        function editRow(btn) {
            const row = btn.closest('tr');
            const data = JSON.parse(row.dataset.item);
            window.currentRevisionEditItem = data;

            document.getElementById('edit_id').value = data.id;
            document.getElementById('edit_batch').value = data.batch;
            document.getElementById('edit_expired_date').value = data.expired_date;
            document.getElementById('edit_qty_received').value = data.qty_received;
            document.getElementById('edit_raw_price').value = formatRupiah(data.raw_price);
            document.getElementById('edit_discount').value = data.discount;
            document.getElementById('edit_extra_discount').value = data.extra_discount;
            document.getElementById('edit_status').value = data.status;
            document.getElementById('edit_total').value = formatRupiah(data.total);
            updateEditQuantityEquivalence();

            if (data.receiving_details_id) {
                document.getElementById('edit_receiving_details_id').value = data.receiving_details_id;
            }

            document.getElementById('editModal').classList.remove('hidden');
            document.getElementById('editModal').classList.add('flex');
        }

        function closeModal() {
            document.getElementById('editModal').classList.add('hidden');
            document.getElementById('editModal').classList.remove('flex');
        }

        function submitEdit() {
            const id = document.getElementById('edit_id').value;

            const payload = {
                receiving_details_id: document.getElementById('edit_receiving_details_id').value,
                batch: document.getElementById('edit_batch').value,
                expired_date: document.getElementById('edit_expired_date').value,
                qty_received: document.getElementById('edit_qty_received').value,
                raw_price: parseRupiah(document.getElementById('edit_raw_price').value),
                discount: parseFloat(document.getElementById('edit_discount').value) || 0,
                extra_discount: parseFloat(document.getElementById('edit_extra_discount').value) || 0,
                status: document.getElementById('edit_status').value,
                total: parseRupiah(document.getElementById('edit_total').value),
            };

            axios.put(`/receiving-items/${id}`, payload, {
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                }
            }).then(res => {
                if (res.data.success) {
                    iziToast.success({
                        title: 'Berhasil',
                        message: res.data.message,
                        position: 'topRight'
                    });
                    setTimeout(() => location.reload(), 700);
                }
            }).catch(err => {
                iziToast.error({
                    title: 'Gagal',
                    message: err.response?.data?.message ?? 'Gagal merevisi item',
                    position: 'topRight'
                });
            });
        }

        function deleteRow(id) {
            if (!confirm('Hapus item ini? Stok yang masih tersedia akan disesuaikan. Barang yang sudah terjual tidak akan ditarik ulang dari stok.')) return;

            axios.delete(`/receiving-items/${id}`, {
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                }
            }).then(res => {
                if (res.data.success) {
                    iziToast.success({
                        title: 'Berhasil',
                        message: res.data.message,
                        position: 'topRight'
                    });
                    setTimeout(() => location.reload(), 700);
                }
            }).catch(err => {
                iziToast.error({
                    title: 'Gagal',
                    message: err.response?.data?.message ?? 'Gagal menghapus item',
                    position: 'topRight'
                });
            });
        }

        // ================== MODAL GABUNG / PINDAH ITEM (UNIFIED) ==================
        let preselectedItemId = null;
        let preselectedSourceDetailsId = null;

        function openUnifiedMergeModal(itemId = null, sourceDetailsId = null) {
            preselectedItemId = itemId;
            preselectedSourceDetailsId = sourceDetailsId;

            const select = document.getElementById('unified_target_id');
            select.innerHTML = '';

            // Populate all receiving details
            ALL_DETAILS.forEach((d, idx) => {
                const opt = document.createElement('option');
                opt.value = d.id;
                opt.disabled = Boolean(d.is_paid);
                opt.textContent = `${d.code} ${d.invoice ? `(No. Faktur: ${d.invoice})` : ''}${d.is_paid ? ' — Terkunci (Sudah Dibayar)' : ''}`;
                select.appendChild(opt);
            });

            const newOpt = document.createElement('option');
            newOpt.value = '__new__';
            newOpt.textContent = '+ Pisahkan ke Faktur Baru';
            select.insertBefore(newOpt, select.firstChild);
            const firstExisting = ALL_DETAILS.find(d => !d.is_paid) || ALL_DETAILS[0];
            if (firstExisting) {
                select.value = firstExisting.id;
            }

            // If a sourceDetailsId is passed, default the target to the other unpaid detail (not the source)
            if (sourceDetailsId) {
                const otherDetail = ALL_DETAILS.find(d => d.id !== sourceDetailsId && !d.is_paid);
                if (otherDetail) {
                    select.value = otherDetail.id;
                }
            } else if (itemId) {
                const item = ALL_ITEMS.find(i => i.id === itemId);
                if (item && item.details_id) {
                    const otherDetail = ALL_DETAILS.find(d => d.id !== item.details_id && !d.is_paid);
                    if (otherDetail) {
                        select.value = otherDetail.id;
                    }
                }
            }

            onTargetDetailsChange();

            document.getElementById('unifiedMergeModal').classList.remove('hidden');
            document.getElementById('unifiedMergeModal').classList.add('flex');
        }

        function closeUnifiedMergeModal() {
            document.getElementById('unifiedMergeModal').classList.add('hidden');
            document.getElementById('unifiedMergeModal').classList.remove('flex');
            preselectedItemId = null;
            preselectedSourceDetailsId = null;
        }

        function onTargetDetailsChange() {
            const isNew = document.getElementById('unified_target_id').value === '__new__';
            const box = document.getElementById('unified_new_invoice_box');
            if (box) {
                box.classList.toggle('hidden', !isNew);
            }
            renderUnifiedItems();
        }

        function renderUnifiedItems() {
            const targetId = parseInt(document.getElementById('unified_target_id').value, 10);
            const container = document.getElementById('unified_items_list');
            container.innerHTML = '';

            // Items eligible to move: all items NOT in target details and not belonging to a paid faktur
            const eligibleItems = ALL_ITEMS.filter(i => i.details_id !== targetId && !i.details_is_paid);

            if (eligibleItems.length === 0) {
                container.innerHTML = `
                    <div class="p-6 text-center text-xs text-gray-400 italic">
                        Tidak ada item obat lain yang dapat dipindahkan ke Nomor Terima ini.
                    </div>
                `;
                updateUnifiedSelectedCount();
                return;
            }

            eligibleItems.forEach(item => {
                // Determine if this item should be pre-checked
                let isChecked = false;
                if (preselectedItemId && item.id === preselectedItemId) {
                    isChecked = true;
                } else if (preselectedSourceDetailsId && item.details_id === preselectedSourceDetailsId) {
                    isChecked = true;
                }

                const row = document.createElement('label');
                row.className =
                    'flex items-center gap-3 px-4 py-2.5 hover:bg-gray-50/80 cursor-pointer transition-colors';
                row.innerHTML = `
                    <input type="checkbox" name="unified_item_checkbox" value="${item.id}"
                        ${isChecked ? 'checked' : ''}
                        onchange="updateUnifiedSelectedCount()"
                        class="w-4 h-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 cursor-pointer">
                    <div class="flex-1 min-w-0">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-bold text-gray-800 truncate">${item.medicine_name}</span>
                            <span class="text-xs font-semibold text-gray-700 whitespace-nowrap">${formatRupiah(item.total)}</span>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 mt-0.5 text-[11px] text-gray-500">
                            <span class="inline-flex items-center px-1.5 py-0.2 rounded bg-gray-100 text-gray-700 font-mono">
                                Asal: ${item.details_code}${item.details_invoice ? ` (${item.details_invoice})` : ''}
                            </span>
                            <span>&bull; Batch: <span class="font-mono text-gray-600">${item.batch}</span></span>
                            <span>&bull; Exp: ${item.expired_date}</span>
                            <span>&bull; Qty: <strong class="text-gray-700">${item.qty}</strong></span>
                        </div>
                    </div>
                `;
                container.appendChild(row);
            });

            updateUnifiedSelectedCount();
        }

        function toggleSelectAllItems(selectAll) {
            const checkboxes = document.querySelectorAll('input[name="unified_item_checkbox"]');
            checkboxes.forEach(cb => {
                cb.checked = selectAll;
            });
            updateUnifiedSelectedCount();
        }

        function updateUnifiedSelectedCount() {
            const checked = document.querySelectorAll('input[name="unified_item_checkbox"]:checked');
            const label = document.getElementById('unified_selected_count');
            if (label) {
                label.textContent = `${checked.length} item terpilih`;
            }
        }

        async function submitUnifiedMerge() {
            const targetId = document.getElementById('unified_target_id').value;
            if (!targetId) {
                alert('Pilih Nomor Terima tujuan.');
                return;
            }

            const checkedBoxes = Array.from(document.querySelectorAll('input[name="unified_item_checkbox"]:checked'));
            const selectedIds = checkedBoxes.map(cb => parseInt(cb.value, 10));

            if (selectedIds.length === 0) {
                alert('Pilih minimal satu item obat yang ingin dipindahkan.');
                return;
            }

            const isNew = targetId === '__new__';
            const newInvoice = (document.getElementById('unified_new_invoice_number')?.value || '').trim();
            const receivedAt = document.getElementById('unified_new_received_at')?.value || '';
            if (isNew && !newInvoice) {
                alert('Isi Nomor Faktur baru.');
                return;
            }

            const targetDetail = ALL_DETAILS.find(d => d.id == targetId);
            const targetName = isNew
                ? `faktur baru ${newInvoice}`
                : (targetDetail ? `${targetDetail.code}` : 'nomor terima tujuan');

            const confirmMsg =
                `Pindahkan ${selectedIds.length} item obat ke ${targetName}? Nomor terima asal yang kosong akan otomatis dibersihkan.`;
            if (!confirm(confirmMsg)) {
                return;
            }

            try {
                const payload = isNew
                    ? { receiving_item_ids: selectedIds, new_invoice_number: newInvoice, received_at: receivedAt || null }
                    : { receiving_item_ids: selectedIds, target_details_id: targetId };
                const res = await axios.post(`/orders/${ORDER_ID}/revision/move-item`, payload, {
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    }
                });

                if (res.data.success) {
                    if (typeof Swal !== 'undefined') {
                        await Swal.fire({
                            icon: 'success',
                            title: 'Berhasil Dipindahkan',
                            text: res.data.message,
                            confirmButtonColor: '#2563eb'
                        });
                    } else {
                        alert(res.data.message);
                    }
                    location.reload();
                }
            } catch (err) {
                if (err.response?.status === 409 && err.response?.data?.requires_confirmation && !isNew) {
                    if (confirm(err.response.data.message)) {
                        try {
                            const res2 = await axios.post(`/orders/${ORDER_ID}/revision/move-item`, {
                                receiving_item_ids: selectedIds,
                                target_details_id: targetId,
                                confirm_different_invoice: true,
                            }, {
                                headers: {
                                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                                }
                            });
                            if (res2.data.success) {
                                alert(res2.data.message);
                                location.reload();
                            }
                        } catch (err2) {
                            alert(err2.response?.data?.message || 'Gagal memindahkan item obat.');
                        }
                    }
                    return;
                }
                const msg = err.response?.data?.message || 'Gagal memindahkan item obat.';
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'error',
                        title: 'Gagal',
                        text: msg,
                        confirmButtonColor: '#2563eb'
                    });
                } else {
                    alert(msg);
                }
            }
        }

        // Bridge legacy openMoveItemModal to unified modal
        function openMoveItemModal(itemId, itemName, currentDetailsId) {
            openUnifiedMergeModal(itemId, null);
        }

        // Bridge legacy openMergeModal to unified modal
        function openMergeModal(sourceId, sourceCode) {
            openUnifiedMergeModal(null, sourceId);
        }

        // ================== HAPUS NOMOR TERIMA KOSONG ==================
        async function deleteEmptyDetails(detailsId, code) {
            if (!confirm(`Apakah Anda yakin ingin menghapus nomor terima ${code} yang kosong ini?`)) return;

            try {
                const res = await axios.delete(`/orders/${ORDER_ID}/revision/details/${detailsId}`, {
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    }
                });

                if (res.data.success) {
                    if (typeof Swal !== 'undefined') {
                        await Swal.fire({
                            icon: 'success',
                            title: 'Berhasil',
                            text: res.data.message,
                            confirmButtonColor: '#2563eb'
                        });
                    } else {
                        alert(res.data.message);
                    }
                    location.reload();
                }
            } catch (err) {
                const msg = err.response?.data?.message || 'Gagal menghapus nomor terima.';
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        icon: 'error',
                        title: 'Gagal',
                        text: msg,
                        confirmButtonColor: '#2563eb'
                    });
                } else {
                    alert(msg);
                }
            }
        }


        // ================== UBAH NOMOR FAKTUR ==================
        function openEditInvoiceModal(btn) {
            const detailId = btn?.dataset?.detailId || '';
            const receivingCode = btn?.dataset?.receivingCode || '-';
            const oldNumber = btn?.dataset?.invoiceNumber || '';
            const isLocked = btn?.dataset?.isLocked === '1';

            document.getElementById('edit_inv_detail_id').value = detailId;
            document.getElementById('edit_inv_receiving_code').textContent = receivingCode;
            document.getElementById('edit_inv_old_number').value = oldNumber || '-';

            const newInput = document.getElementById('edit_inv_new_number');
            const reasonInput = document.getElementById('edit_inv_reason');
            const notice = document.getElementById('edit_inv_locked_notice');
            if (newInput) newInput.value = oldNumber;
            if (reasonInput) reasonInput.value = '';
            if (notice) notice.classList.toggle('hidden', !isLocked);

            const modal = document.getElementById('editInvoiceNumberModal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            setTimeout(() => {
                if (newInput) {
                    newInput.focus();
                    newInput.select();
                }
            }, 40);
        }

        function closeEditInvoiceModal() {
            const modal = document.getElementById('editInvoiceNumberModal');
            if (modal) {
                modal.classList.add('hidden');
                modal.classList.remove('flex');
            }
        }

        async function submitEditInvoiceNumber(confirmWarning = false) {
            const detailId = document.getElementById('edit_inv_detail_id')?.value;
            const newNumber = (document.getElementById('edit_inv_new_number')?.value || '').trim();
            const reason = (document.getElementById('edit_inv_reason')?.value || '').trim();
            const submitBtn = document.getElementById('submitEditInvoiceBtn');

            if (!detailId) return;
            if (!newNumber) {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({ icon: 'warning', title: 'Perhatian', text: 'Nomor faktur baru wajib diisi.', confirmButtonColor: '#2563eb' });
                } else {
                    alert('Nomor faktur baru wajib diisi.');
                }
                return;
            }
            if (reason.length < 3) {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({ icon: 'warning', title: 'Perhatian', text: 'Alasan perubahan wajib diisi (minimal 3 karakter).', confirmButtonColor: '#2563eb' });
                } else {
                    alert('Alasan perubahan wajib diisi (minimal 3 karakter).');
                }
                return;
            }

            const originalText = submitBtn ? submitBtn.textContent : '';
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = 'Menyimpan...';
            }

            try {
                const res = await axios.post(`/orders/${ORDER_ID}/revision/details/${detailId}/invoice-number`, {
                    invoice_number: newNumber,
                    reason,
                    confirm_warning: confirmWarning ? 1 : 0,
                }, {
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                    }
                });

                if (res.data?.success) {
                    closeEditInvoiceModal();
                    if (typeof Swal !== 'undefined') {
                        await Swal.fire({
                            icon: 'success',
                            title: 'Berhasil',
                            text: res.data.message,
                            confirmButtonColor: '#2563eb'
                        });
                    } else {
                        alert(res.data.message);
                    }
                    location.reload();
                }
            } catch (err) {
                const status = err.response?.status;
                const data = err.response?.data || {};
                if (status === 409 && data.requires_confirmation) {
                    const warn = data.warning || {};
                    const items = Array.isArray(warn.suspicious_reasons) ? warn.suspicious_reasons.slice() : [];
                    if (warn.duplicate_match) {
                        const dup = warn.duplicate_match;
                        items.push(`Sudah dipakai di penerimaan lain: ${dup.receiving_details_code || '-'}${dup.receiving_code ? ' (' + dup.receiving_code + ')' : ''}`);
                    }
                    if (typeof Swal !== 'undefined') {
                        const confirmRes = await Swal.fire({
                            icon: 'warning',
                            title: 'Konfirmasi Nomor Faktur',
                            html: `<div class="text-left text-xs space-y-2 text-slate-700"><ul class="list-disc pl-5 space-y-1 text-amber-800">${items.map(i => `<li>${i}</li>`).join('')}</ul><p class="text-[11px] text-slate-500">Tekan <strong>Enter</strong> atau klik <strong>Tetap Simpan</strong> untuk melanjutkan.</p></div>`,
                            showCancelButton: true,
                            confirmButtonText: 'Tetap Simpan (Enter)',
                            cancelButtonText: 'Perbaiki Nomor',
                            confirmButtonColor: '#d97706',
                            cancelButtonColor: '#2563eb',
                            focusConfirm: true,
                            allowEnterKey: true,
                        });
                        if (confirmRes.isConfirmed) {
                            if (submitBtn) {
                                submitBtn.disabled = false;
                                submitBtn.textContent = originalText;
                            }
                            return submitEditInvoiceNumber(true);
                        }
                    } else if (confirm(items.join('\n') || data.message)) {
                        if (submitBtn) {
                            submitBtn.disabled = false;
                            submitBtn.textContent = originalText;
                        }
                        return submitEditInvoiceNumber(true);
                    }
                    return;
                }

                const msg = data.message || 'Gagal mengubah nomor faktur.';
                if (typeof Swal !== 'undefined') {
                    Swal.fire({ icon: 'error', title: 'Gagal', text: msg, confirmButtonColor: '#2563eb' });
                } else {
                    alert(msg);
                }
            } finally {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.textContent = originalText;
                }
            }
        }

        document.addEventListener('DOMContentLoaded', function () {
            const newInvInput = document.getElementById('edit_inv_new_number');
            const reasonInvInput = document.getElementById('edit_inv_reason');
            if (newInvInput) {
                newInvInput.addEventListener('keydown', function (e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        if (reasonInvInput) reasonInvInput.focus();
                    }
                });
            }
            if (reasonInvInput) {
                reasonInvInput.addEventListener('keydown', function (e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        submitEditInvoiceNumber();
                    }
                });
            }
        });

    Object.assign(window, {
        parseRupiah,
        formatRupiah,
        formatInputRupiah,
        recalcEditTotal,
        recalcAddTotal,
        populateInvoiceMedicineOptions,
        openAddModal,
        closeAddModal,
        onSelectOrderItem,
        applyAddPackPrice,
        onAddPackChange,
        setAddMode,
        searchMasterMedicine,
        selectMasterMedicine,
        submitAddMedicine,
        editRow,
        closeModal,
        submitEdit,
        deleteRow,
        openUnifiedMergeModal,
        closeUnifiedMergeModal,
        onTargetDetailsChange,
        renderUnifiedItems,
        toggleSelectAllItems,
        updateUnifiedSelectedCount,
        submitUnifiedMerge,
        openMoveItemModal,
        openMergeModal,
        deleteEmptyDetails,
        openEditInvoiceModal,
        closeEditInvoiceModal,
        submitEditInvoiceNumber
    });
})();
