/* =====================================================================
   Sistem ERP Terpadu - Skrip antarmuka bersama
   ===================================================================== */
(function () {
    'use strict';

    window.dtLang = {
        search: 'Cari:',
        searchPlaceholder: 'Ketik untuk mencari...',
        lengthMenu: 'Tampilkan _MENU_ data',
        info: 'Menampilkan _START_&ndash;_END_ dari _TOTAL_ data',
        infoEmpty: 'Tidak ada data',
        infoFiltered: '(difilter dari _MAX_ total data)',
        zeroRecords: 'Data tidak ditemukan',
        emptyTable: 'Belum ada data',
        paginate: {
            first: 'Awal',
            last: 'Akhir',
            next: 'Berikutnya',
            previous: 'Sebelumnya'
        }
    };

    function polishDataTableControls(table) {
        var wrapper = table.closest('.dataTables_wrapper');
        if (!wrapper) {
            return;
        }

        var lengthSelect = wrapper.querySelector('select[name$="_length"]');
        if (lengthSelect) {
            lengthSelect.classList.add('form-select', 'form-select-sm');
            lengthSelect.setAttribute('aria-label', 'Jumlah data per halaman');
        }

        var searchInput = wrapper.querySelector('.dataTables_filter input, .dt-search input');
        if (searchInput) {
            searchInput.setAttribute('aria-label', 'Cari data');
        }
    }

    window.initDataTable = function (selector, options) {
        var table = typeof selector === 'string' ? document.querySelector(selector) : selector;
        if (!table || !window.jQuery || !window.jQuery.fn.DataTable) {
            return null;
        }
        if (window.jQuery.fn.DataTable.isDataTable(table)) {
            polishDataTableControls(table);
            return window.jQuery(table).DataTable();
        }

        var defaults = {
            language: window.dtLang,
            pageLength: 10,
            lengthMenu: [5, 10, 25, 50, 100],
            order: [],
            columnDefs: [{ targets: 'no-sort', orderable: false }],
            dom: '<"row align-items-center g-2 mb-3"<"col-sm-auto"l><"col-sm"f>>rt' +
                 '<"row align-items-center mt-3"<"col-sm-auto"i><"col-sm-auto ms-auto"p>>'
        };

        var api = window.jQuery(table).DataTable(Object.assign({}, defaults, options || {}));
        polishDataTableControls(table);
        return api;
    };

    window.formatRupiah = function (value) {
        var number = Number(value) || 0;
        return 'Rp ' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(number);
    };

    window.formatQty = function (value) {
        var number = Number(value) || 0;
        return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(number);
    };

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('table[data-datatable]').forEach(function (table) {
            window.initDataTable(table);
        });

        var sidebar = document.getElementById('sidebar');
        var overlay = document.getElementById('sidebarOverlay');
        var toggles = document.querySelectorAll('[data-sidebar-toggle]');

        function closeSidebar() {
            if (sidebar) sidebar.classList.remove('show');
            if (overlay) overlay.classList.remove('show');
            toggles.forEach(function (toggle) {
                toggle.setAttribute('aria-expanded', 'false');
            });
        }

        if (sidebar && toggles.length) {
            toggles.forEach(function (toggle) {
                toggle.addEventListener('click', function () {
                    var isOpen = !sidebar.classList.contains('show');
                    sidebar.classList.toggle('show', isOpen);
                    if (overlay) overlay.classList.toggle('show', isOpen);
                    toggles.forEach(function (item) {
                        item.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
                    });
                });
            });
        }
        if (overlay) overlay.addEventListener('click', closeSidebar);
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && sidebar && sidebar.classList.contains('show')) {
                closeSidebar();
            }
        });

        document.querySelectorAll('.alert[data-auto-dismiss]').forEach(function (alert) {
            window.setTimeout(function () {
                if (window.bootstrap && window.bootstrap.Alert) {
                    window.bootstrap.Alert.getOrCreateInstance(alert).close();
                }
            }, 6000);
        });
    });
})();
