</main>
</div>
<script>
// Simpan posisi scroll saat simpan/hapus, lalu pulihkan setelah halaman dimuat ulang
(function () {
    var k = 'scroll:' + location.pathname;
    try { var y = sessionStorage.getItem(k);
          if (y !== null) { sessionStorage.removeItem(k); window.scrollTo(0, parseInt(y, 10) || 0); } } catch (e) {}
    function simpan(e) { if (e.defaultPrevented) return; try { sessionStorage.setItem(k, window.pageYOffset); } catch (x) {} }
    document.addEventListener('submit', simpan, false);
    document.addEventListener('click', function (e) {
        var a = e.target.closest ? e.target.closest('a') : null;
        if (a && /[?&]hapus_/.test(a.getAttribute('href') || '')) simpan(e);
    }, false);
})();
// Tutup dropdown notifikasi / akun saat klik di luar
document.addEventListener('click', function (e) {
    document.querySelectorAll('.menu-drop[open]').forEach(function (d) { if (!d.contains(e.target)) d.removeAttribute('open'); });
});
</script>
</body>
</html>