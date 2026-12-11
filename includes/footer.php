    </main>

    <footer class="app-footer"><?= e(t('footer.text')) ?></footer>
  </div><!-- /.main-content -->
</div><!-- /.app-container -->

<!-- Penampil bukti pembayaran (dipakai semua halaman lewat link .proof-view) -->
<div class="proof-modal" id="proofModal" style="display:none;" role="dialog" aria-modal="true" aria-label="Bukti pembayaran">
  <div class="proof-modal-box">
    <div class="proof-modal-head">
      <b>🧾 Bukti Pembayaran</b>
      <button type="button" class="btn btn-danger btn-sm" id="proofModalClose" aria-label="Tutup gambar">✕ Tutup</button>
    </div>
    <img class="proof-modal-img" id="proofModalImg" src="" alt="Bukti pembayaran">
  </div>
</div>
<script>
(function () {
  var modal = document.getElementById('proofModal');
  var img = document.getElementById('proofModalImg');
  var closeBtn = document.getElementById('proofModalClose');
  if (!modal || !img || !closeBtn) return;
  function openProof(src) {
    img.src = src;
    modal.style.display = 'flex';
    document.body.style.overflow = 'hidden';
  }
  function closeProof() {
    modal.style.display = 'none';
    img.src = '';
    document.body.style.overflow = '';
  }
  document.addEventListener('click', function (ev) {
    var a = ev.target.closest ? ev.target.closest('a.proof-view') : null;
    if (a && a.getAttribute('href')) {
      ev.preventDefault();
      openProof(a.getAttribute('href'));
    }
  });
  closeBtn.addEventListener('click', closeProof);
  modal.addEventListener('click', function (ev) {
    if (ev.target === modal) closeProof();
  });
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape' && modal.style.display !== 'none') closeProof();
  });
})();
</script>
<script src="<?= $base ?>assets/js/app.js"></script>
</body>
</html>
