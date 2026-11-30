// Interaksi ringan: menu mobile, konfirmasi hapus, dan tombol "Semua Hadir".
document.addEventListener('DOMContentLoaded', function () {
    var sidebar = document.querySelector('.sidebar');
    var toggle = document.querySelector('.menu-toggle');
    if (toggle && sidebar) {
        toggle.addEventListener('click', function () {
            sidebar.classList.toggle('open');
        });
    }

    // Tombol dengan data-confirm meminta konfirmasi sebelum dijalankan.
    document.querySelectorAll('[data-confirm]').forEach(function (el) {
        el.addEventListener('click', function (ev) {
            if (!window.confirm(el.getAttribute('data-confirm'))) {
                ev.preventDefault();
            }
        });
    });

    // Tandai semua siswa pada formulir presensi sebagai Hadir.
    document.querySelectorAll('[data-semua-hadir]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            btn.closest('form').querySelectorAll('input[type=radio][value="H"]').forEach(function (r) {
                r.checked = true;
            });
        });
    });
});
